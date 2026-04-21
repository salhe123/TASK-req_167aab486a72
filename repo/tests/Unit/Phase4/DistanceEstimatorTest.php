<?php

use App\Models\Location;
use App\Services\Delivery\DistanceEstimator;

it('computes ~3.1 miles between two points ~5km apart', function () {
    $a = new Location();
    $a->lat_reduced = 40.7128;   // NYC City Hall (reduced)
    $a->lng_reduced = -74.0060;
    $b = new Location();
    $b->lat_reduced = 40.7589;   // Times Square (reduced)
    $b->lng_reduced = -73.9851;

    $miles = app(DistanceEstimator::class)->milesBetween($a, $b);

    // Great-circle distance ≈ 3.35 miles; allow small tolerance for rounding.
    expect($miles)->toBeGreaterThan(3.0)->toBeLessThan(4.0);
});

it('returns null when either location has no coordinates', function () {
    $a = new Location();
    $a->lat_reduced = null;
    $a->lng_reduced = null;
    $b = new Location();
    $b->lat_reduced = 0.0;
    $b->lng_reduced = 0.0;

    expect(app(DistanceEstimator::class)->milesBetween($a, $b))->toBeNull();
    expect(app(DistanceEstimator::class)->milesBetween(null, $b))->toBeNull();
});
