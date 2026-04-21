<?php

use App\Models\PermissionGrant;
use Illuminate\Support\Str;
use Tests\Support\LexSeed;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

it('non-admin cannot create or revoke permission grants', function () {
    $tenant = LexSeed::tenant();
    $u = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($u, 'Attorney');
    \Laravel\Sanctum\Sanctum::actingAs($u);

    $this->postJson('/api/permission-grants', [
        'user_id' => $u->id, 'resource_type' => 'sensitive_location', 'reason' => 'x',
    ])->assertStatus(403)->assertJsonPath('error', 'forbidden');

    $fake = '00000000-0000-0000-0000-000000000099';
    $this->postJson("/api/permission-grants/{$fake}:revoke")
        ->assertStatus(403);
});

it('admin creates a grant and revokes it', function () {
    $tenant = LexSeed::tenant();
    $admin = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($admin, 'Administrator');
    $target = LexSeed::user($tenant, 'Password!2345678');
    \Laravel\Sanctum\Sanctum::actingAs($admin);

    $grant = $this->postJson('/api/permission-grants', [
        'user_id' => $target->id,
        'resource_type' => 'sensitive_location',
        'resource_id' => null,
        'reason' => 'Court order',
    ])->assertStatus(201)->json();

    expect($grant['user_id'])->toBe($target->id)
        ->and($grant['resource_type'])->toBe('sensitive_location');

    $this->postJson("/api/permission-grants/{$grant['id']}:revoke")->assertOk();

    // Second revoke is idempotent, not an error.
    $this->postJson("/api/permission-grants/{$grant['id']}:revoke")
        ->assertOk()->assertJsonPath('already_revoked', true);
});

it('creating a grant for a foreign-tenant user_id must fail', function () {
    $tenantA = LexSeed::tenant();
    $tenantB = LexSeed::tenant();
    $admin = LexSeed::user($tenantA, 'Password!2345678');
    LexSeed::give($admin, 'Administrator');
    $foreignUser = LexSeed::user($tenantB, 'Password!2345678');
    \Laravel\Sanctum\Sanctum::actingAs($admin);

    // Attempt to grant permission to a user in tenantB while acting as tenantA admin.
    $this->postJson('/api/permission-grants', [
        'user_id'       => $foreignUser->id,
        'resource_type' => 'sensitive_location',
        'reason'        => 'cross-tenant probe',
    ])->assertStatus(422); // foreign user_id not visible/valid in this tenant context
});

it('revoking a missing grant returns 404', function () {
    $tenant = LexSeed::tenant();
    $admin = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($admin, 'Administrator');
    \Laravel\Sanctum\Sanctum::actingAs($admin);

    $fake = '00000000-0000-0000-0000-000000000099';
    $this->postJson("/api/permission-grants/{$fake}:revoke")->assertStatus(404);
});
