<?php

use App\Models\Tenant;
use App\Models\User;
use Tests\Support\LexSeed;

it('rejects tokens with created_at beyond the allowed skew', function () {
    $tenant = LexSeed::tenant();
    $user = LexSeed::user($tenant, 'Password!2345');
    $token = $user->createToken('t');
    // Force the token creation time into the future.
    $token->accessToken->created_at = now()->addSeconds(1000);
    $token->accessToken->save();

    $this->withHeader('Authorization', 'Bearer ' . $token->plainTextToken)
        ->getJson('/api/auth/me')
        ->assertStatus(401)
        ->assertJsonPath('error', 'token_skew_exceeded');
});

it('rejects tokens older than the maximum age', function () {
    $tenant = LexSeed::tenant();
    $user = LexSeed::user($tenant, 'Password!2345');
    $token = $user->createToken('t');
    $token->accessToken->created_at = now()->subYears(2);
    $token->accessToken->save();

    $this->withHeader('Authorization', 'Bearer ' . $token->plainTextToken)
        ->getJson('/api/auth/me')
        ->assertStatus(401)
        ->assertJsonPath('error', 'token_expired');
});

it('accepts a fresh token', function () {
    $tenant = LexSeed::tenant();
    $user = LexSeed::user($tenant, 'Password!2345');

    // Use AuthService::issueScopedToken so the token is bound to an
    // active_sessions row — EnforceActiveSession rejects un-bound tokens.
    $issued = app(\App\Services\Auth\AuthService::class)
        ->issueScopedToken($user, 'test-fp', 'test');

    $this->withHeader('Authorization', 'Bearer ' . $issued['token'])
        ->getJson('/api/auth/me')->assertOk();
});
