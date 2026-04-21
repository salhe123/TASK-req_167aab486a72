<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\ServiceTier;
use App\Services\Audit\AuditService;
use App\Support\TenantContext;
use Illuminate\Http\Request;

class ServiceTierController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenants,
        private readonly AuditService $audit,
    ) {}

    public function index(Request $request)
    {
        $this->requireOpsOrAdmin($request->user());
        $tiers = ServiceTier::query()->orderBy('code')->get();
        return response()->json(['data' => $tiers]);
    }

    public function store(Request $request)
    {
        $this->requireOpsOrAdmin($request->user());
        $data = $request->validate([
            'code'        => 'required|string|max:50',
            'sla_minutes' => 'required|integer|min:1',
            'is_active'   => 'boolean',
        ]);

        $tenantId = $this->tenants->require();
        // Normalize first so the duplicate check matches the value we store
        // (case-insensitive semantics — "standard" and "STANDARD" are the same tier).
        $normalizedCode = strtoupper($data['code']);
        if (ServiceTier::query()->where('code', $normalizedCode)->exists()) {
            throw DomainException::of('duplicate_code', 'A tier with this code already exists.', 409);
        }

        $tier = ServiceTier::query()->create([
            'tenant_id'   => $tenantId,
            'code'        => $normalizedCode,
            'sla_minutes' => $data['sla_minutes'],
            'is_active'   => $data['is_active'] ?? true,
        ]);

        $this->audit->record('SERVICE_TIER_CREATED', 'service_tier', $tier->id, [
            'code' => $tier->code,
        ], actorUserId: $request->user()->id);

        return response()->json($tier, 201);
    }

    public function update(Request $request, string $id)
    {
        $this->requireOpsOrAdmin($request->user());
        $tier = ServiceTier::query()->findOrFail($id);
        $data = $request->validate([
            'sla_minutes' => 'sometimes|integer|min:1',
            'is_active'   => 'sometimes|boolean',
        ]);

        $tier->fill($data)->save();
        $this->audit->record('SERVICE_TIER_UPDATED', 'service_tier', $tier->id, $data, actorUserId: $request->user()->id);

        return response()->json($tier);
    }

    private function requireOpsOrAdmin($user): void
    {
        $this->requireAnyRole($user, ['Operations', 'Administrator']);
    }
}
