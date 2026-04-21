<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Audit\AuditService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminAuditController extends Controller
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly TenantContext $tenants,
    ) {}

    public function index(Request $request)
    {
        $this->requireAdmin($request->user());
        $q = AuditLog::query()->orderByDesc('created_at');
        foreach (['action', 'resource_type', 'actor_user_id'] as $f) {
            if ($v = $request->query($f)) $q->where($f, $v);
        }
        if ($from = $request->query('from')) $q->where('created_at', '>=', $from);
        if ($to   = $request->query('to'))   $q->where('created_at', '<=', $to);
        return response()->json(['data' => $q->limit(500)->get()]);
    }

    public function export(Request $request)
    {
        $this->requireAdmin($request->user());
        $filters = $request->validate([
            'action' => ['nullable', 'string'],
            'resource_type' => ['nullable', 'string'],
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date'],
        ]);

        $hashCtx = hash_init('sha256');
        $rowCount = 0;

        return new StreamedResponse(function () use ($filters, $hashCtx, &$rowCount, $request) {
            $q = AuditLog::query()->orderBy('created_at');
            foreach (['action', 'resource_type'] as $f) {
                if (! empty($filters[$f])) $q->where($f, $filters[$f]);
            }
            if (! empty($filters['from'])) $q->where('created_at', '>=', $filters['from']);
            if (! empty($filters['to']))   $q->where('created_at', '<=', $filters['to']);

            $q->chunk(500, function ($rows) use ($hashCtx, &$rowCount) {
                foreach ($rows as $r) {
                    $line = json_encode($r->toArray(), JSON_UNESCAPED_SLASHES);
                    hash_update($hashCtx, $line . "\n");
                    echo $line . "\n";
                    $rowCount++;
                }
            });

            $hash = hash_final($hashCtx);
            // The export runs inside a streamed response — TenancyMiddleware::terminate()
            // may have cleared the tenant context by the time this closure executes,
            // so pass tenantIdOverride explicitly from the actor's user record.
            $this->audit->record('AUDIT_EXPORT', 'audit_log', null, [
                'filters' => $filters, 'rows' => $rowCount, 'content_hash' => $hash,
            ], actorUserId: $request->user()->id, tenantIdOverride: $request->user()->tenant_id);
        }, 200, ['Content-Type' => 'application/x-ndjson']);
    }

    private function requireAdmin($user): void
    {
        $this->requireAnyRole($user, ['Administrator']);
    }
}
