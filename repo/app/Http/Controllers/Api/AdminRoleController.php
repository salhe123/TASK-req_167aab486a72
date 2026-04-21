<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Admin role management API. All endpoints require the Administrator role and
 * operate inside the current tenant. Role assignment writes are audit-logged.
 */
class AdminRoleController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenants,
        private readonly AuditService $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->requireAnyRole($request->user(), ['Administrator']);
        $roles = Role::query()
            ->where('tenant_id', $this->tenants->require())
            ->orderBy('name')
            ->get(['id', 'name', 'tenant_id']);
        return response()->json(['data' => $roles]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->requireAnyRole($request->user(), ['Administrator']);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z][A-Za-z0-9_-]*$/'],
        ]);

        $tenantId = $this->tenants->require();
        if (Role::query()->where('tenant_id', $tenantId)->where('name', $data['name'])->exists()) {
            throw DomainException::of('duplicate_role', 'A role with that name already exists.', 409);
        }

        $role = Role::query()->create([
            'id'                  => (string) Str::uuid(),
            'tenant_id'           => $tenantId,
            'name'                => $data['name'],
            'field_view_allowlist' => [],
        ]);

        $this->audit->record('ROLE_CREATED', 'role', $role->id, ['name' => $role->name],
            actorUserId: $request->user()->id);

        return response()->json(['id' => $role->id, 'name' => $role->name], 201);
    }

    public function assign(Request $request, string $userId): JsonResponse
    {
        $this->requireAnyRole($request->user(), ['Administrator']);
        $data = $request->validate([
            'role_id' => ['required', 'uuid'],
        ]);

        $tenantId = $this->tenants->require();
        $target   = User::query()->where('id', $userId)->where('tenant_id', $tenantId)->first();
        if (! $target) {
            throw DomainException::of('not_found', 'User not found in tenant.', 404);
        }
        $role = Role::query()->where('id', $data['role_id'])->where('tenant_id', $tenantId)->first();
        if (! $role) {
            throw DomainException::of('not_found', 'Role not found in tenant.', 404);
        }

        if (! $target->roles()->where('roles.id', $role->id)->exists()) {
            $target->roles()->attach($role->id);
        }

        $this->audit->record('ROLE_ASSIGNED', 'user', $target->id,
            ['role_id' => $role->id, 'role_name' => $role->name],
            actorUserId: $request->user()->id);

        return response()->json(['ok' => true]);
    }

    public function unassign(Request $request, string $userId, string $roleId): JsonResponse
    {
        $this->requireAnyRole($request->user(), ['Administrator']);

        $tenantId = $this->tenants->require();
        $target   = User::query()->where('id', $userId)->where('tenant_id', $tenantId)->first();
        if (! $target) {
            throw DomainException::of('not_found', 'User not found in tenant.', 404);
        }
        $target->roles()->detach($roleId);

        $this->audit->record('ROLE_UNASSIGNED', 'user', $target->id, ['role_id' => $roleId],
            actorUserId: $request->user()->id);

        return response()->json(['ok' => true]);
    }
}
