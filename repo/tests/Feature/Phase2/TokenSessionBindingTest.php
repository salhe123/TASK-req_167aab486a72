<?php

use App\Models\ActiveSession;
use App\Services\Auth\AuthService;
use Tests\Support\LexSeed;

/**
 * Proves that every token issued via AuthService::issueScopedToken() is bound
 * to an `active_sessions` row, and that the EnforceActiveSession middleware
 * rejects a token whose session row is revoked (or missing).
 */

it('issueScopedToken writes the token id onto an active_sessions row', function () {
    $tenant = LexSeed::tenant();
    $user   = LexSeed::user($tenant, 'StrongPassword123');

    $result = app(AuthService::class)->issueScopedToken($user, str_repeat('a', 64), 'test-token');

    expect($result['session'])->toBeInstanceOf(ActiveSession::class);
    expect($result['session']->token_id)->not->toBeNull();

    $tokenId = explode('|', $result['token'], 2)[0];
    expect($result['session']->token_id)->toBe($tokenId);
});

it('revoking an active_sessions row invalidates the corresponding bearer token', function () {
    $tenant = LexSeed::tenant();
    $user   = LexSeed::user($tenant, 'StrongPassword123');
    LexSeed::give($user, 'Attorney');

    $result  = app(AuthService::class)->issueScopedToken($user, str_repeat('b', 64), 'test-token');
    $token   = $result['token'];
    $session = $result['session'];

    // Token works while the session is live.
    $this->withHeader('Authorization', 'Bearer ' . $token)
        ->getJson('/api/auth/me')
        ->assertOk();

    // Revoke the session row.
    $session->revoked_at = now();
    $session->save();

    // Middleware rejects the bearer token now.
    $this->withHeader('Authorization', 'Bearer ' . $token)
        ->getJson('/api/auth/me')
        ->assertStatus(401)
        ->assertJsonPath('error', 'session_revoked');
});
