<?php

use App\Models\DeliveryRequest;
use App\Services\Delivery\CheckinService;
use Illuminate\Support\Str;
use Tests\Support\LexSeed;

it('rejects a check-in on stop 2 before stop 1 has been completed', function () {
    $tenant   = LexSeed::tenant();
    $attorney = LexSeed::user($tenant, 'Password!2345');
    $courier  = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorney, 'Attorney');
    LexSeed::give($courier, 'Courier');
    $req = LexSeed::deliveryRequest($tenant, $attorney, $courier, DeliveryRequest::IN_PROGRESS);

    $stops = $req->stops->sortBy('sequence')->values();
    $stop1 = $stops[0];
    $stop2 = $stops[1];

    $svc = app(CheckinService::class);

    // Attempt to check in on stop 2 (DROP) directly without completing stop 1.
    expect(fn () => $svc->record($courier, $stop2, [
        'type'            => 'ARRIVED',
        'observed_at'     => now()->toIso8601String(),
        'idempotency_key' => (string) Str::uuid(),
    ]))->toThrow(\App\Exceptions\DomainException::class);

    // Complete stop 1 (ARRIVED → PICKED_UP → DELIVERED), then stop 2 ARRIVED succeeds.
    $svc->record($courier, $stop1, [
        'type'            => 'ARRIVED',
        'observed_at'     => now()->toIso8601String(),
        'idempotency_key' => (string) Str::uuid(),
    ]);
    $svc->record($courier, $stop1, [
        'type'            => 'PICKED_UP',
        'observed_at'     => now()->addSecond()->toIso8601String(),
        'idempotency_key' => (string) Str::uuid(),
    ]);
    $svc->record($courier, $stop1, [
        'type'            => 'DELIVERED',
        'observed_at'     => now()->addSeconds(2)->toIso8601String(),
        'idempotency_key' => (string) Str::uuid(),
    ]);

    $res = $svc->record($courier, $stop2, [
        'type'            => 'ARRIVED',
        'observed_at'     => now()->addSeconds(3)->toIso8601String(),
        'idempotency_key' => (string) Str::uuid(),
    ]);
    expect($res['checkin']->type)->toBe('ARRIVED');
});
