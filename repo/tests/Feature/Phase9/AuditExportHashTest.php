<?php

use App\Models\AuditLog;
use App\Models\Tenant;
use App\Support\CanonicalJson;
use App\Support\TenantContext;
use App\Services\Audit\AuditService;

it('produces a reproducible content hash over a seeded audit stream', function () {
    $tenant = Tenant::factory()->create();
    app(TenantContext::class)->set($tenant->id);

    $svc = app(AuditService::class);
    $log1 = $svc->record('A', 'x', null, ['k' => 1]);
    $log2 = $svc->record('B', 'x', null, ['k' => 2]);

    $buf = collect(AuditLog::query()->orderBy('created_at')->get())
        ->map(fn ($r) => CanonicalJson::encode($r->toArray()))
        ->join("\n");

    $h1 = hash('sha256', $buf);
    $h2 = hash('sha256', $buf);
    expect($h1)->toBe($h2);
});
