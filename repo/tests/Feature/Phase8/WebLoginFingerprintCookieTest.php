<?php

use Tests\Support\LexSeed;

/**
 * Verifies that the web login path mints and persists a stable `lex_fp`
 * cookie so that two browsers with identical UA/IP still receive distinct
 * device fingerprints. This is the same behaviour the API login path
 * guarantees — before this fix only the API surface set the cookie.
 */

it('web login sets lex_fp cookie on first login', function () {
    $tenant = LexSeed::tenant();
    LexSeed::user($tenant, 'StrongPassword123', ['username' => 'alice']);

    $response = $this->post('/login', [
        'username'  => 'alice',
        'password'  => 'StrongPassword123',
        'tenant_id' => $tenant->id,
    ]);

    $response->assertRedirect();
    // Laravel's test client collects returned cookies via `getCookie`.
    $cookie = $response->getCookie('lex_fp');
    expect($cookie)->not->toBeNull();
    expect(strlen($cookie->getValue()))->toBeGreaterThanOrEqual(16);
    expect($cookie->isHttpOnly())->toBeTrue();
});

it('web login reuses an existing lex_fp cookie on subsequent logins', function () {
    $tenant = LexSeed::tenant();
    LexSeed::user($tenant, 'StrongPassword123', ['username' => 'bob']);

    $nonce = str_repeat('a', 32);
    $response = $this->withCookie('lex_fp', $nonce)->post('/login', [
        'username'  => 'bob',
        'password'  => 'StrongPassword123',
        'tenant_id' => $tenant->id,
    ]);

    $response->assertRedirect();
    $cookie = $response->getCookie('lex_fp');
    expect($cookie)->not->toBeNull();
    expect($cookie->getValue())->toBe($nonce);
});
