<?php

namespace App\Discussions;

use App\Catalog\CatalogService;
use App\Community\Authors;
use App\Events\ReplyCreated;
use App\Events\UserDeleted;
use App\Identity\IdentityService;
use App\Progression\ProgressionService;
use App\Shared\ApiException;
use App\Shared\Cursor;
use App\Shared\Time;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/** Topic boards per ecological category, separate from progress posts. */
final class DiscussionService
{
    public const array KINDS = ['QUESTION', 'GUIDE', 'EXPERIENCE', 'LOCAL'];
    private const string TOPIC_COLS = 'id, category_id, author_id, kind, title, body, challenge_id, reply_count, last_activity_at, created_at';

    public function __construct(
        private readonly Connection $db,
        private readonly Authors $authors,
        private readonly CatalogService $catalog,
        private readonly IdentityService $identity,
        private readonly ProgressionService $progression,
        private readonly EventDispatcherInterface $events,
    ) {
    }

    public function topics(?int $viewerId, ?string $categorySlug, ?string $kind, int $before, int $limit): array
    {
        $hidden = $this->identity->hiddenUserIds($viewerId);
        $rows = $this->db->fetchAllAssociative(
            "select t.id, t.category_id, t.author_id, t.kind, t.title, t.body, t.challenge_id, t.reply_count, t.last_activity_at, t.created_at
             from discussion_topics t join users u on u.id = t.author_id
             where t.status = 'VISIBLE' and u.status = 'ACTIVE' and t.id < :before
               and t.author_id not in (:hidden)
               and (:cat = '' or t.category_id = (select id from categories where slug = :cat))
               and (:kind = '' or t.kind = :kind)
             order by t.id desc limit :limit",
            ['before' => $before, 'hidden' => [] === $hidden ? [-1] : $hidden, 'cat' => $categorySlug ?? '',
                'kind' => strtoupper($kind ?? ''), 'limit' => $limit + 1],
            ['hidden' => ArrayParameterType::INTEGER]);

        return Cursor::page($this->views($rows, $viewerId), $limit);
    }

    public function topic(int $id, ?int $viewerId): array
    {
        $row = $this->row($id);
        $hidden = array_flip($this->identity->hiddenUserIds($viewerId));
        if (null === $row || isset($hidden[(int) $row['author_id']])) {
            throw ApiException::notFound('Topic');
        }
        $replies = array_values(array_filter($this->db->fetchAllAssociative(
            "select r.id, r.parent_id, r.author_id, r.body, r.created_at from discussion_replies r join users u on u.id = r.author_id
             where r.topic_id = ? and r.status = 'VISIBLE' and u.status = 'ACTIVE' order by r.id limit 500", [$id]),
            fn ($r) => !isset($hidden[(int) $r['author_id']])));
        $authorMap = $this->authors->of(array_map(fn ($r) => (int) $r['author_id'], $replies));

        return [
            'topic' => $this->views([$row], $viewerId)[0],
            'replies' => array_map(fn ($r) => [
                'id' => (int) $r['id'],
                'topicId' => $id,
                'parentId' => null === $r['parent_id'] ? null : (int) $r['parent_id'],
                'author' => $authorMap[(int) $r['author_id']],
                'body' => $r['body'],
                'createdAt' => Time::iso($r['created_at']),
                'mine' => null !== $viewerId && $viewerId === (int) $r['author_id'],
            ], $replies),
        ];
    }

    public function create(int $userId, string $categorySlug, string $kind, string $title, string $body, ?int $challengeId): array
    {
        $category = $this->catalog->categoryBySlug($categorySlug);
        if (null === $category || !$category['active']) {
            throw ApiException::badRequest('bad_category', 'Unknown category');
        }
        if (!\in_array($kind, self::KINDS, true)) {
            throw ApiException::badRequest('bad_kind', 'Unknown topic type');
        }
        if (null !== $challengeId && 'PUBLISHED' !== $this->catalog->get($challengeId)['status']) {
            throw ApiException::badRequest('bad_challenge', 'Unknown challenge');
        }
        $id = (int) $this->db->fetchOne(
            'insert into discussion_topics (category_id, author_id, kind, title, body, challenge_id) values (?, ?, ?, ?, ?, ?) returning id',
            [$category['id'], $userId, $kind, trim($title), trim($body), $challengeId]);
        $this->progression->recordActivity($userId, ProgressionService::DISCUSSION_POSTED);

        return $this->views([$this->row($id)], $userId)[0];
    }

    public function reply(int $userId, int $topicId, string $body, ?int $parentId): array
    {
        $topic = $this->row($topicId);
        if (null === $topic || $this->identity->isBlockedEitherWay($userId, (int) $topic['author_id'])) {
            throw ApiException::notFound('Topic');
        }
        $parent = $parentId;
        $parentAuthor = null;
        if (null !== $parentId) {
            $p = $this->db->fetchAssociative("select topic_id, parent_id, author_id from discussion_replies where id = ? and status = 'VISIBLE'", [$parentId])
                ?: throw ApiException::notFound('Reply');
            if ((int) $p['topic_id'] !== $topicId) {
                throw ApiException::badRequest('bad_parent', 'That reply belongs to another topic');
            }
            $parent = null !== $p['parent_id'] ? (int) $p['parent_id'] : $parentId;
            $parentAuthor = (int) $p['author_id'];
        }
        $id = (int) $this->db->fetchOne('insert into discussion_replies (topic_id, parent_id, author_id, body) values (?, ?, ?, ?) returning id',
            [$topicId, $parent, $userId, trim($body)]);
        $this->db->executeStatement('update discussion_topics set reply_count = reply_count + 1, last_activity_at = now() where id = ?', [$topicId]);
        $this->progression->recordActivity($userId, ProgressionService::COMMENT_WRITTEN);
        $this->events->dispatch(new ReplyCreated($id, $topicId, (int) $topic['author_id'], $userId, $parentAuthor));

        return ['id' => $id, 'topicId' => $topicId, 'parentId' => $parent, 'author' => $this->authors->of([$userId])[$userId],
            'body' => trim($body), 'createdAt' => Time::now(), 'mine' => true];
    }

    public function deleteTopic(int $userId, int $topicId): void
    {
        if (0 === $this->db->executeStatement("update discussion_topics set status = 'REMOVED' where id = ? and author_id = ?", [$topicId, $userId])) {
            throw ApiException::notFound('Topic');
        }
    }

    public function deleteReply(int $userId, int $replyId): void
    {
        $topicId = $this->db->fetchOne("update discussion_replies set status = 'REMOVED' where id = ? and author_id = ? returning topic_id", [$replyId, $userId]);
        if (false === $topicId) {
            throw ApiException::notFound('Reply');
        }
        $this->recount((int) $topicId);
    }

    private function recount(int $topicId): void
    {
        $this->db->executeStatement(
            "update discussion_topics set reply_count = (select count(*) from discussion_replies where topic_id = ? and status = 'VISIBLE') where id = ?",
            [$topicId, $topicId]);
    }

    // ---- moderation hooks ---------------------------------------------------------------------

    public function authorOf(string $targetType, int $id): ?int
    {
        $author = $this->db->fetchOne('select author_id from '.('TOPIC' === $targetType ? 'discussion_topics' : 'discussion_replies').' where id = ?', [$id]);

        return false === $author ? null : (int) $author;
    }

    public function excerpt(string $targetType, int $id): ?string
    {
        $text = $this->db->fetchOne('TOPIC' === $targetType
            ? "select left(title || ': ' || body, 280) from discussion_topics where id = ?"
            : 'select left(body, 280) from discussion_replies where id = ?', [$id]);

        return false === $text ? null : $text;
    }

    public function setStatus(string $targetType, int $id, string $status): void
    {
        if ('TOPIC' === $targetType) {
            $this->db->executeStatement('update discussion_topics set status = ? where id = ?', [$status, $id]);

            return;
        }
        $topicId = $this->db->fetchOne('update discussion_replies set status = ? where id = ? returning topic_id', [$status, $id]);
        if (false !== $topicId) {
            $this->recount((int) $topicId);
        }
    }

    #[AsEventListener]
    public function onUserDeleted(UserDeleted $e): void
    {
        $this->db->executeStatement("update discussion_topics set status = 'REMOVED' where author_id = ?", [$e->userId]);
        foreach (array_unique($this->db->fetchFirstColumn("update discussion_replies set status = 'REMOVED' where author_id = ? returning topic_id", [$e->userId])) as $t) {
            $this->recount((int) $t);
        }
    }

    private function row(int $id): ?array
    {
        return $this->db->fetchAssociative('select '.self::TOPIC_COLS." from discussion_topics where id = ? and status = 'VISIBLE'", [$id]) ?: null;
    }

    private function views(array $rows, ?int $viewerId): array
    {
        $authorMap = $this->authors->of(array_map(fn ($r) => (int) $r['author_id'], $rows));
        $cats = $this->authors->categories();
        $briefs = $this->catalog->briefs(array_map('intval', array_filter(array_column($rows, 'challenge_id'))));

        return array_map(fn ($r) => [
            'id' => (int) $r['id'],
            'category' => $cats[(int) $r['category_id']] ?? null,
            'author' => $authorMap[(int) $r['author_id']],
            'kind' => $r['kind'],
            'title' => $r['title'],
            'body' => $r['body'],
            'challenge' => null === $r['challenge_id'] ? null : ($briefs[(int) $r['challenge_id']] ?? null),
            'replyCount' => (int) $r['reply_count'],
            'lastActivityAt' => Time::iso($r['last_activity_at']),
            'createdAt' => Time::iso($r['created_at']),
            'mine' => null !== $viewerId && $viewerId === (int) $r['author_id'],
        ], $rows);
    }
}
