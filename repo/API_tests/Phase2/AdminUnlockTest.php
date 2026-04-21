<?php

use App\Models\AuditLog;
use Tests\Support\LexSeed;
use Laravel\Sanctum\Sanctum;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

it('admin can unlock a locked-out user', function () {
    $tenant = LexSeed::tenant();
    $admin  = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($admin, 'Administrator');
    $target = LexSeed::user($tenant, 'Password!2345');

    // Simulate lockout state.
    $target->failed_attempts = 5;
    $target->locked_until    = now()->addHour();
    $target->save();

    Sanctum::actingAs($admin);
    $this->postJson("/api/auth/admin-unlock/{$target->id}")
        ->assertOk()
        ->assertJsonPath('ok', true);

    $target->refresh();
    expect($target->failed_attempts)->toBe(0)
        ->and($target->locked_until)->toBeNull();

    expect(AuditLog::where('action', 'ADMIN_UNLOCK')->where('resource_id', $target->id)->exists())->toBeTrue();
});

it('non-admin cannot unlock (403)', function () {
    $tenant   = LexSeed::tenant();
    $attorney = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorney, 'Attorney');
    $target = LexSeed::user($tenant, 'Password!2345');

    Sanctum::actingAs($attorney);
    $this->postJson("/api/auth/admin-unlock/{$target->id}")->assertStatus(403);
});

it('admin cannot unlock a user in another tenant (404)', function () {
    $tA    = LexSeed::tenant();
    $admin = LexSeed::user($tA, 'Password!2345');
    LexSeed::give($admin, 'Administrator');

    $tB     = LexSeed::tenant();
    $foreign = LexSeed::user($tB, 'Password!2345');

    Sanctum::actingAs($admin);
    $this->postJson("/api/auth/admin-unlock/{$foreign->id}")->assertStatus(404);
});
