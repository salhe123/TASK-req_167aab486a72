<?php

use App\Models\DeliveryRequest;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Rbac\AbacService;
use App\Support\TenantContext;

it('allows the assigned courier to update when state is ASSIGNED or IN_PROGRESS', function () {
    $tenant = Tenant::factory()->create();
    app(TenantContext::class)->set($tenant->id);
    $courier = User::factory()->forTenant($tenant)->create();
    $other = User::factory()->forTenant($tenant)->create();

    $r = new DeliveryRequest(['tenant_id' => $tenant->id, 'attorney_user_id' => $other->id,
        'service_tier' => 'STANDARD',
        'pickup_location_id' => '00000000-0000-0000-0000-000000000000',
        'dropoff_location_id' => '00000000-0000-0000-0000-000000000000',
        'assigned_courier_id' => $courier->id,
        'state' => DeliveryRequest::ASSIGNED,
        'sla_due_at' => now(),
    ]);

    $abac = app(AbacService::class);
    expect($abac->can($courier, 'delivery_request:update', $r))->toBeTrue();

    $r->state = DeliveryRequest::COMPLETED;
    expect($abac->can($courier, 'delivery_request:update', $r))->toBeFalse();

    $r->state = DeliveryRequest::ASSIGNED;
    expect($abac->can($other, 'delivery_request:update', $r))->toBeFalse();
});
