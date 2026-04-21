<?php

namespace App\Services\Location;

/**
 * Plan §3.3: reduce sensitive location data to a non-identifying form.
 *
 *   maskAddress("1247 Main St")  -> "1200 Block, Main St"
 *   maskAddress("12A Main St")   -> "0 Block, Main St"     (letter-suffix: tiny numbers collapse to block 0)
 *   maskAddress("1245-1247 Main")-> "1200 Block, Main"     (range: use the lower bound)
 *   maskAddress("Main St")       -> "Main St"              (no leading number: leave as-is)
 *
 * Rounding block: floor(number / 100) * 100.
 */
class CoordinateMasker
{
    public function maskAddress(string $address): string
    {
        $trimmed = ltrim($address);

        // Match a leading number that may have:
        //   - a letter suffix (12A, 45B)
        //   - a hyphen range (1245-1247)
        if (preg_match('/^(\d+)(?:-(\d+))?([A-Za-z])?\s+(.*)$/u', $trimmed, $m)) {
            $low = (int) $m[1];
            $block = intdiv($low, 100) * 100;
            $rest = $m[4];
            return "{$block} Block, {$rest}";
        }

        return $trimmed;
    }

    /**
     * Three-decimal rounding using banker's rounding (half-to-even) as the
     * plan requests ("rounds half-to-even cleanly"). PHP's `round()` supports
     * PHP_ROUND_HALF_EVEN directly.
     */
    public function reducePrecision(float $coord): float
    {
        return round($coord, 3, PHP_ROUND_HALF_EVEN);
    }
}
