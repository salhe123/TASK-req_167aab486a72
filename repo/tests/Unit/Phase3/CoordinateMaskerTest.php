<?php

use App\Services\Location\CoordinateMasker;

it('masks a normal street number to its 100-block', function () {
    $m = new CoordinateMasker();
    expect($m->maskAddress('1247 Main St'))->toBe('1200 Block, Main St')
        ->and($m->maskAddress('100 Pine Ave'))->toBe('100 Block, Pine Ave')
        ->and($m->maskAddress('99 Pine Ave'))->toBe('0 Block, Pine Ave');
});

it('handles letter-suffix numbers', function () {
    $m = new CoordinateMasker();
    expect($m->maskAddress('12A Main St'))->toBe('0 Block, Main St')
        ->and($m->maskAddress('245B Oak Blvd'))->toBe('200 Block, Oak Blvd');
});

it('handles hyphen-range numbers (uses the lower bound)', function () {
    $m = new CoordinateMasker();
    expect($m->maskAddress('1245-1247 Main St'))->toBe('1200 Block, Main St')
        ->and($m->maskAddress('100-105 Pine'))->toBe('100 Block, Pine');
});

it('leaves addresses without a leading number alone', function () {
    $m = new CoordinateMasker();
    expect($m->maskAddress('Main St'))->toBe('Main St');
});

it('handles unicode and trims leading whitespace', function () {
    $m = new CoordinateMasker();
    expect($m->maskAddress('  1247 Rüe de Éléphant'))->toBe('1200 Block, Rüe de Éléphant');
});

it('reduces precision to 3 decimals using banker rounding', function () {
    $m = new CoordinateMasker();
    expect($m->reducePrecision(40.7128))->toBe(40.713)
        ->and($m->reducePrecision(-74.0060))->toBe(-74.006)
        ->and($m->reducePrecision(0.0005))->toBe(0.0)    // half-to-even
        ->and($m->reducePrecision(0.0015))->toBe(0.002); // half-to-even
});
