<?php

namespace App\Events;

final readonly class CompletionRejected
{
    public function __construct(public int $completionId, public int $userId, public int $challengeId, public ?string $reason)
    {
    }
}
