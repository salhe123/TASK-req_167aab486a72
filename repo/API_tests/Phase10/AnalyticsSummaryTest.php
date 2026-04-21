<?php

use App\Models\DeliveryRequest;
use Tests\Support\LexSeed;
use Laravel\Sanctum\Sanctum;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

it('ops can read the analytics summary for their tenant', function () {
    $tenant   = LexSeed::tenant();
    $ops      = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($ops, 'Operations');
    $attorney = LexSeed::user($tenant, 'Password!2345');
    $courier  = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorney, 'Attorney');
    LexSeed::give($courier, 'Courier');
    LexSeed::deliveryRequest($tenant, $attorney, $courier, DeliveryRequest::COMPLETED);

    Sanctum::actingAs($ops);
    $res = $this->getJson('/api/analytics/summary')->assertOk()->json();

    expect($res['tenant_id'])->toBe($tenant->id)
        ->and($res)->toHaveKeys(['requests_by_state', 'checkins_total', 'late_arrivals', 'avg_evaluation_score']);
});

it('non-ops cannot access analytics summary (403)', function () {
    $tenant   = LexSeed::tenant();
    $attorney = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorney, 'Attorney');

    Sanctum::actingAs($attorney);
    $this->getJson('/api/analytics/summary')->assertStatus(403);
});
