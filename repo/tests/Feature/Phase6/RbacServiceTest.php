<?php

use App\Exceptions\DomainException;
use App\Services\Rbac\RbacService;
use Tests\Support\LexSeed;

it('allows and asserts based on role-permission linkage', function () {
    $tenant = LexSeed::tenant();
    $user = LexSeed::user($tenant);
    LexSeed::grantCapability($user, 'Courier', 'delivery_request', 'update');
    $rbac = app(RbacService::class);
    expect($rbac->allows($user, 'delivery_request', 'update'))->toBeTrue()
        ->and($rbac->allows($user, 'delivery_request', 'destroy'))->toBeFalse();
    $rbac->assert($user, 'delivery_request', 'update');
});

it('throws when asserting a missing capability', function () {
    $tenant = LexSeed::tenant();
    $user = LexSeed::user($tenant);
    LexSeed::give($user, 'Courier');
    try {
        app(RbacService::class)->assert($user, 'delivery_request', 'update');
        test()->fail('Expected forbidden');
    } catch (DomainException $e) {
        expect($e->code())->toBe('forbidden');
    }
});
