<?php

namespace App\Events;

final readonly class ReplyCreated
{
    public function __construct(public int $replyId, public int $topicId, public int $topicAuthorId, public int $replierId, public ?int $parentAuthorId)
    {
    }
}
