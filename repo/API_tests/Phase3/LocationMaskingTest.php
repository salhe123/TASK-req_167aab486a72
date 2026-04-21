<?php

use App\Models\PermissionGrant;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Str;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

function authedUser(Tenant $tenant, array $attrs = []): User {
    $user = User::factory()->forTenant($tenant)->withPassword('StrongTestPassword1')->create(array_merge(['username' => 'apiu'], $attrs));
    $role = Role::factory()->administrator()->create(['tenant_id' => $tenant->id]);
    $user->roles()->attach($role->id);
    return $user;
}

it('returns masked address and reduced precision when caller lacks grant', function () {
    $tenant = Tenant::factory()->create();
    $user = authedUser($tenant);
    \Laravel\Sanctum\Sanctum::actingAs($user);

    $create = $this->postJson('/api/locations', [
        'label' => 'Client Home',
        'addressFull' => '1247 Main St',
        'latFull' => 40.7128456,
        'lngFull' => -74.0060123,
    ])->assertStatus(201)->json();

    $res = $this->getJson('/api/locations/' . $create['data']['id']);
    $res->assertOk()
        ->assertJsonPath('data.address', '1200 Block, Main St')
        ->assertJsonPath('data.lat', 40.713)
        ->assertJsonPath('data.lng', -74.006)
        ->assertJsonPath('data.precision', 'reduced');
});

it('returns full precision and writes SENSITIVE_LOCATION_ACCESS audit when a grant is active', function () {
    $tenant = Tenant::factory()->create();
    $user = authedUser($tenant);
    \Laravel\Sanctum\Sanctum::actingAs($user);

    $locResp = $this->postJson('/api/locations', [
        'label' => 'Safe House',
        'addressFull' => '845 Willow Ln',
        'latFull' => 37.123456,
        'lngFull' => -122.654321,
    ])->json();
    $locId = $locResp['data']['id'];

    PermissionGrant::create([
        'id'            => (string) Str::uuid(),
        'tenant_id'     => $tenant->id,
        'user_id'       => $user->id,
        'resource_type' => 'sensitive_location',
        'resource_id'   => $locId,
        'reason'        => 'court-ordered',
        'granted_by'    => $user->id,
    ]);

    $res = $this->getJson('/api/locations/' . $locId)->assertOk();
    expect($res->json('data.address'))->toBe('845 Willow Ln');
    expect($res->json('data.precision'))->toBe('full');

    $auditCount = \App\Models\AuditLog::where('action', 'SENSITIVE_LOCATION_ACCESS')
        ->where('resource_id', $locId)
        ->count();
    expect($auditCount)->toBeGreaterThanOrEqual(1);
});

it('revoke reverts a subsequent read to masked', function () {
    $tenant = Tenant::factory()->create();
    $user = authedUser($tenant);
    \Laravel\Sanctum\Sanctum::actingAs($user);

    $locId = $this->postJson('/api/locations', [
        'label' => 'X', 'addressFull' => '500 A St', 'latFull' => 1.2345, 'lngFull' => 6.7890,
    ])->json('data.id');

    $grant = PermissionGrant::create([
        'id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'user_id' => $user->id,
        'resource_type' => 'sensitive_location', 'resource_id' => $locId,
        'reason' => 'x', 'granted_by' => $user->id,
    ]);

    $this->getJson('/api/locations/' . $locId)->assertJsonPath('data.precision', 'full');

    $this->postJson('/api/permission-grants/' . $grant->id . ':revoke')->assertOk();

    $this->getJson('/api/locations/' . $locId)->assertJsonPath('data.precision', 'reduced');
});
