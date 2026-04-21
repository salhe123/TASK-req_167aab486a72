<?php

namespace App\Services\Crypto;

/**
 * Loads the Key Encryption Key from a mounted secret file (plan §0 inv. 4).
 * The KEK stays in process memory for the request lifetime and is never
 * written to logs, the database, or the cache.
 *
 * If the file is absent at boot, /health/ready must return 503. That gate
 * is implemented in the health controller (Phase 9); this provider only
 * surfaces the error when someone asks for the KEK.
 */
class KekProvider
{
    private ?string $kek = null;
    private bool $loaded = false;

    public function get(): string
    {
        if ($this->loaded && $this->kek !== null) {
            return $this->kek;
        }
        $this->loaded = true;
        $path = (string) config('lexroute.crypto.kek_path');
        if (! $path || ! is_readable($path)) {
            throw new \RuntimeException("KEK file is not accessible at {$path}");
        }
        $raw = rtrim((string) file_get_contents($path), "\r\n");
        if ($raw === '') {
            throw new \RuntimeException("KEK file is empty at {$path}");
        }
        $this->kek = $raw;
        return $this->kek;
    }

    public function available(): bool
    {
        try {
            $this->get();
            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
