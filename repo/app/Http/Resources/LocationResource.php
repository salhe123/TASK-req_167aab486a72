<?php

namespace App\Http\Resources;

use App\Models\Location;
use App\Services\Location\LocationService;
use App\Services\Rbac\MaskingPolicy;
use App\Services\Rbac\PermissionGrantChecker;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Serializer-level masking (plan §3.5). Even if an internal query leaks the
 * full encrypted fields upstream, the Resource never emits plaintext unless
 * the caller holds an active `sensitive_location` grant for this location.
 *
 * After sensitive-field substitution, the payload is further filtered through
 * the role-level `MaskingPolicy`: roles whose `field_view_allowlist` is
 * non-empty see only those fields (empty allowlist means "no restriction").
 */
class LocationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var Location $loc */
        $loc = $this->resource;

        $base = [
            'id'              => $loc->id,
            'label'           => $loc->label,
            'address'         => $loc->address_masked,
            // Preserve null when coordinates were not captured; don't coerce to 0.0.
            'lat'             => $loc->lat_reduced === null ? null : (float) $loc->lat_reduced,
            'lng'             => $loc->lng_reduced === null ? null : (float) $loc->lng_reduced,
            'is_allowlisted'  => (bool) $loc->is_allowlisted,
            'is_blocklisted'  => (bool) $loc->is_blocklisted,
            'precision'       => 'reduced',
        ];

        $user = $request->user();
        if ($user && app(PermissionGrantChecker::class)->userHasGrant($user, 'sensitive_location', $loc->id)) {
            $full = app(LocationService::class)->readFull($user, $loc);
            $base = array_replace($base, [
                'address'   => $full['address'],
                'lat'       => $full['lat'],
                'lng'       => $full['lng'],
                'precision' => 'full',
            ]);
        }

        // Role-level field filtering — no-op for roles with empty allowlist.
        if ($user) {
            $base = app(MaskingPolicy::class)->filter($user, $base);
        }

        return $base;
    }
}
