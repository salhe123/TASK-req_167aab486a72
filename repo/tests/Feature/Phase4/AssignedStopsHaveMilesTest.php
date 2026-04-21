<?php

use App\Models\DeliveryRequest;
use App\Models\RouteStop;
use App\Services\Delivery\DeliveryRequestService;
use Tests\Support\LexSeed;

it('assign() guarantees every stop has a non-null mile_estimate', function () {
    $tenant   = LexSeed::tenant();
    $attorney = LexSeed::user($tenant, 'Password!2345');
    $courier  = LexSeed::user($tenant, 'Password!2345');
    LexSeed::give($attorney, 'Attorney');
    LexSeed::give($courier, 'Courier');
    LexSeed::serviceTier($tenant, 'STANDARD', 240);

    $pickup  = LexSeed::location($tenant, ['label' => 'P', 'lat_reduced' => 40.7128, 'lng_reduced' => -74.0060]);
    $dropoff = LexSeed::location($tenant, ['label' => 'D', 'lat_reduced' => 40.7589, 'lng_reduced' => -73.9851]);

    $req = DeliveryRequest::create([
        'id' => (string) \Illuminate\Support\Str::uuid(),
        'tenant_id' => $tenant->id,
        'attorney_user_id' => $attorney->id,
        'service_tier' => 'STANDARD',
        'pickup_location_id' => $pickup->id,
        'dropoff_location_id' => $dropoff->id,
        'state' => DeliveryRequest::SUBMITTED,
        'sla_due_at' => now()->addHours(4),
    ]);

    // Caller passes no mile_estimate — the service must compute one.
    app(DeliveryRequestService::class)->assign($attorney, $req, $courier->id, [
        ['location_id' => $pickup->id,  'stop_type' => 'PICKUP'],
        ['location_id' => $dropoff->id, 'stop_type' => 'DROP'],
    ]);

    $stops = RouteStop::query()->where('delivery_request_id', $req->id)->orderBy('sequence')->get();
    expect($stops)->toHaveCount(2);
    foreach ($stops as $s) {
        expect($s->mile_estimate)->not->toBeNull();
    }
    // Second stop should have a positive computed distance from the first.
    expect((float) $stops[1]->mile_estimate)->toBeGreaterThan(0);
});
