<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\BackupArchive;
use App\Services\Backup\BackupService;
use App\Support\TenantContext;
use Illuminate\Http\Request;

class AdminBackupController extends Controller
{
    public function __construct(
        private readonly BackupService $service,
        private readonly TenantContext $tenants,
    ) {}

    public function index(Request $request)
    {
        $this->requireAdmin($request->user());
        $tenantId = $this->tenants->require();
        $data = BackupArchive::query()
            ->where('tenant_id', $tenantId)
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();
        return response()->json(['data' => $data]);
    }

    public function dump(Request $request)
    {
        $this->requireAdmin($request->user());
        $tenantId = $this->tenants->require();
        $archive  = $this->service->dump($tenantId);
        return response()->json(['id' => $archive->id, 'bytes' => $archive->bytes], 201);
    }

    public function stage(Request $request, string $id)
    {
        $this->requireAdmin($request->user());
        $archive = $this->findArchive($id);
        $path = $this->service->stage($archive);
        return response()->json(['staged_path' => $path]);
    }

    public function commit(Request $request, string $id)
    {
        $this->requireAdmin($request->user());
        $archive = $this->findArchive($id);

        $staged = $request->input('staged_path') ?: $archive->path . '.staging';
        $meta   = $this->service->commit($archive, $staged);
        return response()->json(array_merge(['ok' => true], $meta));
    }

    private function findArchive(string $id): BackupArchive
    {
        $tenantId = $this->tenants->require();
        $archive  = BackupArchive::query()
            ->where('id', $id)
            ->where('tenant_id', $tenantId)
            ->first();
        if (! $archive) {
            throw DomainException::of('not_found', 'Archive not found.', 404);
        }
        return $archive;
    }

    private function requireAdmin($user): void
    {
        $this->requireAnyRole($user, ['Administrator']);
    }
}
