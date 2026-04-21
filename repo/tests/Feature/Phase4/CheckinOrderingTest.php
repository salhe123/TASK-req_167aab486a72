<?php

use App\Models\DeliveryRequest;
use App\Models\Location;
use App\Models\RouteStop;
use App\Models\ServiceTier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Delivery\CheckinService;
use App\Exceptions\DomainException;
use App\Support\TenantContext;
use Illuminate\Support\Str;

function phase4Seed(): array {
    $tenant = Tenant::factory()->create();
    app(TenantContext::class)->set($tenant->id);

    $courier  = User::factory()->forTenant($tenant)->create(['username' => 'courier1']);
    $attorney = User::factory()->forTenant($tenant)->create(['username' => 'attorney1']);

    ServiceTier::create([
        'id' => (string) Str::uuid(),
        'tenant_id' => $tenant->id, 'code' => 'STANDARD', 'sla_minutes' => 240,
    ]);

    $pickup = Location::create([
        'id' => (string) Str::uuid(),
        'tenant_id' => $tenant->id, 'label' => 'P', 'address_masked' => '100 Block, A St',
        'address_full_encrypted' => 'x', 'lat_reduced' => 1.0, 'lng_reduced' => 1.0,
        'lat_full_encrypted' => 'x', 'lng_full_encrypted' => 'x',
    ]);
    $drop = Location::create([
        'id' => (string) Str::uuid(),
        'tenant_id' => $tenant->id, 'label' => 'D', 'address_masked' => '200 Block, B St',
        'address_full_encrypted' => 'x', 'lat_reduced' => 2.0, 'lng_reduced' => 2.0,
        'lat_full_encrypted' => 'x', 'lng_full_encrypted' => 'x',
    ]);

    $req = DeliveryRequest::create([
        'id' => (string) Str::uuid(),
        'tenant_id' => $tenant->id,
        'attorney_user_id' => $attorney->id,
        'service_tier' => 'STANDARD',
        'pickup_location_id' => $pickup->id,
        'dropoff_location_id' => $drop->id,
        'assigned_courier_id' => $courier->id,
        'state' => DeliveryRequest::ASSIGNED,
        'sla_due_at' => now()->addHours(4),
    ]);

    $stop1 = RouteStop::create([
        'id' => (string) Str::uuid(), 'delivery_request_id' => $req->id,
        'sequence' => 1, 'location_id' => $pickup->id, 'stop_type' => RouteStop::PICKUP,
    ]);
    $stop2 = RouteStop::create([
        'id' => (string) Str::uuid(), 'delivery_request_id' => $req->id,
        'sequence' => 2, 'location_id' => $drop->id, 'stop_type' => RouteStop::DROP,
    ]);

    return compact('tenant', 'courier', 'req', 'stop1', 'stop2');
}

it('allows ARRIVED → PICKED_UP → DELIVERED on a pickup stop', function () {
    ['courier' => $courier, 'stop1' => $stop1] = phase4Seed();
    /** @var CheckinService $svc */
    $svc = app(CheckinService::class);

    $svc->record($courier, $stop1, ['type' => 'ARRIVED', 'idempotency_key' => (string) Str::uuid()]);
    $svc->record($courier, $stop1, ['type' => 'PICKED_UP', 'idempotency_key' => (string) Str::uuid()]);
    $r = $svc->record($courier, $stop1, ['type' => 'DELIVERED', 'idempotency_key' => (string) Str::uuid()]);
    expect($r['deduped'])->toBeFalse();
});

it('rejects PICKED_UP before ARRIVED with checkin_order_violation', function () {
    ['courier' => $courier, 'stop1' => $stop1] = phase4Seed();
    $svc = app(CheckinService::class);

    try {
        $svc->record($courier, $stop1, ['type' => 'PICKED_UP', 'idempotency_key' => (string) Str::uuid()]);
        test()->fail('Expected checkin_order_violation');
    } catch (DomainException $e) {
        expect($e->code())->toBe('checkin_order_violation');
    }
});

it('rejects PICKED_UP on a DROP stop', function () {
    ['courier' => $courier, 'stop2' => $stop2] = phase4Seed();
    $svc = app(CheckinService::class);

    try {
        $svc->record($courier, $stop2, ['type' => 'PICKED_UP', 'idempotency_key' => (string) Str::uuid()]);
        test()->fail('Expected checkin_order_violation');
    } catch (DomainException $e) {
        expect($e->code())->toBe('checkin_order_violation');
    }
});

it('deduplicates replayed check-ins by idempotency_key', function () {
    ['courier' => $courier, 'stop1' => $stop1] = phase4Seed();
    $svc = app(CheckinService::class);

    $key = (string) Str::uuid();
    $first  = $svc->record($courier, $stop1, ['type' => 'ARRIVED', 'idempotency_key' => $key]);
    $second = $svc->record($courier, $stop1, ['type' => 'ARRIVED', 'idempotency_key' => $key]);
    expect($second['deduped'])->toBeTrue()
        ->and($second['checkin']->id)->toBe($first['checkin']->id);
});

it('transitions request to IN_PROGRESS on first ARRIVED and COMPLETED on last DELIVERED', function () {
    ['courier' => $courier, 'req' => $req, 'stop1' => $stop1, 'stop2' => $stop2] = phase4Seed();
    $svc = app(CheckinService::class);

    $svc->record($courier, $stop1, ['type' => 'ARRIVED', 'idempotency_key' => (string) Str::uuid()]);
    expect($req->fresh()->state)->toBe(DeliveryRequest::IN_PROGRESS);

    $svc->record($courier, $stop1, ['type' => 'PICKED_UP', 'idempotency_key' => (string) Str::uuid()]);
    $svc->record($courier, $stop1, ['type' => 'DELIVERED', 'idempotency_key' => (string) Str::uuid()]);
    $svc->record($courier, $stop2, ['type' => 'ARRIVED', 'idempotency_key' => (string) Str::uuid()]);
    $svc->record($courier, $stop2, ['type' => 'DELIVERED', 'idempotency_key' => (string) Str::uuid()]);
    expect($req->fresh()->state)->toBe(DeliveryRequest::COMPLETED);
});
