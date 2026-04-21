<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Resources\LocationResource;
use App\Models\Location;
use App\Services\Location\LocationService;
use Illuminate\Http\Request;

class LocationController extends Controller
{
    public function __construct(private readonly LocationService $service) {}

    public function store(Request $request)
    {
        // Location creation is allowed for attorneys (who submit requests) and ops/admin.
        $user = $request->user();
        $this->requireAnyRole($user, ['Attorney', 'Operations', 'Administrator']);

        $data = $request->validate([
            'label'         => ['required', 'string', 'max:190'],
            'addressFull'   => ['required', 'string'],
            'latFull'       => ['nullable', 'numeric', 'between:-90,90'],
            'lngFull'       => ['nullable', 'numeric', 'between:-180,180'],
            'isAllowlisted' => ['nullable', 'boolean'],
            'isBlocklisted' => ['nullable', 'boolean'],
        ]);

        $loc = $this->service->create($user, $data);
        return new LocationResource($loc);
    }

    public function show(Request $request, string $id)
    {
        $user = $request->user();
        $this->requireAnyRole($user, ['Attorney', 'Courier', 'Operations', 'Administrator']);

        $loc = Location::query()->find($id);
        if (! $loc) {
            throw DomainException::of('not_found', 'Location not found.', 404);
        }

        // Object-level scope: Ops/Admin see any tenant location. Attorneys
        // may only read locations they own OR locations attached to their own
        // delivery requests. Couriers may only read locations on stops they
        // are assigned to. A `sensitive_location` grant on the specific
        // location also unlocks access (defensive consistency with
        // LocationResource's unmasking rule).
        $roles = $user->roles()->pluck('name')->all();
        $isOpsOrAdmin = array_intersect($roles, ['Operations', 'Administrator']) !== [];

        if (! $isOpsOrAdmin) {
            $hasGrant = app(\App\Services\Rbac\PermissionGrantChecker::class)
                ->userHasGrant($user, 'sensitive_location', $loc->id);

            if (! $hasGrant) {
                $accessible = false;

                if (in_array('Attorney', $roles, true)) {
                    $accessible = \App\Models\DeliveryRequest::query()
                        ->where('attorney_user_id', $user->id)
                        ->where(function ($q) use ($loc) {
                            $q->where('pickup_location_id', $loc->id)
                              ->orWhere('dropoff_location_id', $loc->id);
                        })
                        ->exists();
                }

                if (! $accessible && in_array('Courier', $roles, true)) {
                    $accessible = \App\Models\RouteStop::query()
                        ->whereHas('deliveryRequest', fn ($q) => $q->where('assigned_courier_id', $user->id))
                        ->where('location_id', $loc->id)
                        ->exists();
                }

                if (! $accessible) {
                    // Return 404 rather than 403 so callers cannot enumerate
                    // tenant location ids they don't have access to.
                    throw DomainException::of('not_found', 'Location not found.', 404);
                }
            }
        }

        return new LocationResource($loc);
    }
}
