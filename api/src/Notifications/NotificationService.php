<?php

namespace App\Notifications;

use App\Catalog\CatalogService;
use App\Events\AchievementUnlocked;
use App\Events\CommentCreated;
use App\Events\CompletionApproved;
use App\Events\CompletionRejected;
use App\Events\CompletionReversed;
use App\Events\ContentModerated;
use App\Events\Followed;
use App\Events\LevelReached;
use App\Events\Reacted;
use App\Events\ReplyCreated;
use App\Identity\IdentityService;
use App\Shared\Cursor;
use App\Shared\Json;
use App\Shared\Time;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/** In-app notifications, written in the same transaction as the action that caused them. */
final class NotificationService
{
    public function __construct(
        private readonly Connection $db,
        private readonly IdentityService $identity,
        private readonly CatalogService $catalog,
    ) {
    }

    private function notify(int $userId, string $type, array $payload): void
    {
        $this->db->executeStatement('insert into notifications (user_id, type, payload) values (?, ?, ?)', [$userId, $type, Json::encode(Json::map($payload))]);
    }

    private function actor(int $userId): array
    {
        $u = $this->identity->summary($userId);

        return null === $u ? [] : ['actorUsername' => $u['username'], 'actorName' => $u['displayName']];
    }

    private function withReason(array $payload, ?string $reason): array
    {
        return null === $reason ? $payload : $payload + ['reason' => $reason];
    }

    #[AsEventListener]
    public function onLevel(LevelReached $e): void
    {
        $this->notify($e->userId, 'LEVEL_UP', ['level' => $e->level, 'tier' => $e->tier]);
    }

    #[AsEventListener]
    public function onAchievement(AchievementUnlocked $e): void
    {
        $this->notify($e->userId, 'ACHIEVEMENT', ['code' => $e->code, 'name' => $e->name]);
    }

    #[AsEventListener]
    public function onApproved(CompletionApproved $e): void
    {
        if ($e->reviewed) {
            $this->notify($e->userId, 'REVIEW_APPROVED', ['challengeId' => $e->challengeId,
                'challengeTitle' => $this->catalog->get($e->challengeId)['title'], 'xp' => $e->xp, 'completionId' => $e->completionId]);
        }
    }

    #[AsEventListener]
    public function onRejected(CompletionRejected $e): void
    {
        $this->notify($e->userId, 'REVIEW_REJECTED', $this->withReason(
            ['challengeId' => $e->challengeId, 'challengeTitle' => $this->catalog->get($e->challengeId)['title']], $e->reason));
    }

    #[AsEventListener]
    public function onReversed(CompletionReversed $e): void
    {
        $this->notify($e->userId, 'COMPLETION_REVERSED', $this->withReason(
            ['challengeId' => $e->challengeId, 'challengeTitle' => $this->catalog->get($e->challengeId)['title']], $e->reason));
    }

    #[AsEventListener]
    public function onComment(CommentCreated $e): void
    {
        if ($e->postAuthorId !== $e->commenterId) {
            $this->notify($e->postAuthorId, 'COMMENT', $this->actor($e->commenterId) + ['postId' => $e->postId]);
        }
        if (null !== $e->parentAuthorId && $e->parentAuthorId !== $e->commenterId && $e->parentAuthorId !== $e->postAuthorId) {
            $this->notify($e->parentAuthorId, 'COMMENT_REPLY', $this->actor($e->commenterId) + ['postId' => $e->postId]);
        }
    }

    #[AsEventListener]
    public function onReply(ReplyCreated $e): void
    {
        if ($e->topicAuthorId !== $e->replierId) {
            $this->notify($e->topicAuthorId, 'DISCUSSION_REPLY', $this->actor($e->replierId) + ['topicId' => $e->topicId]);
        }
        if (null !== $e->parentAuthorId && $e->parentAuthorId !== $e->replierId && $e->parentAuthorId !== $e->topicAuthorId) {
            $this->notify($e->parentAuthorId, 'DISCUSSION_REPLY', $this->actor($e->replierId) + ['topicId' => $e->topicId]);
        }
    }

    #[AsEventListener]
    public function onFollow(Followed $e): void
    {
        $this->notify($e->followedId, 'FOLLOW', $this->actor($e->followerId));
    }

    #[AsEventListener]
    public function onReaction(Reacted $e): void
    {
        $this->notify($e->postAuthorId, 'REACTION', $this->actor($e->userId) + ['postId' => $e->postId, 'reaction' => $e->type]);
    }

    #[AsEventListener]
    public function onModerated(ContentModerated $e): void
    {
        $this->notify($e->authorId, 'MODERATION', $this->withReason(
            ['targetType' => $e->targetType, 'targetId' => $e->targetId, 'action' => $e->action], $e->reason));
    }

    // ---- inbox --------------------------------------------------------------------------------

    public function list(int $userId, int $before, int $limit): array
    {
        $rows = $this->db->fetchAllAssociative('select id, type, payload, created_at, read_at from notifications where user_id = ? and id < ? order by id desc limit ?',
            [$userId, $before, $limit + 1]);

        return Cursor::page(array_map(fn ($r) => [
            'id' => (int) $r['id'],
            'type' => $r['type'],
            'payload' => Json::decodeObject($r['payload']),
            'createdAt' => Time::iso($r['created_at']),
            'read' => null !== $r['read_at'],
        ], $rows), $limit);
    }

    public function unread(int $userId): int
    {
        return (int) $this->db->fetchOne('select count(*) from notifications where user_id = ? and read_at is null', [$userId]);
    }

    public function markRead(int $userId, ?array $ids): void
    {
        if (null === $ids || [] === $ids) {
            $this->db->executeStatement('update notifications set read_at = now() where user_id = ? and read_at is null', [$userId]);

            return;
        }
        $this->db->executeStatement('update notifications set read_at = now() where user_id = ? and id in (?) and read_at is null',
            [$userId, array_map('intval', $ids)], [\Doctrine\DBAL\ParameterType::INTEGER, ArrayParameterType::INTEGER]);
    }
}
