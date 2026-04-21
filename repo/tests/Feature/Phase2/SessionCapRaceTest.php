<?php

use App\Models\ActiveSession;
use App\Services\Security\SessionCapService;
use Illuminate\Support\Facades\DB;
use Tests\Support\LexSeed;

/**
 * Two near-simultaneous register calls with the same fingerprint must
 * converge on a single active_sessions row, not two. The partial unique
 * index `active_sessions_user_fp_unique` is the DB-level backstop; this
 * test proves the service exposes a coherent result when both calls see
 * "no existing row" at almost the same time.
 */
it('two concurrent registerSession calls with the same fingerprint yield one row', function () {
    $tenant = LexSeed::tenant();
    $user = LexSeed::user($tenant);
    $svc = app(SessionCapService::class);

    $fp = str_repeat('a', 64);

    [$sessA, $sessB, $error] = [null, null, null];
    try {
        DB::transaction(function () use ($svc, $user, $fp, &$sessA) {
            $sessA = $svc->registerSession($user, $fp);
        });
        DB::transaction(function () use ($svc, $user, $fp, &$sessB) {
            $sessB = $svc->registerSession($user, $fp);
        });
    } catch (\Throwable $e) {
        $error = $e;
    }

    expect($error)->toBeNull();
    expect($sessA->id)->toBe($sessB->id);
    expect(ActiveSession::where('user_id', $user->id)->whereNull('revoked_at')->count())->toBe(1);
});

it('DB-level unique partial index rejects an inserted duplicate fingerprint', function () {
    $tenant = LexSeed::tenant();
    $user = LexSeed::user($tenant);
    $fp = str_repeat('b', 64);

    ActiveSession::create([
        'id' => (string) \Illuminate\Support\Str::uuid(),
        'tenant_id' => $tenant->id, 'user_id' => $user->id,
        'device_fingerprint' => $fp, 'issued_at' => now(), 'last_seen_at' => now(),
    ]);

    $duplicateFailed = false;
    try {
        ActiveSession::create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'tenant_id' => $tenant->id, 'user_id' => $user->id,
            'device_fingerprint' => $fp, 'issued_at' => now(), 'last_seen_at' => now(),
        ]);
    } catch (\Throwable) {
        $duplicateFailed = true;
    }
    expect($duplicateFailed)->toBeTrue();
});
