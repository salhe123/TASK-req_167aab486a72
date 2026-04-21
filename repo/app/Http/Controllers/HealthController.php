<?php

namespace App\Http\Controllers;

use App\Services\Crypto\KekProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class HealthController
{
    public function up(): JsonResponse
    {
        return response()->json(['ok' => true]);
    }

    /**
     * /health/ready — 200 only when the KEK file is present AND the DB is reachable.
     * Returns 503 otherwise (plan §9.5, §3.4).
     */
    public function ready(KekProvider $kek): JsonResponse
    {
        $reasons = [];
        if (! $kek->available()) $reasons[] = 'kek_missing';
        try { DB::connection()->getPdo(); }
        catch (\Throwable) { $reasons[] = 'db_unreachable'; }

        if ($reasons) {
            return response()->json(['ok' => false, 'reasons' => $reasons], 503);
        }
        return response()->json(['ok' => true]);
    }

    public function metrics(): JsonResponse
    {
        // LARAVEL_START is defined in public/index.php at request boot. Under
        // test, the request never hits that bootstrapper, so the constant is
        // missing — fall back to "now" (uptime = 0) instead of blowing up.
        $start = defined('LARAVEL_START') ? LARAVEL_START : microtime(true);
        return response()->json([
            'uptime_seconds' => (int) (microtime(true) - $start),
            'php_version' => PHP_VERSION,
        ]);
    }
}
