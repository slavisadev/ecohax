<?php

namespace App\Events;

/**
 * The account is about to be suspended or deleted. A listener that cannot release what the account holds
 * (a paid subscription) throws, and the account stays as it was.
 */
final readonly class AccountClosing
{
    public function __construct(public int $userId)
    {
    }
}
