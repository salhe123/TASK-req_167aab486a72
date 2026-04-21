<?php

namespace App\Support;

/**
 * Deterministic JSON serialization:
 *   - object keys are sorted lexicographically at every depth
 *   - slashes are not escaped
 *   - unicode is preserved as-is
 *   - no trailing newline
 *
 * Two payloads that differ only in key order produce the same output, so
 * sha256 over the result is a stable content hash.
 */
class CanonicalJson
{
    public static function encode(mixed $value): string
    {
        return self::jsonEncode(self::normalize($value));
    }

    private static function normalize(mixed $value): mixed
    {
        if (is_array($value)) {
            if (array_is_list($value)) {
                return array_map(fn ($v) => self::normalize($v), $value);
            }
            ksort($value);
            $out = [];
            foreach ($value as $k => $v) {
                $out[(string) $k] = self::normalize($v);
            }
            return $out;
        }
        if ($value instanceof \BackedEnum) {
            return $value->value;
        }
        if ($value instanceof \UnitEnum) {
            return $value->name;
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format(\DateTimeInterface::ATOM);
        }
        if (is_object($value)) {
            if (method_exists($value, 'toArray')) {
                return self::normalize($value->toArray());
            }
            return self::normalize((array) $value);
        }
        return $value;
    }

    private static function jsonEncode(mixed $value): string
    {
        $result = json_encode(
            $value,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );
        return $result;
    }
}
