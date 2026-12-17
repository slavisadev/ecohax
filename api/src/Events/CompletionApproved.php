<?php

namespace App\Events;

/** reviewed is true when a moderator approved it, so the player is waiting to hear back. */
final readonly class CompletionApproved
{
    public function __construct(public int $completionId, public int $userId, public int $challengeId, public int $categoryId, public int $xp, public bool $reviewed)
    {
    }
}
