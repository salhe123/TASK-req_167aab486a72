<?php

use App\Models\BackupArchive;
use App\Models\Tenant;
use App\Services\Backup\BackupService;
use App\Services\Crypto\PgcryptoCipher;
use Tests\Support\LexSeed;

/**
 * Full pg_dump path — `postgresql-client` is installed in the app image
 * (docker/app.Dockerfile) so the binary is guaranteed on PATH in CI. This
 * test is NOT skip-guarded: if pg_dump is missing, the suite fails with a
 * clear RuntimeException rather than silently declaring success.
 *
 * We create a real backup_archives row, verify the archive file is on disk
 * and encrypted (no plaintext tenant name leaks), then run stage() + commit()
 * to make sure the BACKUP_RESTORE audit row lands.
 */
it('dump() runs pg_dump, encrypts the output, and registers a backup_archives row', function () {
    $tenant = LexSeed::tenant(['name' => 'BackupDumpMarker']);

    $svc = app(BackupService::class);
    $archive = $svc->dump();

    expect($archive)->toBeInstanceOf(BackupArchive::class)
        ->and(is_file($archive->path))->toBeTrue()
        ->and($archive->bytes)->toBeGreaterThan(0)
        ->and(strlen($archive->manifest_hash))->toBe(64);

    $raw = file_get_contents($archive->path);
    expect(substr($raw, 0, 5))->toBe('LEXR1')
        ->and(strpos($raw, 'BackupDumpMarker'))->toBeFalse();

    $staged = $svc->stage($archive);
    expect(is_file($staged))->toBeTrue();

    $svc->commit($archive, $staged);
    expect(\App\Models\AuditLog::where('action', 'BACKUP_RESTORE')->exists())->toBeTrue();

    @unlink($archive->path);
    @unlink($staged);
});

it('prunes archives older than 30 days', function () {
    LexSeed::tenant();

    $oldPath = sys_get_temp_dir() . '/lex_old_' . bin2hex(random_bytes(4)) . '.enc';
    file_put_contents($oldPath, 'LEXR1' . str_repeat("\0", 16) . 'stale');
    $old = BackupArchive::create([
        'id' => (string) \Illuminate\Support\Str::uuid(),
        'path' => $oldPath,
        'manifest_hash' => hash_file('sha256', $oldPath),
        'bytes' => filesize($oldPath),
        'created_at' => now()->subDays(45),
    ]);

    $svc = app(BackupService::class);
    $ref = new \ReflectionMethod($svc, 'pruneOlderThan');
    $ref->setAccessible(true);
    $ref->invoke($svc, 30);

    expect(BackupArchive::find($old->id))->toBeNull()
        ->and(is_file($oldPath))->toBeFalse();
});
