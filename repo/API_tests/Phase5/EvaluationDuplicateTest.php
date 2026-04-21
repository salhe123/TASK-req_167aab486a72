<?php

use App\Models\DeliveryRequest;
use Tests\Support\LexSeed;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

it('rejects a second evaluation on the same delivery by the same submitter (409)', function () {
    $tenant   = LexSeed::tenant();
    $attorney = LexSeed::user($tenant, 'p1!23456789012');
    $courier  = LexSeed::user($tenant, 'p1!23456789012');
    LexSeed::give($attorney, 'Attorney');
    LexSeed::give($courier, 'Courier');
    $req = LexSeed::deliveryRequest($tenant, $attorney, $courier, DeliveryRequest::COMPLETED);

    \Laravel\Sanctum\Sanctum::actingAs($attorney);

    // First submission succeeds.
    $this->postJson("/api/delivery-requests/{$req->id}/evaluations", [
        'timeliness' => 5, 'professionalism' => 5, 'handling' => 5, 'communication' => 5,
    ])->assertStatus(201);

    // Second submission by the same user on the same request must be rejected.
    $this->postJson("/api/delivery-requests/{$req->id}/evaluations", [
        'timeliness' => 4, 'professionalism' => 4, 'handling' => 4, 'communication' => 4,
    ])
        ->assertStatus(409)
        ->assertJsonPath('error', 'evaluation_already_submitted');
});
