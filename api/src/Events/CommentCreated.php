<?php

namespace App\Events;

final readonly class CommentCreated
{
    public function __construct(public int $commentId, public int $postId, public int $postAuthorId, public int $commenterId, public ?int $parentAuthorId)
    {
    }
}
