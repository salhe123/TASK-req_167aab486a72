<?php

use App\Exceptions\DomainException;
use App\Models\ActiveSession;
use App\Services\Security\SessionCapService;
use Tests\Support\LexSeed;

/**
 * Strict workstation-blocking policy (prompt §2.5):
 * A second distinct device fingerprint must be blocked immediately,
 * not only when the session cap is reached.
 */
it('rejects the second distinct fingerprint with concurrent_login_blocked', function () {
    $tenant = LexSeed::tenant();
    $user = LexSeed::user($tenant);
    $svc = app(SessionCapService::class);

    $svc->registerSession($user, str_repeat('a', 64));

    expect(ActiveSession::where('user_id', $user->id)->whereNull('revoked_at')->count())->toBe(1);

    try {
        $svc->registerSession($user->fresh(), str_repeat('b', 64));
        test()->fail('Expected concurrent_login_blocked');
    } catch (DomainException $e) {
        expect($e->code())->toBe('concurrent_login_blocked');
        expect($e->details())->toMatchArray(['cap' => 2, 'active_sessions' => 1]);
    }

    expect(ActiveSession::where('user_id', $user->id)->whereNull('revoked_at')->count())->toBe(1);
});

it('revoking the only active session allows login from a new fingerprint', function () {
    $tenant = LexSeed::tenant();
    $user = LexSeed::user($tenant);
    $svc = app(SessionCapService::class);

    $a = $svc->registerSession($user, str_repeat('a', 64));
    $svc->revoke($a);

    // No active sessions — different fingerprint now allowed.
    $b = $svc->registerSession($user->fresh(), str_repeat('b', 64));
    expect($b->id)->not->toBeNull();

    // A third distinct fingerprint is blocked again.
    try {
        $svc->registerSession($user->fresh(), str_repeat('c', 64));
        test()->fail('Expected concurrent_login_blocked');
    } catch (DomainException $e) {
        expect($e->code())->toBe('concurrent_login_blocked');
    }

    expect(ActiveSession::where('user_id', $user->id)->whereNull('revoked_at')->count())->toBe(1);
});
