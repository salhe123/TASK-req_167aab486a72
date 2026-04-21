<?php

use Illuminate\Support\Facades\DB;
use Tests\Support\LexSeed;

/**
 * Regression guard for tenant-context leakage on unauthenticated auth routes.
 *
 * AuthController manually binds `app.tenant_id` for login/recovery (because
 * BindTenantConnection doesn't run on unauthenticated routes). If the binding
 * isn't reset in a `finally`, a reused worker connection could leak the
 * previous request's tenant context into the next request.
 *
 * These tests prove the session var is cleared after the request handler
 * completes — both on the success path and after a failure inside AuthService.
 */

it('clears app.tenant_id after a successful login', function () {
    $tenant = LexSeed::tenant();
    $user   = LexSeed::user($tenant, 'StrongPassword123', ['username' => 'leak_success']);

    // Start from a known-empty context.
    DB::statement("SELECT set_config('app.tenant_id', '', false)");

    $this->postJson('/api/auth/login', [
        'username'  => 'leak_success',
        'password'  => 'StrongPassword123',
        'tenant_id' => $tenant->id,
    ])->assertOk();

    $after = DB::selectOne("SELECT current_setting('app.tenant_id', true) AS v")->v;
    expect($after)->toBe('');
});

it('clears app.tenant_id even when login throws (wrong password)', function () {
    $tenant = LexSeed::tenant();
    LexSeed::user($tenant, 'StrongPassword123', ['username' => 'leak_failure']);

    DB::statement("SELECT set_config('app.tenant_id', '', false)");

    $this->postJson('/api/auth/login', [
        'username'  => 'leak_failure',
        'password'  => 'WrongPassword!!',
        'tenant_id' => $tenant->id,
    ])->assertStatus(401);

    $after = DB::selectOne("SELECT current_setting('app.tenant_id', true) AS v")->v;
    expect($after)->toBe('');
});
