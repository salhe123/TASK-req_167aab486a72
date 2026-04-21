<?php

use App\Exceptions\DomainException;

it('carries a stable code, status, and details payload', function () {
    $e = DomainException::of('my_code', 'boom', 418, ['x' => 1]);
    expect($e->code())->toBe('my_code')
        ->and($e->status())->toBe(418)
        ->and($e->getMessage())->toBe('boom')
        ->and($e->details())->toBe(['x' => 1]);
});

it('defaults to status 400 and empty details', function () {
    $e = DomainException::of('c', 'm');
    expect($e->status())->toBe(400)->and($e->details())->toBe([]);
});
