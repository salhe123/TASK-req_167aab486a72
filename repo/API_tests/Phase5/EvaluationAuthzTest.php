<?php

use App\Models\DeliveryRequest;
use Tests\Support\LexSeed;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

function evAuthzSetup(): array {
    $tenant   = LexSeed::tenant();
    $attorney = LexSeed::user($tenant, 'p1!23456789012');
    $other    = LexSeed::user($tenant, 'p1!23456789012');
    $courier  = LexSeed::user($tenant, 'p1!23456789012');
    LexSeed::give($attorney, 'Attorney');
    LexSeed::give($other, 'Attorney');
    LexSeed::give($courier, 'Courier');
    $req = LexSeed::deliveryRequest($tenant, $attorney, $courier, DeliveryRequest::COMPLETED);
    return compact('tenant', 'attorney', 'other', 'courier', 'req');
}

it('returns 403 when a non-requester attorney tries to submit an evaluation', function () {
    ['other' => $other, 'req' => $req] = evAuthzSetup();
    \Laravel\Sanctum\Sanctum::actingAs($other);

    $this->postJson("/api/delivery-requests/{$req->id}/evaluations", [
        'timeliness' => 5, 'professionalism' => 5, 'handling' => 5, 'communication' => 5,
    ])->assertStatus(403)->assertJsonPath('error', 'forbidden');
});

it('returns 403 when a courier attempts to submit an evaluation', function () {
    ['courier' => $courier, 'req' => $req] = evAuthzSetup();
    \Laravel\Sanctum\Sanctum::actingAs($courier);

    $this->postJson("/api/delivery-requests/{$req->id}/evaluations", [
        'timeliness' => 5, 'professionalism' => 5, 'handling' => 5, 'communication' => 5,
    ])->assertStatus(403)->assertJsonPath('error', 'forbidden');
});

it('returns 409 invalid_state when submitting evaluation for a non-COMPLETED request', function () {
    $tenant   = LexSeed::tenant();
    $attorney = LexSeed::user($tenant, 'p1!23456789012');
    $courier  = LexSeed::user($tenant, 'p1!23456789012');
    LexSeed::give($attorney, 'Attorney');
    LexSeed::give($courier, 'Courier');
    $req = LexSeed::deliveryRequest($tenant, $attorney, $courier, DeliveryRequest::ASSIGNED);
    \Laravel\Sanctum\Sanctum::actingAs($attorney);

    $this->postJson("/api/delivery-requests/{$req->id}/evaluations", [
        'timeliness' => 5, 'professionalism' => 5, 'handling' => 5, 'communication' => 5,
    ])->assertStatus(409)->assertJsonPath('error', 'invalid_state');
});

it('GET /api/evaluations returns only the calling user own evaluations for non-Ops', function () {
    ['attorney' => $at, 'other' => $other, 'courier' => $courier, 'req' => $req] = evAuthzSetup();

    // attorney submits their evaluation
    \Laravel\Sanctum\Sanctum::actingAs($at);
    $evalId = $this->postJson("/api/delivery-requests/{$req->id}/evaluations", [
        'timeliness' => 5, 'professionalism' => 5, 'handling' => 5, 'communication' => 5,
    ])->assertStatus(201)->json('id');

    // other attorney cannot read it
    \Laravel\Sanctum\Sanctum::actingAs($other);
    $this->getJson("/api/evaluations/{$evalId}")->assertStatus(403);
});
