<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Security\Argon2Hasher;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Idempotently seeds a demo tenant, the four role archetypes, and three
 * reference users (Admin / User / Read-Only) documented in README.md.
 *
 * Re-running this seeder does not duplicate rows because each insert is
 * keyed by stable fields (tenant name + role name + username).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        /** @var Argon2Hasher $hasher */
        $hasher = app(Argon2Hasher::class);

        // Deterministic UUID so README can document it for reviewer login.
        $tenant = Tenant::firstOrCreate(
            ['name' => 'LexRoute Demo Firm'],
            ['id' => '10000000-0000-4000-8000-000000000001', 'is_active' => true],
        );

        $this->seedPermissionCatalog();

        $roles = [
            'Administrator' => Role::firstOrCreate(
                ['tenant_id' => $tenant->id, 'name' => 'Administrator'],
                ['id' => (string) Str::uuid(), 'field_view_allowlist' => []],
            ),
            'Attorney' => Role::firstOrCreate(
                ['tenant_id' => $tenant->id, 'name' => 'Attorney'],
                ['id' => (string) Str::uuid(), 'field_view_allowlist' => []],
            ),
            'Courier' => Role::firstOrCreate(
                ['tenant_id' => $tenant->id, 'name' => 'Courier'],
                ['id' => (string) Str::uuid(), 'field_view_allowlist' => []],
            ),
            'Operations' => Role::firstOrCreate(
                ['tenant_id' => $tenant->id, 'name' => 'Operations'],
                ['id' => (string) Str::uuid(), 'field_view_allowlist' => []],
            ),
        ];

        $users = [
            ['username' => 'admin@example.com', 'password' => 'AdminTest123!', 'role' => 'Administrator', 'display_name' => 'Demo Admin'],
            ['username' => 'user@example.com',  'password' => 'UserTest123!',  'role' => 'Attorney',      'display_name' => 'Demo User'],
            ['username' => 'guest@example.com', 'password' => 'GuestTest123!', 'role' => 'Courier',       'display_name' => 'Demo Guest'],
        ];

        foreach ($users as $u) {
            $user = User::firstOrCreate(
                ['tenant_id' => $tenant->id, 'username' => $u['username']],
                [
                    'id'             => (string) Str::uuid(),
                    'password_hash'  => $hasher->hash($u['password']),
                    'display_name'   => $u['display_name'],
                    'is_active'      => true,
                ],
            );
            $role = $roles[$u['role']];
            if (! $user->roles()->where('roles.id', $role->id)->exists()) {
                $user->roles()->attach($role->id);
            }
        }

        // Default service tiers for the demo tenant.
        (new ServiceTierSeeder())->run();
    }

    private function seedPermissionCatalog(): void
    {
        $catalog = [
            ['tier', 'create:rush'],
            ['tier', 'create:after_hours'],
            ['audit', 'export'],
            ['delivery_request', 'read'],
            ['delivery_request', 'update'],
            ['evaluation', 'read:full'],
        ];
        foreach ($catalog as [$resource, $action]) {
            Permission::firstOrCreate(
                ['resource' => $resource, 'action' => $action],
                ['id' => (string) Str::uuid()],
            );
        }
    }
}
