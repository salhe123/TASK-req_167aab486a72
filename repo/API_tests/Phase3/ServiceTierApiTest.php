<?php

use Tests\Support\LexSeed;

uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);

it('ops can list service tiers', function () {
    $tenant = LexSeed::tenant();
    $ops    = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($ops, 'Operations');
    LexSeed::serviceTier($tenant, 'STANDARD', 240);
    LexSeed::serviceTier($tenant, 'RUSH_2H', 120);
    \Laravel\Sanctum\Sanctum::actingAs($ops);

    $list = $this->getJson('/api/service-tiers')->assertOk()->json('data');
    $codes = collect($list)->pluck('code')->all();
    expect($codes)->toContain('STANDARD')->toContain('RUSH_2H');
});

it('ops can create a new service tier', function () {
    $tenant = LexSeed::tenant();
    $ops    = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($ops, 'Operations');
    \Laravel\Sanctum\Sanctum::actingAs($ops);

    $res = $this->postJson('/api/service-tiers', [
        'code'        => 'AFTER_HOURS',
        'sla_minutes' => 480,
    ])->assertStatus(201)->json();

    expect($res['code'])->toBe('AFTER_HOURS')
        ->and($res['sla_minutes'])->toBe(480)
        ->and($res['is_active'])->toBeTrue();
});

it('ops can deactivate a tier via update', function () {
    $tenant = LexSeed::tenant();
    $ops    = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($ops, 'Operations');
    LexSeed::serviceTier($tenant, 'STANDARD', 240);
    \Laravel\Sanctum\Sanctum::actingAs($ops);

    $tier = $this->getJson('/api/service-tiers')->json('data.0');
    $this->putJson("/api/service-tiers/{$tier['id']}", ['is_active' => false])
        ->assertOk()->assertJsonPath('is_active', false);
});

it('attorney cannot manage service tiers (403)', function () {
    $tenant   = LexSeed::tenant();
    $attorney = LexSeed::user($tenant, 'Password!2345678');
    LexSeed::give($attorney, 'Attorney');
    \Laravel\Sanctum\Sanctum::actingAs($attorney);

    $this->getJson('/api/service-tiers')->assertStatus(403);
});
