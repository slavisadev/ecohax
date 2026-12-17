<?php

namespace App\Events;

/** The account was anonymised; owners of user content remove or detach it. */
final readonly class UserDeleted
{
    public function __construct(public int $userId)
    {
    }
}
