<?php

use App\Models\DeliveryRequest;
use App\Services\Rbac\AbacService;
use Tests\Support\LexSeed;

it('evaluation:read:full requires Operations or Administrator', function () {
    $tenant = LexSeed::tenant();
    $attorney = LexSeed::user($tenant);
    LexSeed::give($attorney, 'Attorney');
    $ops = LexSeed::user($tenant);
    LexSeed::give($ops, 'Operations');

    $abac = app(AbacService::class);
    expect($abac->can($attorney, 'evaluation:read:full', null))->toBeFalse()
        ->and($abac->can($ops, 'evaluation:read:full', null))->toBeTrue();
});

it('delivery_request:read honors attorney/courier scopes and ops/admin override', function () {
    $tenant = LexSeed::tenant();
    $attorney = LexSeed::user($tenant);
    $courier  = LexSeed::user($tenant);
    $stranger = LexSeed::user($tenant);
    $ops = LexSeed::user($tenant);
    LexSeed::give($ops, 'Operations');

    $req = LexSeed::deliveryRequest($tenant, $attorney, $courier, DeliveryRequest::ASSIGNED);

    $abac = app(AbacService::class);
    expect($abac->can($attorney, 'delivery_request:read', $req))->toBeTrue()
        ->and($abac->can($courier,  'delivery_request:read', $req))->toBeTrue()
        ->and($abac->can($ops,      'delivery_request:read', $req))->toBeTrue()
        ->and($abac->can($stranger, 'delivery_request:read', $req))->toBeFalse();
});

it('returns false for unknown actions', function () {
    $tenant = LexSeed::tenant();
    $u = LexSeed::user($tenant);
    expect(app(AbacService::class)->can($u, 'nonexistent:thing', null))->toBeFalse();
});
