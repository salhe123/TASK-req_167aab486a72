<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Support\CanonicalJson;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Append-only event sink. Every security-relevant state change writes through
 * here (plan §0 invariant 3). Cross-tenant reads or failed auth attempts land
 * here, not just successful mutations.
 */
class AuditService
{
    public function __construct(private readonly TenantContext $tenants) {}

    public function record(
        string $action,
        ?string $resourceType = null,
        ?string $resourceId = null,
        array $payload = [],
        ?string $actorUserId = null,
        ?string $tenantIdOverride = null,
    ): AuditLog {
        $tenantId = $tenantIdOverride ?? $this->tenants->id();

        if (! $tenantId) {
            // No tenant in scope means the caller must pass one explicitly.
            // We refuse to write a tenant-less audit row because every subsequent
            // export/filter would drop it on the floor.
            throw new \LogicException("AuditService::record requires a tenant_id; pass it explicitly when called outside a request.");
        }

        $canonical = CanonicalJson::encode($payload);
        $hash = hash('sha256', $canonical);

        return DB::transaction(function () use ($tenantId, $actorUserId, $action, $resourceType, $resourceId, $payload, $hash) {
            return AuditLog::query()->create([
                'id'            => (string) Str::uuid(),
                'tenant_id'     => $tenantId,
                'actor_user_id' => $actorUserId,
                'action'        => $action,
                'resource_type' => $resourceType,
                'resource_id'   => $resourceId,
                'content_hash'  => $hash,
                'payload'       => $payload,
                'created_at'    => now(),
            ]);
        });
    }
}
