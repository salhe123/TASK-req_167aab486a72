<?php

namespace App\Services\Delivery;

use App\Exceptions\DomainException;
use App\Models\DeliveryRequest;
use App\Models\Location;
use App\Models\RouteStop;
use App\Models\ServiceTier;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Rbac\AllowBlockService;
use App\Services\Rbac\TierEntitlementService;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * State machine (plan §4.6):
 *   DRAFT → SUBMITTED → ASSIGNED → IN_PROGRESS → COMPLETED
 *   DRAFT → CANCELED (from SUBMITTED or ASSIGNED only)
 *
 * Block-list checks run BEFORE RBAC (plan §0 invariant 2), which is why we
 * delegate to AllowBlockService in the opening lines of create() and assign().
 */
class DeliveryRequestService
{
    public function __construct(
        private readonly TenantContext $tenants,
        private readonly AllowBlockService $allowBlock,
        private readonly TierEntitlementService $tiers,
        private readonly AuditService $audit,
        private readonly DistanceEstimator $distance,
    ) {}

    public function create(User $actor, array $input): DeliveryRequest
    {
        $tierCode = (string) $input['service_tier'];

        // Resolve both locations and run block-list FIRST.
        /** @var Location $pickup */
        $pickup = Location::query()->where('id', $input['pickup_location_id'])->firstOrFail();
        /** @var Location $dropoff */
        $dropoff = Location::query()->where('id', $input['dropoff_location_id'])->firstOrFail();
        $this->allowBlock->assertNotBlocked('LOCATION', $pickup->id);
        $this->allowBlock->assertNotBlocked('LOCATION', $dropoff->id);

        // Tier entitlement.
        $this->tiers->assertCanCreate($actor, $tierCode);

        /** @var ServiceTier $tier */
        $tier = ServiceTier::query()->where('code', $tierCode)->where('is_active', true)->firstOrFail();

        return DB::transaction(function () use ($actor, $pickup, $dropoff, $tier, $input) {
            $req = DeliveryRequest::query()->create([
                'id' => (string) Str::uuid(),
                'tenant_id' => $this->tenants->require(),
                'attorney_user_id' => $actor->id,
                'service_tier' => $tier->code,
                'pickup_location_id' => $pickup->id,
                'dropoff_location_id' => $dropoff->id,
                'state' => DeliveryRequest::SUBMITTED,
                'sla_due_at' => now()->addMinutes($tier->sla_minutes),
                'notes' => $input['notes'] ?? null,
            ]);
            $this->audit->record('DELIVERY_REQUEST_CREATED', 'delivery_request', $req->id, [
                'tier' => $tier->code,
            ], actorUserId: $actor->id);
            return $req;
        });
    }

    public function assign(User $actor, DeliveryRequest $req, string $courierId, array $stops): DeliveryRequest
    {
        $this->allowBlock->assertNotBlocked('COURIER', $courierId);

        if ($req->state !== DeliveryRequest::SUBMITTED) {
            throw DomainException::of('invalid_state', 'Only SUBMITTED requests can be assigned.', 409, ['state' => $req->state]);
        }

        // Validate courier exists in tenant and has Courier role.
        $courier = User::query()->where('id', $courierId)->first();
        if (! $courier || $courier->tenant_id !== $req->tenant_id) {
            throw DomainException::of('invalid_courier', 'Courier not found in this tenant.', 422);
        }
        if (! $courier->roles()->where('name', 'Courier')->exists()) {
            throw DomainException::of('invalid_courier', 'Assigned user does not have Courier role.', 422);
        }

        // Validate each stop location is tenant-visible.
        foreach ($stops as $stop) {
            if (! Location::query()->where('id', $stop['location_id'])->exists()) {
                throw DomainException::of('invalid_location', 'Location not found: ' . $stop['location_id'], 422);
            }
        }

        // Enforce route-stop topology: at least one PICKUP and one DROP, and all
        // PICKUP stops must precede DROP stops in the provided ordering.
        $pickupCount = 0;
        $dropCount   = 0;
        $sawDrop     = false;
        foreach ($stops as $stop) {
            $type = $stop['stop_type'] ?? null;
            if ($type === RouteStop::PICKUP) {
                if ($sawDrop) {
                    throw DomainException::of(
                        'invalid_topology',
                        'PICKUP stops must precede DROP stops in the route.',
                        422,
                    );
                }
                $pickupCount++;
            } elseif ($type === RouteStop::DROP) {
                $dropCount++;
                $sawDrop = true;
            }
        }
        if ($pickupCount < 1 || $dropCount < 1) {
            throw DomainException::of(
                'invalid_topology',
                'Route must contain at least one PICKUP and one DROP stop.',
                422,
                ['pickup_count' => $pickupCount, 'drop_count' => $dropCount],
            );
        }

        return DB::transaction(function () use ($actor, $req, $courierId, $stops) {
            $req->assigned_courier_id = $courierId;
            $req->state = DeliveryRequest::ASSIGNED;
            $req->save();

            // Resolve every stop's Location once so we can compute mile
            // estimates from the previous stop via Haversine when the caller
            // doesn't supply an explicit value. Every assigned stop is
            // guaranteed a non-null mile_estimate this way (prompt requires
            // "distance estimates in miles" on courier route plans).
            $stopLocations = [];
            foreach ($stops as $s) {
                $stopLocations[$s['location_id']] =
                    Location::query()->where('id', $s['location_id'])->first();
            }

            $prevLocation = null;
            foreach ($stops as $i => $stop) {
                $explicit = $stop['mile_estimate'] ?? null;
                $computed = $explicit;
                if ($computed === null && $prevLocation) {
                    $computed = $this->distance->milesBetween(
                        $prevLocation,
                        $stopLocations[$stop['location_id']] ?? null,
                    );
                }
                // First stop with no explicit value: zero miles from origin.
                if ($computed === null) {
                    $computed = 0.0;
                }

                RouteStop::query()->create([
                    'id'                  => (string) Str::uuid(),
                    'tenant_id'           => $req->tenant_id,
                    'delivery_request_id' => $req->id,
                    'sequence'            => $i + 1,
                    'location_id'         => $stop['location_id'],
                    'stop_type'           => $stop['stop_type'],
                    'mile_estimate'       => $computed,
                ]);

                $prevLocation = $stopLocations[$stop['location_id']] ?? $prevLocation;
            }

            $this->audit->record('DELIVERY_REQUEST_ASSIGNED', 'delivery_request', $req->id, [
                'courier_id' => $courierId,
                'stops' => count($stops),
            ], actorUserId: $actor->id);

            return $req;
        });
    }

    public function cancel(User $actor, DeliveryRequest $req, string $reason): DeliveryRequest
    {
        if (! in_array($req->state, [DeliveryRequest::SUBMITTED, DeliveryRequest::ASSIGNED], true)) {
            throw DomainException::of('invalid_state', 'Only SUBMITTED or ASSIGNED requests can be canceled.', 409, ['state' => $req->state]);
        }
        $req->state = DeliveryRequest::CANCELED;
        $req->canceled_reason = $reason;
        $req->save();
        $this->audit->record('DELIVERY_REQUEST_CANCELED', 'delivery_request', $req->id, ['reason' => $reason], actorUserId: $actor->id);
        return $req;
    }
}
