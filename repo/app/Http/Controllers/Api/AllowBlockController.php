<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\AllowBlockListEntry;
use App\Services\Audit\AuditService;
use App\Support\TenantContext;
use Illuminate\Http\Request;

class AllowBlockController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenants,
        private readonly AuditService $audit,
    ) {}

    public function index(Request $request)
    {
        $this->requireOpsOrAdmin($request->user());
        $q = AllowBlockListEntry::query();
        if ($request->query('target_type')) {
            $q->where('target_type', $request->query('target_type'));
        }
        if ($request->query('mode')) {
            $q->where('mode', $request->query('mode'));
        }
        return response()->json(['data' => $q->orderByDesc('created_at')->limit(200)->get()]);
    }

    public function store(Request $request)
    {
        $this->requireOpsOrAdmin($request->user());
        $data = $request->validate([
            'target_type' => 'required|in:COURIER,LOCATION',
            'target_id'   => 'required|uuid',
            'mode'        => 'required|in:ALLOW,BLOCK',
            'reason'      => 'nullable|string|max:500',
        ]);

        $tenantId = $this->tenants->require();
        $entry = AllowBlockListEntry::query()->create([
            'tenant_id'   => $tenantId,
            'target_type' => $data['target_type'],
            'target_id'   => $data['target_id'],
            'mode'        => $data['mode'],
            'reason'      => $data['reason'] ?? null,
            'created_by'  => $request->user()->id,
        ]);

        $this->audit->record('ALLOW_BLOCK_ENTRY_CREATED', 'allow_block_list_entry', $entry->id, [
            'target_type' => $entry->target_type,
            'target_id'   => $entry->target_id,
            'mode'        => $entry->mode,
        ], actorUserId: $request->user()->id);

        return response()->json($entry, 201);
    }

    public function destroy(Request $request, string $id)
    {
        $this->requireOpsOrAdmin($request->user());
        $entry = AllowBlockListEntry::query()->findOrFail($id);
        $entry->delete();

        $this->audit->record('ALLOW_BLOCK_ENTRY_REMOVED', 'allow_block_list_entry', $id, [
            'target_type' => $entry->target_type,
            'target_id'   => $entry->target_id,
            'mode'        => $entry->mode,
        ], actorUserId: $request->user()->id);

        return response()->json(['ok' => true]);
    }

    private function requireOpsOrAdmin($user): void
    {
        $this->requireAnyRole($user, ['Operations', 'Administrator']);
    }
}
