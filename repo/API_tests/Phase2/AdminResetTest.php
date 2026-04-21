<?php

use App\Models\ActiveSession;
use App\Models\AuditLog;
use Tests\Support\LexSeed;
use Laravel\Sanctum\Sanctum;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

it('admin can reset another user password — returns temporary password and forces change', function () {
    $tenant = LexSeed::tenant();
    $admin  = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($admin, 'Administrator');

    $target = LexSeed::user($tenant, 'OldPassword!123');
    LexSeed::give($target, 'Attorney');

    Sanctum::actingAs($admin);
    $res = $this->postJson("/api/auth/admin-reset/{$target->id}")
        ->assertOk()
        ->assertJsonStructure(['temporary_password', 'must_change_password']);

    expect($res['must_change_password'])->toBeTrue();
    expect(strlen($res['temporary_password']))->toBeGreaterThanOrEqual(12);

    $target->refresh();
    expect((bool) $target->must_change_password)->toBeTrue();

    // An ADMIN_RESET audit row is written.
    expect(AuditLog::where('action', 'ADMIN_RESET')
        ->where('resource_id', $target->id)->exists())->toBeTrue();
});

it('admin reset revokes all active sessions of the target user', function () {
    $tenant = LexSeed::tenant();
    $admin  = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($admin, 'Administrator');
    $target = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($target, 'Attorney');

    // Pre-existing active session.
    ActiveSession::create([
        'id'                 => (string) \Illuminate\Support\Str::uuid(),
        'tenant_id'          => $tenant->id,
        'user_id'            => $target->id,
        'device_fingerprint' => str_repeat('a', 64),
        'issued_at'          => now(),
        'last_seen_at'       => now(),
    ]);

    Sanctum::actingAs($admin);
    $this->postJson("/api/auth/admin-reset/{$target->id}")->assertOk();

    expect(ActiveSession::where('user_id', $target->id)->whereNull('revoked_at')->count())->toBe(0);
});

it('non-admin cannot invoke admin reset (403)', function () {
    $tenant = LexSeed::tenant();
    $attorney = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorney, 'Attorney');
    $target = LexSeed::user($tenant, 'Password!2345');

    Sanctum::actingAs($attorney);
    $this->postJson("/api/auth/admin-reset/{$target->id}")->assertStatus(403);
});

it('admin from tenantA cannot reset a user in tenantB (404)', function () {
    $tenantA = LexSeed::tenant();
    $adminA  = LexSeed::user($tenantA, 'Password!2345');
    LexSeed::give($adminA, 'Administrator');

    $tenantB  = LexSeed::tenant();
    $targetB  = LexSeed::user($tenantB, 'Password!2345');

    Sanctum::actingAs($adminA);
    $this->postJson("/api/auth/admin-reset/{$targetB->id}")->assertStatus(404);
});
