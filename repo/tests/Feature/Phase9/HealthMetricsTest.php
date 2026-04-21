<?php

use App\Services\Crypto\KekProvider;
use Tests\Support\LexSeed;

it('GET /metrics returns uptime and php_version in the response payload', function () {
    // /metrics is auth-gated to Administrators (a previous audit found it
    // exposed system information without a role check).
    $tenant = LexSeed::tenant();
    $admin  = LexSeed::user($tenant);
    LexSeed::give($admin, 'Administrator');
    $this->actingAs($admin);

    $res = $this->getJson('/metrics');
    $res->assertOk()
        ->assertJsonStructure(['uptime_seconds', 'php_version']);
    expect($res->json('php_version'))->toBe(PHP_VERSION);
    expect($res->json('uptime_seconds'))->toBeGreaterThanOrEqual(0);
});

it('GET /health/ready returns 503 kek_missing when the KEK provider is unavailable', function () {
    // Swap the KEK provider for one that deliberately fails.
    $this->app->singleton(KekProvider::class, function () {
        return new class extends KekProvider {
            public function available(): bool { return false; }
            public function get(): string { throw new \RuntimeException('KEK missing'); }
        };
    });

    $res = $this->getJson('/health/ready');
    $res->assertStatus(503)
        ->assertJsonPath('ok', false)
        ->assertJsonPath('reasons.0', 'kek_missing');
});
