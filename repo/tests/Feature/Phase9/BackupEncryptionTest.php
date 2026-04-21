<?php

use App\Models\BackupArchive;
use App\Services\Backup\BackupService;
use Illuminate\Support\Str;
use Tests\Support\LexSeed;

/**
 * We don't invoke pg_dump in tests — that requires the binary on PATH and a
 * live cluster. Instead, we reach directly into the service's encrypt/decrypt
 * helpers via a reflection shim to prove round-trip integrity, and test the
 * stage/commit bookkeeping against a synthetic archive.
 */
function encryptReflect(string $plain, string $dst): void
{
    $svc = app(BackupService::class);
    $ref = new \ReflectionMethod($svc, 'encrypt');
    $ref->setAccessible(true);

    $tmp = tempnam(sys_get_temp_dir(), 'plain');
    file_put_contents($tmp, $plain);
    $ref->invoke($svc, $tmp, $dst);
    @unlink($tmp);
}

function decryptReflect(string $src, string $dst): void
{
    $svc = app(BackupService::class);
    $ref = new \ReflectionMethod($svc, 'decrypt');
    $ref->setAccessible(true);
    $ref->invoke($svc, $src, $dst);
}

it('encrypts then decrypts a blob round-trip', function () {
    LexSeed::tenant(); // KEK path is constant but we still set up context

    $plain = "the-quick-brown-fox";
    $enc = tempnam(sys_get_temp_dir(), 'enc');
    encryptReflect($plain, $enc);
    $raw = file_get_contents($enc);
    expect(substr($raw, 0, 5))->toBe('LEXR1');
    expect($raw)->not->toContain($plain);

    $dec = tempnam(sys_get_temp_dir(), 'dec');
    decryptReflect($enc, $dec);
    expect(file_get_contents($dec))->toBe($plain);

    @unlink($enc); @unlink($dec);
});

it('stage() produces a staged file that commit() accepts', function () {
    LexSeed::tenant();

    // Seed a real archive file encrypted with the service's own helper.
    $enc = tempnam(sys_get_temp_dir(), 'arch') . '.enc';
    encryptReflect('fake-dump', $enc);

    $archive = BackupArchive::create([
        'id' => (string) Str::uuid(),
        'path' => $enc,
        'manifest_hash' => hash_file('sha256', $enc),
        'bytes' => filesize($enc),
        'created_at' => now(),
    ]);

    $svc = app(BackupService::class);
    $staged = $svc->stage($archive);
    expect(is_file($staged))->toBeTrue();

    $svc->commit($archive, $staged);
    expect(\App\Models\AuditLog::where('action', 'BACKUP_RESTORE')->exists())->toBeTrue();

    @unlink($enc); @unlink($staged);
});

it('commit() throws when the staged file is missing', function () {
    LexSeed::tenant();
    $archive = BackupArchive::create([
        'id' => (string) Str::uuid(),
        'path' => '/nope',
        'manifest_hash' => str_repeat('0', 64),
        'bytes' => 0,
        'created_at' => now(),
    ]);
    expect(fn () => app(BackupService::class)->commit($archive, '/nonexistent/staged'))
        ->toThrow(\RuntimeException::class);
});
