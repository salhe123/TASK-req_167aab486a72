<?php

namespace Tests\Support;

use App\Models\AllowBlockListEntry;
use App\Models\DeliveryRequest;
use App\Models\Location;
use App\Models\Permission;
use App\Models\PermissionGrant;
use App\Models\Role;
use App\Models\RouteStop;
use App\Models\ServiceTier;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Small factory helpers that callers share across Feature and API tests.
 * Each helper is deliberately narrow — tests still spell out the scenario
 * they care about.
 *
 * Under fail-closed RLS every seed helper binds the Postgres session var
 * (`app.tenant_id`) to the tenant it is seeding for. That mirrors what
 * BindTenantConnection does in the HTTP flow but works for direct Eloquent
 * writes in test bodies.
 */
class LexSeed
{
    private static function bind(Tenant $tenant): void
    {
        app(TenantContext::class)->set($tenant->id);
        DB::statement("SELECT set_config('app.tenant_id', ?, false)", [$tenant->id]);
    }

    public static function tenant(array $attrs = []): Tenant
    {
        // Creating a tenant row itself must happen outside per-tenant RLS
        // scope — clear the context first, create, then re-bind to the new one.
        DB::statement("SELECT set_config('app.tenant_id', '', false)");
        $t = Tenant::factory()->create($attrs);
        self::bind($t);
        return $t;
    }

    public static function user(Tenant $tenant, string $password = 'TestPassword!23', array $attrs = []): User
    {
        self::bind($tenant);
        return User::factory()->forTenant($tenant)->withPassword($password)->create($attrs);
    }

    public static function role(Tenant $tenant, string $name): Role
    {
        self::bind($tenant);
        return Role::firstOrCreate(
            ['tenant_id' => $tenant->id, 'name' => $name],
            ['id' => (string) Str::uuid(), 'field_view_allowlist' => []],
        );
    }

    public static function give(User $user, string $roleName): void
    {
        self::bind($user->tenant);
        $role = self::role($user->tenant, $roleName);
        if (! $user->roles()->where('roles.id', $role->id)->exists()) {
            $user->roles()->attach($role->id);
        }
    }

    public static function permission(string $resource, string $action): Permission
    {
        // Permissions are global (not tenant-scoped).
        return Permission::firstOrCreate(
            ['resource' => $resource, 'action' => $action],
            ['id' => (string) Str::uuid()],
        );
    }

    public static function grantCapability(User $user, string $roleName, string $resource, string $action): void
    {
        self::bind($user->tenant);
        self::give($user, $roleName);
        $role = self::role($user->tenant, $roleName);
        $perm = self::permission($resource, $action);
        if (! $role->permissions()->where('permissions.id', $perm->id)->exists()) {
            $role->permissions()->attach($perm->id);
        }
    }

    public static function location(Tenant $tenant, array $attrs = []): Location
    {
        self::bind($tenant);
        return Location::create(array_merge([
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenant->id,
            'label' => 'L',
            'address_masked' => '100 Block, Any St',
            'address_full_encrypted' => 'x',
            'lat_reduced' => 1, 'lng_reduced' => 1,
            'lat_full_encrypted' => 'x', 'lng_full_encrypted' => 'x',
        ], $attrs));
    }

    public static function serviceTier(Tenant $tenant, string $code = 'STANDARD', int $sla = 240): ServiceTier
    {
        self::bind($tenant);
        return ServiceTier::firstOrCreate(
            ['tenant_id' => $tenant->id, 'code' => $code],
            ['id' => (string) Str::uuid(), 'sla_minutes' => $sla, 'is_active' => true],
        );
    }

    public static function deliveryRequest(Tenant $tenant, User $attorney, User $courier, string $state = DeliveryRequest::ASSIGNED): DeliveryRequest
    {
        self::bind($tenant);
        $p = self::location($tenant, ['label' => 'P']);
        $d = self::location($tenant, ['label' => 'D']);
        self::bind($tenant);
        $r = DeliveryRequest::create([
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenant->id,
            'attorney_user_id' => $attorney->id,
            'service_tier' => 'STANDARD',
            'pickup_location_id' => $p->id,
            'dropoff_location_id' => $d->id,
            'assigned_courier_id' => $courier->id,
            'state' => $state,
            'sla_due_at' => now()->addHours(4),
        ]);
        RouteStop::create([
            'id' => (string) Str::uuid(), 'tenant_id' => $tenant->id,
            'delivery_request_id' => $r->id,
            'sequence' => 1, 'location_id' => $p->id, 'stop_type' => RouteStop::PICKUP,
        ]);
        RouteStop::create([
            'id' => (string) Str::uuid(), 'tenant_id' => $tenant->id,
            'delivery_request_id' => $r->id,
            'sequence' => 2, 'location_id' => $d->id, 'stop_type' => RouteStop::DROP,
        ]);
        return $r->fresh('stops');
    }

    public static function sensitiveGrant(User $user, Location $loc): PermissionGrant
    {
        self::bind($user->tenant);
        return PermissionGrant::create([
            'id' => (string) Str::uuid(),
            'tenant_id' => $user->tenant_id,
            'user_id' => $user->id,
            'resource_type' => 'sensitive_location',
            'resource_id' => $loc->id,
            'reason' => 'test',
            'granted_by' => $user->id,
        ]);
    }

    public static function block(Tenant $tenant, string $type, string $targetId, User $creator): AllowBlockListEntry
    {
        self::bind($tenant);
        return AllowBlockListEntry::create([
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenant->id,
            'target_type' => $type,
            'target_id' => $targetId,
            'mode' => 'BLOCK',
            'reason' => 'test',
            'created_by' => $creator->id,
        ]);
    }
}
