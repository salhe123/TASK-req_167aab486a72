<?php

use App\Models\DeliveryRequest;
use Illuminate\Support\Str;
use Tests\Support\LexSeed;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

it('courier from tenantB cannot check in on a stop belonging to tenantA', function () {
    // TenantA setup — creates a delivery request with stops.
    $tA  = LexSeed::tenant();
    $atA = LexSeed::user($tA, 'Password!2345');
    $coA = LexSeed::user($tA, 'Password!2345');
    LexSeed::give($atA, 'Attorney');
    LexSeed::give($coA, 'Courier');
    LexSeed::serviceTier($tA, 'STANDARD', 240);
    $reqA = LexSeed::deliveryRequest($tA, $atA, $coA, DeliveryRequest::ASSIGNED);
    $stopA = $reqA->stops->first();

    // TenantB courier.
    $tB  = LexSeed::tenant();
    $coB = LexSeed::user($tB, 'Password!2345');
    LexSeed::give($coB, 'Courier');

    // TenantB courier attempts to check in on a tenantA stop — must return 404
    // because RLS hides the stop entirely.
    \Laravel\Sanctum\Sanctum::actingAs($coB);
    $this->postJson("/api/stops/{$stopA->id}/checkins", [
        'type'             => 'ARRIVED',
        'idempotency_key'  => (string) Str::uuid(),
    ])->assertStatus(404);
});

it('courier from tenantB cannot probe tenantA delivery-request trajectory', function () {
    $tA  = LexSeed::tenant();
    $atA = LexSeed::user($tA, 'Password!2345');
    $coA = LexSeed::user($tA, 'Password!2345');
    LexSeed::give($atA, 'Attorney');
    LexSeed::give($coA, 'Courier');
    LexSeed::serviceTier($tA, 'STANDARD', 240);
    $reqA = LexSeed::deliveryRequest($tA, $atA, $coA, DeliveryRequest::ASSIGNED);

    $tB  = LexSeed::tenant();
    $coB = LexSeed::user($tB, 'Password!2345');
    LexSeed::give($coB, 'Courier');
    \Laravel\Sanctum\Sanctum::actingAs($coB);

    // The delivery request is invisible to tenantB due to RLS → 404.
    $this->getJson("/api/delivery-requests/{$reqA->id}/trajectory")->assertStatus(404);
});
