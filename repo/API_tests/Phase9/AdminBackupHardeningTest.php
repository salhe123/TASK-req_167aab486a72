<?php

use App\Models\BackupArchive;
use App\Services\Backup\BackupService;
use Illuminate\Support\Str;
use Tests\Support\LexSeed;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

it('rejects commit when staged_path is outside the archive directory', function () {
    $tenant = LexSeed::tenant();
    $admin  = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($admin, 'Administrator');

    $svc   = app(BackupService::class);
    $enc   = sys_get_temp_dir() . '/lex_bk_allow_' . bin2hex(random_bytes(4)) . '.enc';
    $plain = tempnam(sys_get_temp_dir(), 'p');
    file_put_contents($plain, 'fake-payload');
    $ref = new \ReflectionMethod($svc, 'encrypt');
    $ref->setAccessible(true);
    $ref->invoke($svc, $plain, $enc);
    @unlink($plain);

    $archive = BackupArchive::create([
        'id'            => (string) Str::uuid(),
        'tenant_id'     => $tenant->id,
        'path'          => $enc,
        'manifest_hash' => hash_file('sha256', $enc),
        'bytes'         => filesize($enc),
        'created_at'    => now(),
    ]);

    \Laravel\Sanctum\Sanctum::actingAs($admin);

    // Pass a staged_path in a completely different directory.
    $this->postJson("/api/admin/backups/{$archive->id}/restore:commit", [
        'staged_path' => '/var/tmp/evil/staged.dump',
    ])->assertStatus(500)
      ->assertJsonPath('error', 'server_error');

    @unlink($enc);
});

it('rejects commit when the archive ciphertext does not match manifest_hash', function () {
    $tenant = LexSeed::tenant();
    $admin  = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($admin, 'Administrator');

    $svc   = app(BackupService::class);
    $enc   = sys_get_temp_dir() . '/lex_bk_tamper_' . bin2hex(random_bytes(4)) . '.enc';
    $plain = tempnam(sys_get_temp_dir(), 'p');
    file_put_contents($plain, 'original-payload');
    $ref = new \ReflectionMethod($svc, 'encrypt');
    $ref->setAccessible(true);
    $ref->invoke($svc, $plain, $enc);
    @unlink($plain);

    // Capture the original (correct) hash, then tamper with the ciphertext.
    $originalHash = hash_file('sha256', $enc);
    file_put_contents($enc, file_get_contents($enc) . 'TAMPER');

    $archive = BackupArchive::create([
        'id'            => (string) Str::uuid(),
        'tenant_id'     => $tenant->id,
        'path'          => $enc,
        'manifest_hash' => $originalHash,
        'bytes'         => filesize($enc),
        'created_at'    => now(),
    ]);

    \Laravel\Sanctum\Sanctum::actingAs($admin);

    // Stage must refuse because the recomputed hash no longer matches.
    $this->postJson("/api/admin/backups/{$archive->id}/restore:stage")
        ->assertStatus(500)
        ->assertJsonPath('error', 'server_error');

    @unlink($enc);
});
