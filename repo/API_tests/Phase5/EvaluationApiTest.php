<?php

use App\Models\DeliveryRequest;
use App\Models\OpsReviewQueue;
use Illuminate\Support\Str;
use Tests\Support\LexSeed;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

function evApiSetup(): array {
    $tenant = LexSeed::tenant();
    $attorney = LexSeed::user($tenant, 'p1!23456789012');
    $courier  = LexSeed::user($tenant, 'p1!23456789012');
    LexSeed::give($attorney, 'Attorney');
    LexSeed::give($courier, 'Courier');
    $req = LexSeed::deliveryRequest($tenant, $attorney, $courier, DeliveryRequest::COMPLETED);
    return compact('tenant', 'attorney', 'courier', 'req');
}

it('POST /api/delivery-requests/{id}/evaluations requires a comment when any dim <= 2', function () {
    ['attorney' => $at, 'req' => $req] = evApiSetup();
    \Laravel\Sanctum\Sanctum::actingAs($at);

    $this->postJson("/api/delivery-requests/{$req->id}/evaluations", [
        'timeliness' => 2, 'professionalism' => 5, 'handling' => 5, 'communication' => 5,
    ])->assertStatus(422)
      ->assertJsonPath('error', 'comment_required');
});

it('submits an evaluation and returns flagged=false for the first submission', function () {
    ['attorney' => $at, 'req' => $req] = evApiSetup();
    \Laravel\Sanctum\Sanctum::actingAs($at);

    $res = $this->postJson("/api/delivery-requests/{$req->id}/evaluations", [
        'timeliness' => 5, 'professionalism' => 5, 'handling' => 5, 'communication' => 5,
    ])->assertStatus(201)->json();

    expect($res['flagged'])->toBeFalse();
});

it('anonymized read for non-Ops strips submitter and nulls small-sample scores', function () {
    ['attorney' => $at, 'req' => $req] = evApiSetup();
    \Laravel\Sanctum\Sanctum::actingAs($at);

    $eval = $this->postJson("/api/delivery-requests/{$req->id}/evaluations", [
        'timeliness' => 5, 'professionalism' => 5, 'handling' => 5, 'communication' => 5,
    ])->assertStatus(201)->json();

    $read = $this->getJson('/api/evaluations/' . $eval['id'])->assertOk()->json();
    expect($read)->not->toHaveKey('submitted_by_user_id')
        ->and($read['overall_score'])->toBeNull()
        ->and($read['dimensions'])->toBeNull();
});

it('returns 404 for an unknown evaluation id', function () {
    $tenant = LexSeed::tenant();
    $u = LexSeed::user($tenant, 'p1!23456789012');
    \Laravel\Sanctum\Sanctum::actingAs($u);
    $bogus = '00000000-0000-0000-0000-000000000099';
    $this->getJson("/api/evaluations/{$bogus}")->assertStatus(404);
});

it('returns 404 when submitting an evaluation against an unknown request', function () {
    $tenant = LexSeed::tenant();
    $u = LexSeed::user($tenant, 'p1!23456789012');
    LexSeed::give($u, 'Attorney');
    \Laravel\Sanctum\Sanctum::actingAs($u);
    $bogus = '00000000-0000-0000-0000-000000000099';
    $this->postJson("/api/delivery-requests/{$bogus}/evaluations", [
        'timeliness' => 5, 'professionalism' => 5, 'handling' => 5, 'communication' => 5,
    ])->assertStatus(404);
});
