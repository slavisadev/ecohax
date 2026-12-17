<?php

namespace App\Events;

final readonly class CompletionReversed
{
    public function __construct(public int $completionId, public int $userId, public int $challengeId, public ?string $reason)
    {
    }
}
