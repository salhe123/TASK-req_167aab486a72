<?php

use App\Exceptions\DomainException;
use App\Services\Rbac\TierEntitlementService;
use Tests\Support\LexSeed;

it('STANDARD tier is always allowed', function () {
    $tenant = LexSeed::tenant();
    $u = LexSeed::user($tenant);
    app(TierEntitlementService::class)->assertCanCreate($u, 'STANDARD');
    expect(true)->toBeTrue();
});

it('RUSH_2H is blocked without the capability', function () {
    $tenant = LexSeed::tenant();
    $u = LexSeed::user($tenant);
    LexSeed::give($u, 'Attorney');
    try {
        app(TierEntitlementService::class)->assertCanCreate($u, 'RUSH_2H');
        test()->fail('Expected tier_not_entitled');
    } catch (DomainException $e) {
        expect($e->code())->toBe('tier_not_entitled');
    }
});

it('AFTER_HOURS allowed when capability is present', function () {
    $tenant = LexSeed::tenant();
    $u = LexSeed::user($tenant);
    LexSeed::grantCapability($u, 'Attorney', 'tier', 'create:after_hours');
    app(TierEntitlementService::class)->assertCanCreate($u, 'AFTER_HOURS');
    expect(true)->toBeTrue();
});
