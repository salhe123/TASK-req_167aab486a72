<?php

use App\Services\Security\DeviceFingerprint;

it('produces a stable sha256 for the same inputs', function () {
    $a = DeviceFingerprint::compute('UA', '1.1.1.1', 'nonceX');
    $b = DeviceFingerprint::compute('UA', '1.1.1.1', 'nonceX');
    expect($a)->toBe($b)
        ->and(strlen($a))->toBe(64);
});

it('changes when any input changes', function () {
    $base = DeviceFingerprint::compute('UA', '1.1.1.1', 'nonceX');
    expect(DeviceFingerprint::compute('UB', '1.1.1.1', 'nonceX'))->not->toBe($base);
    expect(DeviceFingerprint::compute('UA', '2.2.2.2', 'nonceX'))->not->toBe($base);
    expect(DeviceFingerprint::compute('UA', '1.1.1.1', 'nonceY'))->not->toBe($base);
});
