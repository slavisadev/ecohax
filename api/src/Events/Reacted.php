<?php

namespace App\Events;

final readonly class Reacted
{
    public function __construct(public int $postId, public int $postAuthorId, public int $userId, public string $type)
    {
    }
}
