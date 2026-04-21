<?php

use App\Models\AuditLog;
use App\Models\BackupArchive;
use App\Services\Backup\BackupService;
use Illuminate\Support\Str;
use Tests\Support\LexSeed;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Real admin HTTP flow through BackupService: list → stage → commit.
 * The archive is seeded via the service's own encrypt helper so the LEXR1
 * header and KEK match, and the stage endpoint writes a real staged file.
 */
it('admin lists backups, stages one, and commits it — writes BACKUP_RESTORE audit row', function () {
    $tenant = LexSeed::tenant();
    $admin  = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($admin, 'Administrator');

    $enc = sys_get_temp_dir() . '/lex_bk_' . bin2hex(random_bytes(4)) . '.enc';
    $svc = app(BackupService::class);

    // Use the service's own encrypt helper via reflection so header + KEK match.
    $ref = new \ReflectionMethod($svc, 'encrypt');
    $ref->setAccessible(true);
    $plain = tempnam(sys_get_temp_dir(), 'p');
    file_put_contents($plain, "synthetic-pg-dump-payload");
    $ref->invoke($svc, $plain, $enc);
    @unlink($plain);

    $archive = BackupArchive::create([
        'id' => (string) Str::uuid(),
        'tenant_id' => $tenant->id,
        'path' => $enc,
        'manifest_hash' => hash_file('sha256', $enc),
        'bytes' => filesize($enc),
        'created_at' => now(),
    ]);

    \Laravel\Sanctum\Sanctum::actingAs($admin);

    $list = $this->getJson('/api/admin/backups')->assertOk()->json();
    $ids = collect($list['data'])->pluck('id')->all();
    expect($ids)->toContain($archive->id);

    $staged = $this->postJson("/api/admin/backups/{$archive->id}/restore:stage")
        ->assertOk()->json('staged_path');
    expect(is_file($staged))->toBeTrue();

    $commit = $this->postJson("/api/admin/backups/{$archive->id}/restore:commit", [
        'staged_path' => $staged,
    ])->assertOk()->json();
    expect($commit['ok'])->toBeTrue();

    expect(AuditLog::where('action', 'BACKUP_RESTORE')->where('resource_id', $archive->id)->exists())->toBeTrue();
    expect(AuditLog::where('action', 'BACKUP_STAGED')->where('resource_id', $archive->id)->exists())->toBeTrue();

    @unlink($enc);
    @unlink($staged);
});

it('admin commit rejects when the staged file is missing', function () {
    $tenant = LexSeed::tenant();
    $admin  = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($admin, 'Administrator');

    $archive = BackupArchive::create([
        'id' => (string) Str::uuid(),
        'tenant_id' => $tenant->id,
        'path' => '/nope',
        'manifest_hash' => str_repeat('0', 64),
        'bytes' => 0,
        'created_at' => now(),
    ]);

    \Laravel\Sanctum\Sanctum::actingAs($admin);

    $res = $this->postJson("/api/admin/backups/{$archive->id}/restore:commit", [
        'staged_path' => '/totally/nonexistent/staged.dump',
    ]);
    // The controller lets the RuntimeException bubble to the envelope (500 server_error).
    $res->assertStatus(500)->assertJsonPath('error', 'server_error');
});
