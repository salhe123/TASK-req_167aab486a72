<?php

use App\Models\AuditLog;
use App\Models\Role;
use Tests\Support\LexSeed;
use Laravel\Sanctum\Sanctum;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

it('admin can list tenant roles', function () {
    $tenant = LexSeed::tenant();
    $admin  = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($admin, 'Administrator');

    Sanctum::actingAs($admin);
    $res = $this->getJson('/api/admin/roles')->assertOk()->json();
    expect(collect($res['data'])->pluck('name')->all())->toContain('Administrator');
});

it('non-admin cannot list tenant roles', function () {
    $tenant   = LexSeed::tenant();
    $attorney = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorney, 'Attorney');

    Sanctum::actingAs($attorney);
    $this->getJson('/api/admin/roles')->assertStatus(403);
});

it('admin can create a new role', function () {
    $tenant = LexSeed::tenant();
    $admin  = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($admin, 'Administrator');

    Sanctum::actingAs($admin);
    $this->postJson('/api/admin/roles', ['name' => 'Dispatcher'])
        ->assertStatus(201)
        ->assertJsonPath('name', 'Dispatcher');

    expect(Role::query()->where('tenant_id', $tenant->id)->where('name', 'Dispatcher')->exists())->toBeTrue();
    expect(AuditLog::where('action', 'ROLE_CREATED')->exists())->toBeTrue();
});

it('creating a duplicate role name returns 409', function () {
    $tenant = LexSeed::tenant();
    $admin  = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($admin, 'Administrator');

    Sanctum::actingAs($admin);
    $this->postJson('/api/admin/roles', ['name' => 'Administrator'])
        ->assertStatus(409)
        ->assertJsonPath('error', 'duplicate_role');
});

it('admin can assign and unassign a role on a user', function () {
    $tenant = LexSeed::tenant();
    $admin  = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($admin, 'Administrator');
    $target = LexSeed::user($tenant, 'Password!2345');
    $role   = LexSeed::role($tenant, 'Dispatcher');

    Sanctum::actingAs($admin);
    $this->postJson("/api/admin/users/{$target->id}/roles", ['role_id' => $role->id])
        ->assertOk();
    expect($target->roles()->where('roles.id', $role->id)->exists())->toBeTrue();

    $this->deleteJson("/api/admin/users/{$target->id}/roles/{$role->id}")
        ->assertOk();
    expect($target->roles()->where('roles.id', $role->id)->exists())->toBeFalse();
});
