<?php

namespace App\Support;

/**
 * Reads a secret from a file (mounted via Docker secrets or similar). Falls back
 * to a given default when the file is absent or unreadable — callers decide
 * whether that fallback is acceptable.
 */
class SecretFile
{
    public static function resolve(?string $path, string $default = ''): string
    {
        if ($path && is_readable($path)) {
            $contents = @file_get_contents($path);
            if ($contents !== false) {
                return rtrim($contents, "\r\n");
            }
        }
        return $default;
    }
}
