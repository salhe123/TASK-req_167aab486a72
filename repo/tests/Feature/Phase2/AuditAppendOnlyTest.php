<?php

use App\Models\Tenant;
use App\Services\Audit\AuditService;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;

it('writes an audit row with a content hash', function () {
    $tenant = Tenant::factory()->create();
    app(TenantContext::class)->set($tenant->id);

    $log = app(AuditService::class)->record('LOGIN', 'user', null, ['foo' => 'bar']);
    expect($log->content_hash)->toHaveLength(64);
});

it('rejects UPDATE and DELETE on audit_logs at the DB trigger', function () {
    $tenant = Tenant::factory()->create();
    app(TenantContext::class)->set($tenant->id);

    $log = app(AuditService::class)->record('LOGIN', 'user', null, ['x' => 1]);

    $updateFailed = false;
    try {
        DB::statement("UPDATE audit_logs SET action = 'TAMPERED' WHERE id = ?", [$log->id]);
    } catch (\Throwable) {
        $updateFailed = true;
    }
    expect($updateFailed)->toBeTrue();

    $deleteFailed = false;
    try {
        DB::statement("DELETE FROM audit_logs WHERE id = ?", [$log->id]);
    } catch (\Throwable) {
        $deleteFailed = true;
    }
    expect($deleteFailed)->toBeTrue();
});
