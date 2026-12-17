<?php

namespace App\Progression;

/** Level curves from the spec: overall XP to reach level L = 50·(L−1)²; categories use an easier 25·(L−1)². */
final class Levels
{
    public static function requiredXp(int $level): int
    {
        return 50 * ($level - 1) ** 2;
    }

    public static function levelFor(int $xp): int
    {
        return $xp <= 0 ? 1 : 1 + (int) floor(sqrt($xp / 50.0) + 1e-9);
    }

    public static function categoryRequiredXp(int $level): int
    {
        return 25 * ($level - 1) ** 2;
    }

    public static function categoryLevelFor(int $xp): int
    {
        return $xp <= 0 ? 1 : 1 + (int) floor(sqrt($xp / 25.0) + 1e-9);
    }

    public static function tierFor(int $level): string
    {
        return match (true) {
            $level < 5 => 'BEGINNER',
            $level < 10 => 'LEARNER',
            $level < 15 => 'PRACTITIONER',
            $level < 25 => 'CHANGEMAKER',
            default => 'ECO_HERO',
        };
    }
}
