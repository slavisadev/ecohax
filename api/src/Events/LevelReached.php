<?php

namespace App\Events;

final readonly class LevelReached
{
    public function __construct(public int $userId, public int $level, public string $tier, public ?int $rewardAssetId)
    {
    }
}
