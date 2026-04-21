<?php

use App\Models\Tenant;
use App\Models\User;
use App\Services\Auth\AuthService;
use App\Exceptions\DomainException;

it('locks the account after 5 failed attempts inside the 15-min window', function () {
    /** @var AuthService $auth */
    $auth = app(AuthService::class);

    $tenant = Tenant::factory()->create();
    $user = User::factory()->forTenant($tenant)->withPassword('SuperSecret12')->create([
        'username' => 'lockme',
    ]);

    $req = ['user_agent' => 'UA', 'ip' => '1.1.1.1', 'cookie_nonce' => 'n'];

    for ($i = 0; $i < 4; $i++) {
        try {
            $auth->login($user, 'WRONG', $req);
        } catch (DomainException $e) {
            expect($e->code())->toBe('invalid_credentials');
        }
    }

    // 5th attempt still errors as invalid_credentials, but the user row is now locked.
    try {
        $auth->login($user, 'WRONG', $req);
    } catch (DomainException $e) {}

    $user->refresh();
    expect($user->failed_attempts)->toBe(5)
        ->and($user->locked_until)->not->toBeNull();

    // Any further attempt, even with correct password, returns 423 while locked.
    try {
        $auth->login($user->fresh(), 'SuperSecret12', $req);
        $this->fail('Expected DomainException (locked).');
    } catch (DomainException $e) {
        expect($e->code())->toBe('locked')
            ->and($e->status())->toBe(423);
    }
});
