<?php

namespace App\Events;

final readonly class AchievementUnlocked
{
    public function __construct(public int $userId, public int $achievementId, public string $code, public string $name, public ?int $rewardAssetId)
    {
    }
}
