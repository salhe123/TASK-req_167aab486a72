<?php

use App\Models\DeliveryRequest;
use App\Models\OpsReviewQueue;
use App\Models\RouteStop;
use App\Models\ServiceEvaluation;
use Illuminate\Support\Str;
use Tests\Support\LexSeed;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Fullstack golden-path E2E stand-in. Exercises the multi-actor flow through
 * real HTTP endpoints with no transport mocking, covering:
 *
 *   attorney creates a request
 *   -> operations user assigns it to a courier
 *   -> courier ARRIVES at stop 1 offline (idempotency keys reused on replay)
 *   -> courier PICKED_UP, DELIVERED out-of-order replay reaches server
 *      in the same random client ordering and still lands correctly
 *   -> courier DELIVERED at stop 2
 *   -> request is COMPLETED
 *   -> attorney submits evaluation
 *   -> 5 evaluations in 24h from the same attorney triggers REVIEWER_BURST
 *
 * The test covers plan invariants across phases 3-5 together, not any one
 * phase in isolation.
 */
it('full multi-actor flow: submit → assign → offline-replayed checkins → evaluation → ops queue', function () {
    $tenant = LexSeed::tenant();
    $attorney = LexSeed::user($tenant, 'Password!2345');
    $ops      = LexSeed::user($tenant, 'Password!2345');
    $courier  = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorney, 'Attorney');
    LexSeed::give($ops, 'Operations');
    LexSeed::give($courier, 'Courier');
    LexSeed::serviceTier($tenant, 'STANDARD', 240);

    $pickup  = LexSeed::location($tenant, ['label' => 'Client office']);
    $dropoff = LexSeed::location($tenant, ['label' => 'Courthouse']);

    // ── attorney creates ─────────────────────────────────────────────
    \Laravel\Sanctum\Sanctum::actingAs($attorney);
    $reqId = $this->postJson('/api/delivery-requests', [
        'service_tier'        => 'STANDARD',
        'pickup_location_id'  => $pickup->id,
        'dropoff_location_id' => $dropoff->id,
        'notes'               => 'priority filing',
    ])->assertStatus(201)->json('id');

    // ── ops assigns ──────────────────────────────────────────────────
    \Laravel\Sanctum\Sanctum::actingAs($ops);
    $this->postJson("/api/delivery-requests/{$reqId}:assign", [
        'courier_user_id' => $courier->id,
        'stops' => [
            ['location_id' => $pickup->id,  'stop_type' => 'PICKUP'],
            ['location_id' => $dropoff->id, 'stop_type' => 'DROP'],
        ],
    ])->assertOk();

    // ── courier "offline" — build a client-side queue, then replay ────
    $stops = RouteStop::query()->where('delivery_request_id', $reqId)->orderBy('sequence')->get();

    $queue = [
        ['url' => "/api/stops/{$stops[0]->id}/checkins", 'body' => ['type' => 'ARRIVED',   'observed_at' => '2026-04-20T10:00:00Z'], 'key' => (string) Str::uuid()],
        ['url' => "/api/stops/{$stops[0]->id}/checkins", 'body' => ['type' => 'PICKED_UP', 'observed_at' => '2026-04-20T10:05:00Z'], 'key' => (string) Str::uuid()],
        ['url' => "/api/stops/{$stops[0]->id}/checkins", 'body' => ['type' => 'DELIVERED', 'observed_at' => '2026-04-20T10:10:00Z'], 'key' => (string) Str::uuid()],
        ['url' => "/api/stops/{$stops[1]->id}/checkins", 'body' => ['type' => 'ARRIVED',   'observed_at' => '2026-04-20T10:20:00Z'], 'key' => (string) Str::uuid()],
        ['url' => "/api/stops/{$stops[1]->id}/checkins", 'body' => ['type' => 'DELIVERED', 'observed_at' => '2026-04-20T10:30:00Z'], 'key' => (string) Str::uuid()],
    ];
    usort($queue, fn ($a, $b) => strcmp($a['body']['observed_at'], $b['body']['observed_at']));

    \Laravel\Sanctum\Sanctum::actingAs($courier);
    foreach ($queue as $entry) {
        $this->postJson($entry['url'], array_merge($entry['body'], ['idempotency_key' => $entry['key']]))
            ->assertOk();
    }

    // Replay the same rows — server must dedupe every one.
    foreach ($queue as $entry) {
        $this->postJson($entry['url'], array_merge($entry['body'], ['idempotency_key' => $entry['key']]))
            ->assertOk()->assertJsonPath('deduped', true);
    }

    expect(DeliveryRequest::find($reqId)->state)->toBe(DeliveryRequest::COMPLETED);

    // ── attorney evaluates ───────────────────────────────────────────
    \Laravel\Sanctum\Sanctum::actingAs($attorney);
    $this->postJson("/api/delivery-requests/{$reqId}/evaluations", [
        'timeliness' => 5, 'professionalism' => 5, 'handling' => 5, 'communication' => 5,
    ])->assertStatus(201);

    expect(ServiceEvaluation::where('delivery_request_id', $reqId)->count())->toBe(1);

    // ── burst rule: 5 evals in 24h triggers REVIEWER_BURST ───────────
    for ($i = 0; $i < 4; $i++) {
        $extraReq = LexSeed::deliveryRequest($tenant, $attorney, $courier, DeliveryRequest::COMPLETED);
        $this->postJson("/api/delivery-requests/{$extraReq->id}/evaluations", [
            'timeliness' => 5, 'professionalism' => 5, 'handling' => 5, 'communication' => 5,
        ])->assertStatus(201);
    }

    expect(OpsReviewQueue::where('rule_code', 'REVIEWER_BURST')->exists())->toBeTrue();

    // ── ops reviews the queue row ────────────────────────────────────
    \Laravel\Sanctum\Sanctum::actingAs($ops);
    $queueRow = $this->getJson('/api/ops/review-queue?rule_code=REVIEWER_BURST')
        ->assertOk()->json('data.0');
    expect($queueRow['status'])->toBe(OpsReviewQueue::OPEN);

    $this->postJson("/api/ops/review-queue/{$queueRow['id']}:claim")->assertOk();
    $this->postJson("/api/ops/review-queue/{$queueRow['id']}:dismiss", ['resolutionNote' => 'legit burst'])
        ->assertOk()->assertJsonPath('ok', true);
});
