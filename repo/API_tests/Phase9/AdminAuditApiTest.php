<?php

use App\Models\AuditLog;
use App\Services\Audit\AuditService;
use Tests\Support\LexSeed;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

it('non-admin cannot list or export audit logs', function () {
    $tenant = LexSeed::tenant();
    $u = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($u, 'Attorney');
    \Laravel\Sanctum\Sanctum::actingAs($u);
    $this->getJson('/api/admin/audit/logs')->assertStatus(403);
    $this->postJson('/api/admin/audit/logs:export')->assertStatus(403);
});

it('admin lists audit logs and filters by action', function () {
    $tenant = LexSeed::tenant();
    $admin = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($admin, 'Administrator');
    \Laravel\Sanctum\Sanctum::actingAs($admin);

    app(AuditService::class)->record('FOO', 'user', null, ['k' => 1], actorUserId: $admin->id);
    app(AuditService::class)->record('BAR', 'user', null, ['k' => 2], actorUserId: $admin->id);

    $res = $this->getJson('/api/admin/audit/logs?action=FOO')->assertOk()->json();
    expect(collect($res['data'])->pluck('action')->all())->toContain('FOO')->not->toContain('BAR');
});

it('exports audit logs as NDJSON and writes an AUDIT_EXPORT record', function () {
    $tenant = LexSeed::tenant();
    $admin = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($admin, 'Administrator');
    \Laravel\Sanctum\Sanctum::actingAs($admin);

    app(AuditService::class)->record('X', 'user', null, ['k' => 1], actorUserId: $admin->id);
    $res = $this->postJson('/api/admin/audit/logs:export')->assertOk();
    $body = $res->streamedContent();
    $lines = array_values(array_filter(explode("\n", $body)));
    expect(count($lines))->toBeGreaterThan(0);

    expect(AuditLog::where('action', 'AUDIT_EXPORT')->exists())->toBeTrue();
});
