<?php

namespace App\Events;

final readonly class Followed
{
    public function __construct(public int $followerId, public int $followedId)
    {
    }
}
