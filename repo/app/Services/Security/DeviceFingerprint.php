<?php

namespace App\Services\Security;

/**
 * Stable device fingerprint per plan §2.5: sha256(UA + IP + cookie_nonce).
 *
 * We accept the nonce from the client (an opaque, long-lived cookie set on
 * first visit). The server never writes to it — it only reads it into the
 * hash input. This keeps the fingerprint stable across sessions while still
 * varying across browsers, devices, and privacy modes.
 */
class DeviceFingerprint
{
    public static function compute(string $userAgent, string $ip, string $cookieNonce): string
    {
        return hash('sha256', "{$userAgent}|{$ip}|{$cookieNonce}");
    }
}
