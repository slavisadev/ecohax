<?php

namespace App\Shared;

/** Formats database timestamps the way the web client expects them: ISO 8601 in UTC. */
final class Time
{
    private static ?\DateTimeZone $utc = null;

    public static function iso(?string $value): ?string
    {
        if (null === $value) {
            return null;
        }
        self::$utc ??= new \DateTimeZone('UTC');

        return new \DateTimeImmutable($value)->setTimezone(self::$utc)->format('Y-m-d\TH:i:s.u\Z');
    }

    public static function now(): string
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
    }

    /** The current date in a user's time zone. */
    public static function today(string $timezone): \DateTimeImmutable
    {
        try {
            $zone = new \DateTimeZone($timezone);
        } catch (\Exception) {
            $zone = new \DateTimeZone('UTC');
        }

        return new \DateTimeImmutable('today', $zone);
    }
}
