<?php

namespace App\Events;

/** Dispatched inside the registration transaction so dependants exist before the response. */
final readonly class UserRegistered
{
    public function __construct(public int $userId, public string $username, public string $displayName)
    {
    }
}
