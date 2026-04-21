<?php

use Tests\Support\LexSeed;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

it('ops can create and delete an allow/block entry', function () {
    $tenant = LexSeed::tenant();
    $ops    = LexSeed::user($tenant, 'Password!2345678');
    $target = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($ops, 'Operations');
    \Laravel\Sanctum\Sanctum::actingAs($ops);

    $entry = $this->postJson('/api/allow-block', [
        'target_type' => 'COURIER',
        'target_id'   => $target->id,
        'mode'        => 'BLOCK',
        'reason'      => 'unsafe',
    ])->assertStatus(201)->json();

    expect($entry['mode'])->toBe('BLOCK')
        ->and($entry['target_id'])->toBe($target->id);

    $this->deleteJson("/api/allow-block/{$entry['id']}")->assertOk();
});

it('ops can list allow/block entries filtered by mode', function () {
    $tenant = LexSeed::tenant();
    $ops    = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($ops, 'Operations');
    $target = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::block($tenant, 'COURIER', $target->id, $ops);
    \Laravel\Sanctum\Sanctum::actingAs($ops);

    $list = $this->getJson('/api/allow-block?mode=BLOCK')->assertOk()->json('data');
    expect(collect($list)->pluck('mode')->unique()->values()->all())->toBe(['BLOCK']);
});

it('attorney cannot create allow/block entries (403)', function () {
    $tenant   = LexSeed::tenant();
    $attorney = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($attorney, 'Attorney');
    \Laravel\Sanctum\Sanctum::actingAs($attorney);

    $this->postJson('/api/allow-block', [
        'target_type' => 'COURIER',
        'target_id'   => $attorney->id,
        'mode'        => 'BLOCK',
    ])->assertStatus(403);
});
