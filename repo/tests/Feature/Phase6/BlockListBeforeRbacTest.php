<?php

use App\Exceptions\DomainException;
use App\Models\AllowBlockListEntry;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\ServiceTier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Delivery\DeliveryRequestService;
use App\Support\TenantContext;
use Illuminate\Support\Str;

it('block-list hit returns 403 location_blocked and does not write a PERMISSION_CHANGE audit', function () {
    $tenant = Tenant::factory()->create();
    app(TenantContext::class)->set($tenant->id);
    $attorney = User::factory()->forTenant($tenant)->create();

    $p = Location::create([
        'id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'label' => 'P',
        'address_masked' => 'm', 'address_full_encrypted' => 'x',
        'lat_reduced' => 1, 'lng_reduced' => 1, 'lat_full_encrypted' => 'x', 'lng_full_encrypted' => 'x',
    ]);
    $d = Location::create([
        'id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'label' => 'D',
        'address_masked' => 'm', 'address_full_encrypted' => 'x',
        'lat_reduced' => 2, 'lng_reduced' => 2, 'lat_full_encrypted' => 'x', 'lng_full_encrypted' => 'x',
    ]);

    ServiceTier::create([
        'id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'code' => 'STANDARD', 'sla_minutes' => 240,
    ]);

    AllowBlockListEntry::create([
        'id' => (string) Str::uuid(),
        'tenant_id' => $tenant->id,
        'target_type' => 'LOCATION',
        'target_id'   => $p->id,
        'mode'        => 'BLOCK',
        'reason'      => 'test',
        'created_by'  => $attorney->id,
    ]);

    try {
        app(DeliveryRequestService::class)->create($attorney, [
            'service_tier' => 'STANDARD',
            'pickup_location_id' => $p->id,
            'dropoff_location_id' => $d->id,
        ]);
        test()->fail('Expected location_blocked');
    } catch (DomainException $e) {
        expect($e->code())->toBe('location_blocked')
            ->and($e->status())->toBe(403);
    }

    $permChanges = AuditLog::where('action', 'PERMISSION_CHANGE')->count();
    expect($permChanges)->toBe(0);
});
