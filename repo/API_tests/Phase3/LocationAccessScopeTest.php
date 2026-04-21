<?php

use App\Models\DeliveryRequest;
use Tests\Support\LexSeed;
use Laravel\Sanctum\Sanctum;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Object-level scope on `GET /api/locations/{id}`:
 *   - Ops/Admin may read any tenant location.
 *   - Attorney may read only locations on their own requests (pickup/dropoff),
 *     or locations they hold a sensitive_location grant for.
 *   - Courier may read only locations on stops assigned to them.
 *   - Unrelated same-tenant users receive 404 (no enumeration signal).
 */

it('attorney can read locations on their own request', function () {
    $tenant   = LexSeed::tenant();
    $attorney = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorney, 'Attorney');
    $courier  = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($courier, 'Courier');
    $req = LexSeed::deliveryRequest($tenant, $attorney, $courier, DeliveryRequest::SUBMITTED);

    Sanctum::actingAs($attorney);
    $this->getJson("/api/locations/{$req->pickup_location_id}")->assertOk();
});

it('attorney cannot read an unrelated same-tenant location (404)', function () {
    $tenant    = LexSeed::tenant();
    $attorneyA = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorneyA, 'Attorney');
    $attorneyB = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorneyB, 'Attorney');
    $courier   = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($courier, 'Courier');

    // Both requests exist in the same tenant, but attorneyA should not see
    // locations on attorneyB's request.
    $reqB = LexSeed::deliveryRequest($tenant, $attorneyB, $courier, DeliveryRequest::SUBMITTED);

    Sanctum::actingAs($attorneyA);
    $this->getJson("/api/locations/{$reqB->pickup_location_id}")->assertStatus(404);
});

it('courier can read locations on stops assigned to them', function () {
    $tenant   = LexSeed::tenant();
    $attorney = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorney, 'Attorney');
    $courier  = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($courier, 'Courier');
    $req = LexSeed::deliveryRequest($tenant, $attorney, $courier, DeliveryRequest::ASSIGNED);
    $stopLocId = $req->stops->first()->location_id;

    Sanctum::actingAs($courier);
    $this->getJson("/api/locations/{$stopLocId}")->assertOk();
});

it('courier cannot read a location on an unrelated request (404)', function () {
    $tenant   = LexSeed::tenant();
    $attorney = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorney, 'Attorney');
    $courierA = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($courierA, 'Courier');
    $courierB = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($courierB, 'Courier');

    // Request assigned to courierB only.
    $reqB = LexSeed::deliveryRequest($tenant, $attorney, $courierB, DeliveryRequest::ASSIGNED);
    $stopLocId = $reqB->stops->first()->location_id;

    Sanctum::actingAs($courierA);
    $this->getJson("/api/locations/{$stopLocId}")->assertStatus(404);
});

it('ops can read any tenant location without object-level scope', function () {
    $tenant   = LexSeed::tenant();
    $ops      = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($ops, 'Operations');
    $attorney = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorney, 'Attorney');
    $courier  = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($courier, 'Courier');
    $req = LexSeed::deliveryRequest($tenant, $attorney, $courier, DeliveryRequest::SUBMITTED);

    Sanctum::actingAs($ops);
    $this->getJson("/api/locations/{$req->pickup_location_id}")->assertOk();
});
