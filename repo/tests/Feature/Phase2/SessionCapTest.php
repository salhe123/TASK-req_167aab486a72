<?php

use App\Models\PermissionGrant;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Auth\AuthService;
use App\Exceptions\DomainException;

it('reuses the same active_session row for the same fingerprint', function () {
    /** @var AuthService $auth */
    $auth = app(AuthService::class);
    $tenant = Tenant::factory()->create();
    $user = User::factory()->forTenant($tenant)->withPassword('StrongPassword123')->create(['username' => 'alice']);

    $req = ['user_agent' => 'UA-A', 'ip' => '10.0.0.1', 'cookie_nonce' => 'n1'];
    $first  = $auth->login($user, 'StrongPassword123', $req);
    $second = $auth->login($user->fresh(), 'StrongPassword123', $req);

    expect($first['session']->id)->toBe($second['session']->id);
});

// Strict workstation policy: any second distinct device fingerprint must be blocked immediately,
// not only once the cap is reached (prompt §2.5).
it('blocks a second distinct fingerprint immediately with concurrent_login_blocked', function () {
    /** @var AuthService $auth */
    $auth = app(AuthService::class);
    $tenant = Tenant::factory()->create();
    $user = User::factory()->forTenant($tenant)->withPassword('StrongPassword123')->create(['username' => 'bob']);

    $auth->login($user, 'StrongPassword123', ['user_agent' => 'UA-1', 'ip' => '1.1.1.1', 'cookie_nonce' => 'a']);

    try {
        $auth->login($user->fresh(), 'StrongPassword123', ['user_agent' => 'UA-2', 'ip' => '1.1.1.2', 'cookie_nonce' => 'b']);
        $this->fail('Expected concurrent_login_blocked');
    } catch (DomainException $e) {
        expect($e->code())->toBe('concurrent_login_blocked')
            ->and($e->status())->toBe(409);
    }
});

it('admin_override allows different workstation but still enforces the hard cap', function () {
    /** @var AuthService $auth */
    $auth = app(AuthService::class);
    $tenant = Tenant::factory()->create();
    $user = User::factory()->forTenant($tenant)->withPassword('StrongPassword123')->create(['username' => 'carol']);

    PermissionGrant::create([
        'id'            => (string) \Illuminate\Support\Str::uuid(),
        'tenant_id'     => $tenant->id,
        'user_id'       => $user->id,
        'resource_type' => 'admin_override:allow_concurrent',
        'reason'        => 'shift hand-off',
        'granted_by'    => $user->id,
    ]);

    $auth->login($user, 'StrongPassword123', ['user_agent' => 'UA-1', 'ip' => '1.1.1.1', 'cookie_nonce' => 'a']);
    $second = $auth->login($user->fresh(), 'StrongPassword123', ['user_agent' => 'UA-2', 'ip' => '1.1.1.2', 'cookie_nonce' => 'b']);
    $third  = $auth->login($user->fresh(), 'StrongPassword123', ['user_agent' => 'UA-3', 'ip' => '1.1.1.3', 'cookie_nonce' => 'c']);

    expect($second['session'])->not->toBeNull()
        ->and($third['session'])->not->toBeNull();

    // Hard cap: even with admin override, only the last 2 sessions remain active.
    $active = \App\Models\ActiveSession::where('user_id', $user->id)
        ->whereNull('revoked_at')->count();
    expect($active)->toBe(2);
});
