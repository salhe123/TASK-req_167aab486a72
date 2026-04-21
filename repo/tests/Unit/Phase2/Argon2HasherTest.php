<?php

use App\Services\Security\Argon2Hasher;

it('hashes and verifies with argon2id', function () {
    $h = new Argon2Hasher(['memory' => 65536, 'time' => 2, 'threads' => 1]);
    $hash = $h->hash('correct horse battery staple');
    expect($h->verify('correct horse battery staple', $hash))->toBeTrue();
    expect($h->verify('WRONG', $hash))->toBeFalse();
});

it('rejects non-argon2id hashes', function () {
    $h = new Argon2Hasher(['memory' => 65536, 'time' => 2, 'threads' => 1]);
    $bcrypt = password_hash('pw', PASSWORD_BCRYPT);
    expect($h->verify('pw', $bcrypt))->toBeFalse();
});
