<?php

namespace App\Services\Delivery;

use App\Models\Location;

/**
 * Computes straight-line (great-circle) distance in miles between two
 * Locations using the Haversine formula. The courier operations product
 * requires every assigned route stop to carry a mile estimate; when the UI
 * does not provide one explicitly we fall back to this helper so the
 * requirement is satisfied by default.
 *
 * Only reduced-precision coordinates are used (the same masked values any
 * authorised viewer sees); we never decrypt full-precision fields here.
 * When either location lacks coordinates this returns null so the caller can
 * use a deterministic default.
 */
class DistanceEstimator
{
    private const EARTH_RADIUS_MILES = 3958.7613;

    public function milesBetween(?Location $a, ?Location $b): ?float
    {
        if (! $a || ! $b) return null;
        if ($a->lat_reduced === null || $a->lng_reduced === null) return null;
        if ($b->lat_reduced === null || $b->lng_reduced === null) return null;

        $lat1 = deg2rad((float) $a->lat_reduced);
        $lat2 = deg2rad((float) $b->lat_reduced);
        $dLat = $lat2 - $lat1;
        $dLng = deg2rad((float) $b->lng_reduced - (float) $a->lng_reduced);

        $h = sin($dLat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($dLng / 2) ** 2;
        $c = 2 * asin(min(1.0, sqrt($h)));

        return round(self::EARTH_RADIUS_MILES * $c, 2);
    }
}
