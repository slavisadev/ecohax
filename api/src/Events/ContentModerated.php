<?php

namespace App\Events;

/** Tells the author their content was hidden, removed or restored. */
final readonly class ContentModerated
{
    public function __construct(public int $authorId, public string $targetType, public int $targetId, public string $action, public ?string $reason)
    {
    }
}
