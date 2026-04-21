<?php

use App\Models\DeliveryRequest;
use App\Models\RouteStop;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\Support\LexSeed;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

function deliverySetup(): array {
    $tenant   = LexSeed::tenant();
    $attorney = LexSeed::user($tenant, 'Password!2345', ['username' => 'at']);
    $courier  = LexSeed::user($tenant, 'Password!2345', ['username' => 'co']);
    $ops      = LexSeed::user($tenant, 'Password!2345', ['username' => 'op']);
    LexSeed::give($attorney, 'Attorney');
    LexSeed::give($courier, 'Courier');
    LexSeed::give($ops, 'Operations');
    LexSeed::serviceTier($tenant, 'STANDARD', 240);
    LexSeed::serviceTier($tenant, 'RUSH_2H', 120);
    $p = LexSeed::location($tenant, ['label' => 'Pickup']);
    $d = LexSeed::location($tenant, ['label' => 'Dropoff']);
    return compact('tenant', 'attorney', 'courier', 'ops', 'p', 'd');
}

it('creates a delivery request, assigns it, and walks through check-ins to COMPLETED', function () {
    ['attorney' => $at, 'courier' => $co, 'ops' => $ops, 'p' => $p, 'd' => $d] = deliverySetup();
    \Laravel\Sanctum\Sanctum::actingAs($at);

    $create = $this->postJson('/api/delivery-requests', [
        'service_tier'        => 'STANDARD',
        'pickup_location_id'  => $p->id,
        'dropoff_location_id' => $d->id,
        'notes'               => 'Leave at front desk',
    ])->assertStatus(201)->json();

    expect($create['state'])->toBe(DeliveryRequest::SUBMITTED)
        ->and($create['tier'])->toBe('STANDARD');

    $reqId = $create['id'];

    // Assignment is an Operations action.
    \Laravel\Sanctum\Sanctum::actingAs($ops);
    $assign = $this->postJson("/api/delivery-requests/{$reqId}:assign", [
        'courier_user_id' => $co->id,
        'stops' => [
            ['location_id' => $p->id, 'stop_type' => 'PICKUP', 'mile_estimate' => 1.2],
            ['location_id' => $d->id, 'stop_type' => 'DROP', 'mile_estimate' => 3.4],
        ],
    ])->assertOk()->json();
    expect($assign['state'])->toBe(DeliveryRequest::ASSIGNED);

    // Courier now walks the stops.
    \Laravel\Sanctum\Sanctum::actingAs($co);
    $stops = RouteStop::query()->where('delivery_request_id', $reqId)->orderBy('sequence')->get();

    foreach (['ARRIVED', 'PICKED_UP', 'DELIVERED'] as $t) {
        $this->postJson("/api/stops/{$stops[0]->id}/checkins", [
            'type' => $t, 'idempotency_key' => (string) Str::uuid(),
        ])->assertOk();
    }
    foreach (['ARRIVED', 'DELIVERED'] as $t) {
        $this->postJson("/api/stops/{$stops[1]->id}/checkins", [
            'type' => $t, 'idempotency_key' => (string) Str::uuid(),
        ])->assertOk();
    }

    $req = DeliveryRequest::find($reqId);
    expect($req->state)->toBe(DeliveryRequest::COMPLETED);
});

it('returns deduped:true when the same idempotency_key is replayed', function () {
    ['attorney' => $at, 'courier' => $co, 'ops' => $ops, 'p' => $p, 'd' => $d] = deliverySetup();
    \Laravel\Sanctum\Sanctum::actingAs($at);

    $reqId = $this->postJson('/api/delivery-requests', [
        'service_tier' => 'STANDARD', 'pickup_location_id' => $p->id, 'dropoff_location_id' => $d->id,
    ])->json('id');

    \Laravel\Sanctum\Sanctum::actingAs($ops);
    $this->postJson("/api/delivery-requests/{$reqId}:assign", [
        'courier_user_id' => $co->id,
        'stops' => [
            ['location_id' => $p->id, 'stop_type' => 'PICKUP'],
            ['location_id' => $d->id, 'stop_type' => 'DROP'],
        ],
    ])->assertOk();

    \Laravel\Sanctum\Sanctum::actingAs($co);
    $stop = RouteStop::query()->where('delivery_request_id', $reqId)->orderBy('sequence')->first();
    $key  = (string) Str::uuid();

    $first  = $this->postJson("/api/stops/{$stop->id}/checkins", ['type' => 'ARRIVED', 'idempotency_key' => $key])->assertOk()->json();
    $second = $this->postJson("/api/stops/{$stop->id}/checkins", ['type' => 'ARRIVED', 'idempotency_key' => $key])->assertOk()->json();

    expect($first['deduped'])->toBeFalse()->and($second['deduped'])->toBeTrue()
        ->and($first['id'])->toBe($second['id']);
});

it('returns 409 checkin_order_violation for PICKED_UP before ARRIVED', function () {
    ['attorney' => $at, 'courier' => $co, 'ops' => $ops, 'p' => $p, 'd' => $d] = deliverySetup();
    \Laravel\Sanctum\Sanctum::actingAs($at);
    $reqId = $this->postJson('/api/delivery-requests', [
        'service_tier' => 'STANDARD', 'pickup_location_id' => $p->id, 'dropoff_location_id' => $d->id,
    ])->json('id');

    \Laravel\Sanctum\Sanctum::actingAs($ops);
    $this->postJson("/api/delivery-requests/{$reqId}:assign", [
        'courier_user_id' => $co->id,
        'stops' => [['location_id' => $p->id, 'stop_type' => 'PICKUP'], ['location_id' => $d->id, 'stop_type' => 'DROP']],
    ])->assertOk();

    \Laravel\Sanctum\Sanctum::actingAs($co);
    $stop = RouteStop::query()->where('delivery_request_id', $reqId)->orderBy('sequence')->first();
    $this->postJson("/api/stops/{$stop->id}/checkins", ['type' => 'PICKED_UP', 'idempotency_key' => (string) Str::uuid()])
        ->assertStatus(409)->assertJsonPath('error', 'checkin_order_violation');
});

it('returns 403 location_blocked before RBAC when a pickup location is on the block list', function () {
    ['tenant' => $t, 'attorney' => $at, 'p' => $p, 'd' => $d] = deliverySetup();
    LexSeed::block($t, 'LOCATION', $p->id, $at);
    \Laravel\Sanctum\Sanctum::actingAs($at);

    $this->postJson('/api/delivery-requests', [
        'service_tier' => 'STANDARD', 'pickup_location_id' => $p->id, 'dropoff_location_id' => $d->id,
    ])->assertStatus(403)->assertJsonPath('error', 'location_blocked');
});

it('returns 403 tier_not_entitled for RUSH_2H without the capability', function () {
    ['attorney' => $at, 'p' => $p, 'd' => $d] = deliverySetup();
    \Laravel\Sanctum\Sanctum::actingAs($at);

    $this->postJson('/api/delivery-requests', [
        'service_tier' => 'RUSH_2H', 'pickup_location_id' => $p->id, 'dropoff_location_id' => $d->id,
    ])->assertStatus(403)->assertJsonPath('error', 'tier_not_entitled');
});

it('accepts RUSH_2H when the attorney holds the tier capability', function () {
    ['attorney' => $at, 'p' => $p, 'd' => $d] = deliverySetup();
    LexSeed::grantCapability($at, 'Attorney', 'tier', 'create:rush');
    \Laravel\Sanctum\Sanctum::actingAs($at);

    $this->postJson('/api/delivery-requests', [
        'service_tier' => 'RUSH_2H', 'pickup_location_id' => $p->id, 'dropoff_location_id' => $d->id,
    ])->assertStatus(201);
});

it('cancels a SUBMITTED request and refuses to cancel once CANCELED', function () {
    ['attorney' => $at, 'p' => $p, 'd' => $d] = deliverySetup();
    \Laravel\Sanctum\Sanctum::actingAs($at);

    $reqId = $this->postJson('/api/delivery-requests', [
        'service_tier' => 'STANDARD', 'pickup_location_id' => $p->id, 'dropoff_location_id' => $d->id,
    ])->json('id');

    $this->postJson("/api/delivery-requests/{$reqId}:cancel", ['reason' => 'client rescheduled'])
        ->assertOk()->assertJsonPath('state', 'CANCELED');

    // Second cancel attempt rejects because state is no longer SUBMITTED/ASSIGNED.
    $this->postJson("/api/delivery-requests/{$reqId}:cancel", ['reason' => 'again'])
        ->assertStatus(409)->assertJsonPath('error', 'invalid_state');
});

it('returns 403 when a non-Operations user attempts to assign', function () {
    ['attorney' => $at, 'courier' => $co, 'p' => $p, 'd' => $d] = deliverySetup();
    \Laravel\Sanctum\Sanctum::actingAs($at);

    $reqId = $this->postJson('/api/delivery-requests', [
        'service_tier' => 'STANDARD', 'pickup_location_id' => $p->id, 'dropoff_location_id' => $d->id,
    ])->json('id');

    // Attorney tries to assign — should be forbidden.
    $this->postJson("/api/delivery-requests/{$reqId}:assign", [
        'courier_user_id' => $co->id,
        'stops' => [['location_id' => $p->id, 'stop_type' => 'PICKUP']],
    ])->assertStatus(403)->assertJsonPath('error', 'forbidden');
});

it('returns 403 when a courier attempts to cancel a request they did not create', function () {
    ['attorney' => $at, 'courier' => $co, 'ops' => $ops, 'p' => $p, 'd' => $d] = deliverySetup();
    \Laravel\Sanctum\Sanctum::actingAs($at);
    $reqId = $this->postJson('/api/delivery-requests', [
        'service_tier' => 'STANDARD', 'pickup_location_id' => $p->id, 'dropoff_location_id' => $d->id,
    ])->json('id');

    \Laravel\Sanctum\Sanctum::actingAs($co);
    $this->postJson("/api/delivery-requests/{$reqId}:cancel", ['reason' => 'unauthorized attempt'])
        ->assertStatus(403)->assertJsonPath('error', 'forbidden');
});

it('returns 404 for unknown request on assign (as ops) or unknown stop', function () {
    $tenant = LexSeed::tenant();
    $ops    = LexSeed::user($tenant, 'x123456789012');
    $at     = LexSeed::user($tenant, 'x123456789012', ['username' => 'at2']);
    LexSeed::give($ops, 'Operations');
    LexSeed::give($at, 'Attorney');

    $bogus = '00000000-0000-0000-0000-000000000099';

    \Laravel\Sanctum\Sanctum::actingAs($ops);
    $this->postJson("/api/delivery-requests/{$bogus}:assign", [
        'courier_user_id' => $ops->id,
        'stops' => [['location_id' => $ops->id, 'stop_type' => 'PICKUP']],
    ])->assertStatus(404);

    \Laravel\Sanctum\Sanctum::actingAs($at);
    $this->postJson("/api/delivery-requests/{$bogus}:cancel", ['reason' => 'x'])
        ->assertStatus(404);

    $this->postJson("/api/stops/{$bogus}/checkins", ['type' => 'ARRIVED', 'idempotency_key' => $bogus])
        ->assertStatus(404);
});

it('uploads a photo and rejects oversized / wrong-mime uploads', function () {
    ['attorney' => $at] = deliverySetup();
    \Laravel\Sanctum\Sanctum::actingAs($at);

    $ok  = UploadedFile::fake()->image('ok.jpg', 100, 100);
    $res = $this->postJson('/api/checkins/photos', ['photo' => $ok])->assertOk()->json();
    expect($res)->toHaveKeys(['photoId', 'sha256', 'bytes']);

    $big = UploadedFile::fake()->create('big.jpg', 15 * 1024, 'image/jpeg');
    $this->postJson('/api/checkins/photos', ['photo' => $big])->assertStatus(422);

    $wrong = UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf');
    $this->postJson('/api/checkins/photos', ['photo' => $wrong])->assertStatus(422);
});
