<?php

use App\Models\DeliveryRequest;
use Tests\Support\LexSeed;
use Laravel\Sanctum\Sanctum;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

it('rejects assignment when courier_user_id has no Courier role', function () {
    $tenant = LexSeed::tenant();
    $ops    = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($ops, 'Operations');
    $attorney = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorney, 'Attorney');
    // User without Courier role
    $nonCourier = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($nonCourier, 'Attorney');
    LexSeed::serviceTier($tenant, 'STANDARD', 240);
    $req = LexSeed::deliveryRequest($tenant, $attorney, LexSeed::user($tenant, 'Password!2345'), DeliveryRequest::SUBMITTED);

    $pickup  = $req->pickup_location_id;
    $dropoff = $req->dropoff_location_id;

    Sanctum::actingAs($ops);
    $this->postJson("/api/delivery-requests/{$req->id}:assign", [
        'courier_user_id' => $nonCourier->id,
        'stops' => [
            ['location_id' => $pickup,  'stop_type' => 'PICKUP'],
            ['location_id' => $dropoff, 'stop_type' => 'DROP'],
        ],
    ])->assertStatus(422);
});

it('rejects assignment when courier belongs to a different tenant', function () {
    $tenantA = LexSeed::tenant();
    $ops     = LexSeed::user($tenantA, 'Password!2345');
    LexSeed::give($ops, 'Operations');
    $attorney = LexSeed::user($tenantA, 'Password!2345');
    LexSeed::give($attorney, 'Attorney');
    LexSeed::serviceTier($tenantA, 'STANDARD', 240);
    $req = LexSeed::deliveryRequest($tenantA, $attorney, LexSeed::user($tenantA, 'Password!2345'), DeliveryRequest::SUBMITTED);

    $tenantB       = LexSeed::tenant();
    $foreignCourier = LexSeed::user($tenantB, 'Password!2345');
    LexSeed::give($foreignCourier, 'Courier');

    Sanctum::actingAs($ops);
    $this->postJson("/api/delivery-requests/{$req->id}:assign", [
        'courier_user_id' => $foreignCourier->id,
        'stops' => [
            ['location_id' => $req->pickup_location_id,  'stop_type' => 'PICKUP'],
            ['location_id' => $req->dropoff_location_id, 'stop_type' => 'DROP'],
        ],
    ])->assertStatus(422);
});

it('rejects assignment when stop location does not exist', function () {
    $tenant = LexSeed::tenant();
    $ops    = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($ops, 'Operations');
    $attorney = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorney, 'Attorney');
    $courier = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($courier, 'Courier');
    LexSeed::serviceTier($tenant, 'STANDARD', 240);
    $req = LexSeed::deliveryRequest($tenant, $attorney, $courier, DeliveryRequest::SUBMITTED);

    Sanctum::actingAs($ops);
    $this->postJson("/api/delivery-requests/{$req->id}:assign", [
        'courier_user_id' => $courier->id,
        'stops' => [
            ['location_id' => '00000000-0000-0000-0000-000000000000', 'stop_type' => 'PICKUP'],
            ['location_id' => $req->dropoff_location_id, 'stop_type' => 'DROP'],
        ],
    ])->assertStatus(422);
});

it('rejects assignment with only DROP stops (no PICKUP)', function () {
    $tenant = LexSeed::tenant();
    $ops    = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($ops, 'Operations');
    $attorney = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorney, 'Attorney');
    $courier = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($courier, 'Courier');
    LexSeed::serviceTier($tenant, 'STANDARD', 240);
    $req = LexSeed::deliveryRequest($tenant, $attorney, $courier, DeliveryRequest::SUBMITTED);

    Sanctum::actingAs($ops);
    $this->postJson("/api/delivery-requests/{$req->id}:assign", [
        'courier_user_id' => $courier->id,
        'stops' => [
            ['location_id' => $req->pickup_location_id,  'stop_type' => 'DROP'],
            ['location_id' => $req->dropoff_location_id, 'stop_type' => 'DROP'],
        ],
    ])
        ->assertStatus(422)
        ->assertJsonPath('error', 'invalid_topology');
});

it('rejects assignment when PICKUP is listed after DROP (ordering violation)', function () {
    $tenant = LexSeed::tenant();
    $ops    = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($ops, 'Operations');
    $attorney = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorney, 'Attorney');
    $courier = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($courier, 'Courier');
    LexSeed::serviceTier($tenant, 'STANDARD', 240);
    $req = LexSeed::deliveryRequest($tenant, $attorney, $courier, DeliveryRequest::SUBMITTED);

    Sanctum::actingAs($ops);
    $this->postJson("/api/delivery-requests/{$req->id}:assign", [
        'courier_user_id' => $courier->id,
        'stops' => [
            ['location_id' => $req->pickup_location_id,  'stop_type' => 'DROP'],
            ['location_id' => $req->dropoff_location_id, 'stop_type' => 'PICKUP'],
        ],
    ])
        ->assertStatus(422)
        ->assertJsonPath('error', 'invalid_topology');
});
