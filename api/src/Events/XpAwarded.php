<?php

namespace App\Events;

/** Amount is negative for reversals. Totals are after the transaction. */
final readonly class XpAwarded
{
    public function __construct(public int $userId, public int $categoryId, public int $completionId, public int $amount, public int $totalXp, public int $level)
    {
    }
}
