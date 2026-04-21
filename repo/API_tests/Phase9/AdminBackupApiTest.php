<?php

use App\Models\BackupArchive;
use Illuminate\Support\Str;
use Tests\Support\LexSeed;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * We don't exercise pg_dump here — that requires an external binary. We
 * build a synthetic archive and test the admin HTTP surface end-to-end,
 * including the Admin-only gate and the stage/commit endpoints.
 */
function seedFakeArchive(string $path, ?string $tenantId = null): BackupArchive {
    @mkdir(dirname($path), 0755, true);
    file_put_contents($path, 'LEXR1' . str_repeat("\x00", 16) . 'not-a-real-dump');
    return BackupArchive::create([
        'id' => (string) Str::uuid(),
        'tenant_id' => $tenantId,
        'path' => $path,
        'manifest_hash' => hash_file('sha256', $path),
        'bytes' => filesize($path),
        'created_at' => now(),
    ]);
}

it('non-admin cannot hit the backup endpoints', function () {
    $tenant = LexSeed::tenant();
    $u = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($u, 'Attorney');
    \Laravel\Sanctum\Sanctum::actingAs($u);
    $this->getJson('/api/admin/backups')->assertStatus(403);
});

it('lists archives for an admin scoped to their tenant', function () {
    $tenant = LexSeed::tenant();
    $admin = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($admin, 'Administrator');

    $path = sys_get_temp_dir() . '/lexroute_fake_archive_' . bin2hex(random_bytes(4)) . '.enc';
    $archive = seedFakeArchive($path, $tenant->id);

    \Laravel\Sanctum\Sanctum::actingAs($admin);
    $res = $this->getJson('/api/admin/backups')->assertOk()->json();
    expect($res['data'])->not->toBeEmpty();
    expect(collect($res['data'])->pluck('id')->all())->toContain($archive->id);

    @unlink($path);
});

it('admin from tenantA cannot see tenantB backups', function () {
    $tenantA = LexSeed::tenant();
    $tenantB = LexSeed::tenant();

    $adminA = LexSeed::user($tenantA, 'Password!2345678');
    LexSeed::give($adminA, 'Administrator');

    $pathB = sys_get_temp_dir() . '/lexroute_fake_archive_B_' . bin2hex(random_bytes(4)) . '.enc';
    $archiveB = seedFakeArchive($pathB, $tenantB->id);

    \Laravel\Sanctum\Sanctum::actingAs($adminA);
    $res = $this->getJson('/api/admin/backups')->assertOk()->json();
    expect(collect($res['data'])->pluck('id')->all())->not->toContain($archiveB->id);

    // Cross-tenant access to stage/commit is also blocked (404).
    $this->postJson("/api/admin/backups/{$archiveB->id}/restore:stage")->assertStatus(404);

    @unlink($pathB);
});

it('returns 404 on stage/commit for an unknown archive', function () {
    $tenant = LexSeed::tenant();
    $admin = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($admin, 'Administrator');
    \Laravel\Sanctum\Sanctum::actingAs($admin);
    $bogus = '00000000-0000-0000-0000-000000000099';
    $this->postJson("/api/admin/backups/{$bogus}/restore:stage")->assertStatus(404);
    $this->postJson("/api/admin/backups/{$bogus}/restore:commit")->assertStatus(404);
});
