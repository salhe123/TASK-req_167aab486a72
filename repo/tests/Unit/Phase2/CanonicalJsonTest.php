<?php

use App\Support\CanonicalJson;

it('sorts object keys deterministically at every depth', function () {
    $a = CanonicalJson::encode(['b' => 1, 'a' => ['z' => 2, 'y' => 1]]);
    $b = CanonicalJson::encode(['a' => ['y' => 1, 'z' => 2], 'b' => 1]);
    expect($a)->toBe($b)
        ->and($a)->toBe('{"a":{"y":1,"z":2},"b":1}');
});

it('preserves list order', function () {
    $a = CanonicalJson::encode(['xs' => [3, 1, 2]]);
    expect($a)->toBe('{"xs":[3,1,2]}');
});

it('produces a reproducible sha256 hash', function () {
    $p = ['resource' => 'user', 'action' => 'LOGIN', 'session' => ['id' => 'abc']];
    $h1 = hash('sha256', CanonicalJson::encode($p));
    $h2 = hash('sha256', CanonicalJson::encode(['session' => ['id' => 'abc'], 'action' => 'LOGIN', 'resource' => 'user']));
    expect($h1)->toBe($h2);
});
