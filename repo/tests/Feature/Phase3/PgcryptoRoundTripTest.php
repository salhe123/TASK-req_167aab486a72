<?php

use App\Services\Crypto\PgcryptoCipher;

it('pgcrypto encrypts then decrypts cleanly', function () {
    /** @var PgcryptoCipher $c */
    $c = app(PgcryptoCipher::class);
    $plain = 'The quick brown fox jumps over 1247 Main St.';
    $cipher = $c->encrypt($plain);
    expect($cipher)->not->toBe($plain);
    expect($c->decrypt($cipher))->toBe($plain);
});

it('raw bytea in the DB looks like gibberish, not plaintext', function () {
    /** @var PgcryptoCipher $c */
    $c = app(PgcryptoCipher::class);
    $plain = 'very secret street address';
    $cipher = $c->encrypt($plain);
    expect(strpos($cipher, $plain))->toBeFalse();
});
