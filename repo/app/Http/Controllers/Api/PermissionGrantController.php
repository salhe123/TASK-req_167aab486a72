<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\PermissionGrant;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PermissionGrantController extends Controller
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly TenantContext $tenants,
    ) {}

    public function store(Request $request)
    {
        // Administrator-only gate is RBAC-enforced elsewhere; Phase 6 will
        // formalize the RBAC service. For this phase we require the caller to
        // hold an 'admin_override:grant_permissions' grant or a role named
        // Administrator, whichever resolves first.
        $actor = $request->user();
        $this->requireAdmin($actor);

        $data = $request->validate([
            'user_id'       => ['required', 'uuid'],
            'resource_type' => ['required', 'string', 'max:190'],
            'resource_id'   => ['nullable', 'uuid'],
            'reason'        => ['required', 'string', 'max:2000'],
            'expires_at'    => ['nullable', 'date'],
        ]);

        // Ensure the target user belongs to the same tenant as the granting admin.
        $targetUser = User::query()
            ->where('id', $data['user_id'])
            ->where('tenant_id', $this->tenants->require())
            ->first();
        if (! $targetUser) {
            throw DomainException::of('invalid_user', 'Target user not found in this tenant.', 422);
        }

        $grant = PermissionGrant::create([
            'id'            => (string) Str::uuid(),
            'tenant_id'     => $this->tenants->require(),
            'user_id'       => $data['user_id'],
            'resource_type' => $data['resource_type'],
            'resource_id'   => $data['resource_id'] ?? null,
            'reason'        => $data['reason'],
            'granted_by'    => $actor->id,
            'expires_at'    => $data['expires_at'] ?? null,
        ]);

        $this->audit->record('PERMISSION_GRANTED', 'permission_grant', $grant->id, [
            'user_id' => $grant->user_id,
            'resource_type' => $grant->resource_type,
            'resource_id' => $grant->resource_id,
            'reason' => $grant->reason,
        ], actorUserId: $actor->id);

        return response()->json([
            'id' => $grant->id,
            'user_id' => $grant->user_id,
            'resource_type' => $grant->resource_type,
            'resource_id' => $grant->resource_id,
            'expires_at' => optional($grant->expires_at)->toIso8601String(),
        ], 201);
    }

    public function revoke(Request $request, string $id)
    {
        $actor = $request->user();
        $this->requireAdmin($actor);

        $grant = PermissionGrant::query()->find($id);
        if (! $grant) {
            throw DomainException::of('not_found', 'Grant not found.', 404);
        }
        if ($grant->revoked_at) {
            return response()->json(['ok' => true, 'already_revoked' => true]);
        }

        $grant->revoked_at = now();
        $grant->save();

        $this->audit->record('PERMISSION_REVOKED', 'permission_grant', $grant->id, [
            'user_id' => $grant->user_id,
            'resource_type' => $grant->resource_type,
        ], actorUserId: $actor->id);

        return response()->json(['ok' => true]);
    }

    private function requireAdmin($user): void
    {
        $this->requireAnyRole($user, ['Administrator']);
    }
}
