<?php

namespace App\Quests;

/** Completion periods. A challenge can be completed once per period. */
final class Periods
{
    public const string ONCE = 'once';

    public static function key(string $type, \DateTimeImmutable $today): string
    {
        return match ($type) {
            'DAILY' => $today->format('Y-m-d'),
            'WEEKLY' => self::isoWeek($today),
            default => self::ONCE,
        };
    }

    /** The key of the period just before the one containing today, used for streaks. */
    public static function previousKey(string $type, \DateTimeImmutable $today): ?string
    {
        return match ($type) {
            'DAILY' => $today->modify('-1 day')->format('Y-m-d'),
            'WEEKLY' => self::isoWeek($today->modify('-1 week')),
            default => null,
        };
    }

    public static function isoWeek(\DateTimeImmutable $d): string
    {
        return $d->format('o-\WW');
    }

    public static function weekStart(\DateTimeImmutable $d): \DateTimeImmutable
    {
        return $d->modify('-'.((int) $d->format('N') - 1).' days');
    }
}
