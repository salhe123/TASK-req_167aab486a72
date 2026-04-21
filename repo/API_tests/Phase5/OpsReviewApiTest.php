<?php

use App\Models\OpsReviewQueue;
use Illuminate\Support\Str;
use Tests\Support\LexSeed;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

function opsSetup(): array {
    $tenant = LexSeed::tenant();
    $ops = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($ops, 'Operations');
    $other = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($other, 'Attorney');
    $row = OpsReviewQueue::create([
        'id' => (string) Str::uuid(),
        'tenant_id' => $tenant->id,
        'rule_code' => 'COURIER_LOW_STAR_CLUSTER',
        'status' => OpsReviewQueue::OPEN,
        'evidence_ref' => [],
    ]);
    return compact('ops', 'other', 'row');
}

it('GET /api/ops/review-queue requires an Operations or Administrator role', function () {
    ['other' => $o] = opsSetup();
    \Laravel\Sanctum\Sanctum::actingAs($o);
    $this->getJson('/api/ops/review-queue')->assertStatus(403);
});

it('lists, claims, dismisses, and actions a queue row', function () {
    ['ops' => $ops, 'row' => $row] = opsSetup();
    \Laravel\Sanctum\Sanctum::actingAs($ops);

    $this->getJson('/api/ops/review-queue')->assertOk()->assertJsonStructure(['data']);

    $this->postJson("/api/ops/review-queue/{$row->id}:claim")->assertOk()
        ->assertJsonPath('status', OpsReviewQueue::IN_REVIEW);

    // Another OPEN row to dismiss, since the first is now IN_REVIEW.
    $open2 = OpsReviewQueue::create([
        'id' => (string) Str::uuid(), 'tenant_id' => $ops->tenant_id,
        'rule_code' => 'REVIEWER_BURST', 'status' => OpsReviewQueue::OPEN, 'evidence_ref' => [],
    ]);
    $this->postJson("/api/ops/review-queue/{$open2->id}:dismiss", ['resolutionNote' => 'benign'])
        ->assertOk()->assertJsonPath('ok', true);

    // Third row to action with an allow/block change.
    $open3 = OpsReviewQueue::create([
        'id' => (string) Str::uuid(), 'tenant_id' => $ops->tenant_id,
        'rule_code' => 'COURIER_LOW_STAR_CLUSTER', 'status' => OpsReviewQueue::OPEN, 'evidence_ref' => [],
    ]);
    $courierId = $ops->id; // just a valid uuid
    $res = $this->postJson("/api/ops/review-queue/{$open3->id}:action", [
        'resolutionNote' => 'blocking',
        'allowBlockChange' => [
            'target_type' => 'COURIER',
            'target_id'   => $courierId,
            'mode'        => 'BLOCK',
        ],
    ])->assertOk()->json();
    expect($res['allow_block_change_id'])->not->toBeNull();
});

it('claim refuses to re-claim an already IN_REVIEW row', function () {
    ['ops' => $ops, 'row' => $row] = opsSetup();
    $row->update(['status' => OpsReviewQueue::IN_REVIEW]);
    \Laravel\Sanctum\Sanctum::actingAs($ops);
    $this->postJson("/api/ops/review-queue/{$row->id}:claim")
        ->assertStatus(409)->assertJsonPath('error', 'invalid_state');
});

it('returns 404 for operations on an unknown queue row', function () {
    ['ops' => $ops] = opsSetup();
    \Laravel\Sanctum\Sanctum::actingAs($ops);
    $bogus = '00000000-0000-0000-0000-000000000099';
    $this->postJson("/api/ops/review-queue/{$bogus}:claim")->assertStatus(404);
});

it('cross-tenant isolation: ops from tenantB cannot see or claim tenantA queue rows', function () {
    $tenantA = LexSeed::tenant();
    $tenantB = LexSeed::tenant();
    $opsA = LexSeed::user($tenantA, 'Password!2345678');
    LexSeed::give($opsA, 'Operations');
    $opsB = LexSeed::user($tenantB, 'Password!2345678');
    LexSeed::give($opsB, 'Operations');

    // Create a queue row owned by tenantA.
    $rowA = OpsReviewQueue::create([
        'id'           => (string) Str::uuid(),
        'tenant_id'    => $tenantA->id,
        'rule_code'    => 'REVIEWER_BURST',
        'status'       => OpsReviewQueue::OPEN,
        'evidence_ref' => [],
    ]);

    // TenantB ops user must not see it in their list.
    \Laravel\Sanctum\Sanctum::actingAs($opsB);
    $list = $this->getJson('/api/ops/review-queue')->assertOk()->json('data');
    $ids = collect($list)->pluck('id')->all();
    expect($ids)->not->toContain($rowA->id);

    // Attempting to claim it directly must return 404.
    $this->postJson("/api/ops/review-queue/{$rowA->id}:claim")->assertStatus(404);
});
