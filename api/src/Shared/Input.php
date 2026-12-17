<?php

namespace App\Shared;

/** Reads optional fields from a decoded JSON body, failing with validation_failed like the DTOs do. */
final class Input
{
    public static function int(array $in, string $key): ?int
    {
        $v = $in[$key] ?? null;

        return is_numeric($v) ? (int) $v : null;
    }

    public static function text(array $in, string $key, int $max, bool $required = false, int $min = 0): ?string
    {
        $v = $in[$key] ?? null;
        if (null !== $v && !\is_string($v)) {
            throw self::invalid($key, 'must be text');
        }
        if ($required && (null === $v || '' === trim($v))) {
            throw self::invalid($key, 'is required');
        }
        if (null !== $v && mb_strlen($v) > $max) {
            throw self::invalid($key, "can be up to $max characters");
        }
        if (null !== $v && mb_strlen(trim($v)) < $min) {
            throw self::invalid($key, "needs at least $min characters");
        }

        return $v;
    }

    private static function invalid(string $key, string $problem): ApiException
    {
        return new ApiException(400, 'validation_failed', ucfirst($key).' '.$problem);
    }
}
