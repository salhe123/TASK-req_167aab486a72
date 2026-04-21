<?php

use App\Models\Tenant;
use App\Models\User;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

it('POST /api/auth/login returns token and user shape on success', function () {
    $tenant = Tenant::factory()->create();
    User::factory()->forTenant($tenant)->withPassword('CorrectHorseStaple42')->create(['username' => 'lex']);

    $res = $this->postJson('/api/auth/login', [
        'username'  => 'lex',
        'password'  => 'CorrectHorseStaple42',
        'tenant_id' => $tenant->id,
    ]);

    $res->assertOk()
        ->assertJsonStructure([
            'token',
            'user' => ['id', 'username', 'tenant_id', 'must_change_password', 'roles'],
            'session' => ['id', 'issued_at'],
        ])
        ->assertJsonPath('user.tenant_id', $tenant->id)
        ->assertJsonPath('user.username', 'lex');
});

it('returns 401 invalid_credentials for a wrong password', function () {
    $tenant = Tenant::factory()->create();
    User::factory()->forTenant($tenant)->withPassword('CorrectPassword12')->create(['username' => 'lex']);

    $res = $this->postJson('/api/auth/login', [
        'username' => 'lex',
        'password' => 'wrong',
        'tenant_id' => $tenant->id,
    ]);

    $res->assertStatus(401)
        ->assertJsonPath('error', 'invalid_credentials');
});

it('returns 423 locked once 5 failed attempts are recorded', function () {
    $tenant = Tenant::factory()->create();
    User::factory()->forTenant($tenant)->withPassword('CorrectPassword12')->create(['username' => 'lex']);

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/auth/login', [
            'username' => 'lex',
            'password' => 'wrong',
            'tenant_id' => $tenant->id,
        ]);
    }

    $res = $this->postJson('/api/auth/login', [
        'username' => 'lex',
        'password' => 'CorrectPassword12',
        'tenant_id' => $tenant->id,
    ]);
    $res->assertStatus(423)
        ->assertJsonPath('error', 'locked');
});

it('same username in two tenants: login scoped to correct tenant only', function () {
    $tenantA = \App\Models\Tenant::factory()->create();
    $tenantB = \App\Models\Tenant::factory()->create();

    // Both tenants have a user named "shared" — completely separate records.
    User::factory()->forTenant($tenantA)->withPassword('Alpha!1234567')->create(['username' => 'shared']);
    $userB = User::factory()->forTenant($tenantB)->withPassword('Beta!1234567')->create(['username' => 'shared']);

    // Login with tenantB's id and tenantB's password — returns tenantB user.
    $res = $this->postJson('/api/auth/login', [
        'username'  => 'shared',
        'password'  => 'Beta!1234567',
        'tenant_id' => $tenantB->id,
    ]);

    $res->assertOk()
        ->assertJsonPath('user.tenant_id', $tenantB->id)
        ->assertJsonPath('user.id', $userB->id);

    // Wrong tenant: tenantA's id but tenantB's password — must return 401.
    $this->postJson('/api/auth/login', [
        'username'  => 'shared',
        'password'  => 'Beta!1234567',
        'tenant_id' => $tenantA->id,
    ])->assertStatus(401)->assertJsonPath('error', 'invalid_credentials');
});

it('returns 409 concurrent_login_blocked when over the cap', function () {
    $tenant = Tenant::factory()->create();
    User::factory()->forTenant($tenant)->withPassword('CorrectPassword12')->create(['username' => 'lex']);

    // 3 distinct browsers. Second login sets a cookie so same browser reuses.
    $this->withServerVariables(['HTTP_USER_AGENT' => 'UA-1', 'REMOTE_ADDR' => '1.1.1.1'])
        ->postJson('/api/auth/login', ['username' => 'lex', 'password' => 'CorrectPassword12', 'tenant_id' => $tenant->id]);
    $this->withServerVariables(['HTTP_USER_AGENT' => 'UA-2', 'REMOTE_ADDR' => '2.2.2.2'])
        ->postJson('/api/auth/login', ['username' => 'lex', 'password' => 'CorrectPassword12', 'tenant_id' => $tenant->id]);
    $res = $this->withServerVariables(['HTTP_USER_AGENT' => 'UA-3', 'REMOTE_ADDR' => '3.3.3.3'])
        ->postJson('/api/auth/login', ['username' => 'lex', 'password' => 'CorrectPassword12', 'tenant_id' => $tenant->id]);

    $res->assertStatus(409)->assertJsonPath('error', 'concurrent_login_blocked');
});
