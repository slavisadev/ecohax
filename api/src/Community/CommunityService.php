<?php

namespace App\Community;

use App\Billing\BillingService;
use App\Catalog\CatalogService;
use App\Events\CommentCreated;
use App\Events\Followed;
use App\Events\Reacted;
use App\Events\UserDeleted;
use App\Identity\IdentityService;
use App\Media\MediaService;
use App\Progression\ProgressionService;
use App\Quests\QuestService;
use App\Shared\ApiException;
use App\Shared\Cursor;
use App\Shared\Time;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/** Posts wrap completed real-world actions; nothing here grants XP. */
final class CommunityService
{
    public const array REACTIONS = ['LIKE', 'INSPIRED', 'CHEER'];

    public function __construct(
        private readonly Connection $db,
        private readonly Authors $authors,
        private readonly IdentityService $identity,
        private readonly QuestService $quests,
        private readonly MediaService $media,
        private readonly CatalogService $catalog,
        private readonly ProgressionService $progression,
        private readonly EventDispatcherInterface $events,
        private readonly BillingService $billing,
    ) {
    }

    // ---- posts --------------------------------------------------------------------------------

    public function createPost(int $userId, ?int $completionId, ?int $journalId, ?int $categoryId, ?string $body, ?array $mediaIds, ?string $visibility): array
    {
        $vis = $visibility ?? 'PUBLIC';
        if ('PUBLIC' !== $vis && 'FOLLOWERS' !== $vis) {
            throw ApiException::badRequest('bad_visibility', 'Visibility must be PUBLIC or FOLLOWERS');
        }
        $challengeId = null;
        $xp = null;
        $category = $categoryId;
        if (null !== $completionId) {
            $info = $this->quests->completionInfo($completionId);
            if ($info['userId'] !== $userId) {
                throw ApiException::notFound('Completion');
            }
            if ('APPROVED' !== $info['status']) {
                throw ApiException::unprocessable('not_approved', 'You can share a completion once it is approved');
            }
            if ($this->db->fetchOne('select exists(select 1 from posts where completion_id = ?)', [$completionId])) {
                throw ApiException::conflict('already_shared', 'You already shared this completion');
            }
            $challengeId = $info['challengeId'];
            $xp = $info['xpReward'];
            $category = $info['categoryId'];
        }
        if (null !== $journalId) {
            $owner = $this->db->fetchOne('select owner_id from journals where id = ?', [$journalId]);
            if (false === $owner || (int) $owner !== $userId) {
                throw ApiException::notFound('Journal');
            }
        }
        if (null !== $category && !isset($this->catalog->categoriesById()[$category])) {
            throw ApiException::badRequest('bad_category', 'Unknown category');
        }
        $photos = $this->media->requireReadyOwned($userId, $mediaIds);
        if (null === $completionId && null === $journalId && (null === $body || '' === trim($body))) {
            throw ApiException::badRequest('empty_post', 'Write something or attach a completion');
        }
        $postId = (int) $this->db->fetchOne(
            'insert into posts (author_id, completion_id, challenge_id, category_id, journal_id, xp_earned, body, visibility)
             values (?, ?, ?, ?, ?, ?, ?, ?) returning id',
            [$userId, $completionId, $challengeId, $category, $journalId, $xp, trim($body ?? ''), $vis]);
        foreach ($photos as $i => $photo) {
            // Private evidence is never exposed directly: sharing makes a separate public copy.
            $this->db->executeStatement('insert into post_media (post_id, media_id, position) values (?, ?, ?)',
                [$postId, $this->media->publicCopy($userId, $photo), $i]);
        }
        $this->progression->recordActivity($userId, ProgressionService::POST_SHARED);

        return $this->post($postId, $userId);
    }

    public function deletePost(int $userId, int $postId): void
    {
        if (0 === $this->db->executeStatement("update posts set status = 'REMOVED' where id = ? and author_id = ?", [$postId, $userId])) {
            throw ApiException::notFound('Post');
        }
    }

    public function post(int $postId, ?int $viewerId): array
    {
        $rows = $this->visiblePosts($viewerId, 'p.id = :id', ['id' => $postId], Cursor::NO_CURSOR, 1);

        return [] === $rows ? throw ApiException::notFound('Post') : $this->toViews($rows, $viewerId)[0];
    }

    public function feed(?int $viewerId, string $scope, ?string $categorySlug, int $before, int $limit): array
    {
        $where = 'true';
        $params = [];
        if ('following' === $scope) {
            if (null === $viewerId) {
                return ['items' => [], 'nextCursor' => null];
            }
            $where .= ' and (p.author_id = :viewer or p.author_id in (select followed_id from follows where follower_id = :viewer))';
        }
        if (null !== $categorySlug && '' !== trim($categorySlug)) {
            $where .= ' and p.category_id = (select id from categories where slug = :cat)';
            $params['cat'] = $categorySlug;
        }

        return Cursor::page($this->toViews($this->visiblePosts($viewerId, $where, $params, $before, $limit + 1), $viewerId), $limit);
    }

    public function userPosts(string $username, ?int $viewerId, int $before, int $limit): array
    {
        $user = $this->identity->requireByUsername($username);

        return Cursor::page($this->toViews($this->visiblePosts($viewerId, 'p.author_id = :author', ['author' => $user['id']], $before, $limit + 1), $viewerId), $limit);
    }

    /**
     * Single source of truth for post visibility: visible status, PUBLIC or own or followed-for-FOLLOWERS,
     * author account active, and no block in either direction.
     */
    private function visiblePosts(?int $viewerId, string $extraWhere, array $extraParams, int $before, int $limit): array
    {
        $hidden = $this->identity->hiddenUserIds($viewerId);
        $params = $extraParams + ['viewer' => $viewerId ?? -1, 'before' => $before, 'limit' => $limit, 'hidden' => [] === $hidden ? [-1] : $hidden];

        return $this->db->fetchAllAssociative(
            "select p.id, p.author_id, p.completion_id, p.challenge_id, p.category_id, p.journal_id, p.xp_earned,
                    p.body, p.visibility, p.status, p.comment_count, p.reaction_count, p.created_at
             from posts p join users u on u.id = p.author_id
             where p.status = 'VISIBLE' and u.status = 'ACTIVE' and p.id < :before
               and p.author_id not in (:hidden)
               and (p.visibility = 'PUBLIC' or p.author_id = :viewer
                    or exists (select 1 from follows f where f.follower_id = :viewer and f.followed_id = p.author_id))
               and $extraWhere order by p.id desc limit :limit",
            $params, ['hidden' => ArrayParameterType::INTEGER]);
    }

    private function toViews(array $rows, ?int $viewerId): array
    {
        if ([] === $rows) {
            return [];
        }
        $postIds = array_map(fn ($r) => (int) $r['id'], $rows);
        $authorMap = $this->authors->of(array_map(fn ($r) => (int) $r['author_id'], $rows));
        $cats = $this->authors->categories();
        $briefs = $this->catalog->briefs(array_map('intval', array_filter(array_column($rows, 'challenge_id'))));
        $mediaIds = [];
        foreach ($this->db->fetchAllAssociative('select post_id, media_id from post_media where post_id in (?) order by position', [$postIds], [ArrayParameterType::INTEGER]) as $m) {
            $mediaIds[(int) $m['post_id']][] = (int) $m['media_id'];
        }
        $mediaViews = $this->media->views(array_merge([], ...array_values($mediaIds)));
        $mine = [];
        if (null !== $viewerId) {
            $mine = array_column($this->db->fetchAllAssociative(
                "select target_id, reaction_type from reactions where user_id = ? and target_type = 'POST' and target_id in (?)",
                [$viewerId, $postIds], [\Doctrine\DBAL\ParameterType::INTEGER, ArrayParameterType::INTEGER]), 'reaction_type', 'target_id');
        }
        $journals = [];
        $journalIds = array_values(array_unique(array_map('intval', array_filter(array_column($rows, 'journal_id')))));
        if ([] !== $journalIds) {
            foreach ($this->db->fetchAllAssociative('select id, title from journals where id in (?)', [$journalIds], [ArrayParameterType::INTEGER]) as $j) {
                $journals[(int) $j['id']] = ['id' => (int) $j['id'], 'title' => $j['title']];
            }
        }

        return array_map(fn ($r) => [
            'id' => (int) $r['id'],
            'author' => $authorMap[(int) $r['author_id']],
            'body' => $r['body'],
            'visibility' => $r['visibility'],
            'status' => $r['status'],
            'category' => null === $r['category_id'] ? null : ($cats[(int) $r['category_id']] ?? null),
            'challenge' => null === $r['challenge_id'] ? null : ($briefs[(int) $r['challenge_id']] ?? null),
            'xpEarned' => null === $r['xp_earned'] ? null : (int) $r['xp_earned'],
            'journal' => null === $r['journal_id'] ? null : ($journals[(int) $r['journal_id']] ?? null),
            'media' => array_values(array_filter(array_map(fn ($id) => $mediaViews[$id] ?? null, $mediaIds[(int) $r['id']] ?? []))),
            'commentCount' => (int) $r['comment_count'],
            'reactionCount' => (int) $r['reaction_count'],
            'myReaction' => $mine[$r['id']] ?? null,
            'createdAt' => Time::iso($r['created_at']),
            'mine' => null !== $viewerId && $viewerId === (int) $r['author_id'],
        ], $rows);
    }

    // ---- comments -----------------------------------------------------------------------------

    public function comments(int $postId, ?int $viewerId): array
    {
        $this->post($postId, $viewerId);
        $hidden = array_flip($this->identity->hiddenUserIds($viewerId));
        $rows = array_values(array_filter($this->db->fetchAllAssociative(
            "select c.id, c.parent_id, c.author_id, c.body, c.created_at from comments c join users u on u.id = c.author_id
             where c.post_id = ? and c.status = 'VISIBLE' and u.status = 'ACTIVE' order by c.id limit 500", [$postId]),
            fn ($r) => !isset($hidden[(int) $r['author_id']])));
        $authorMap = $this->authors->of(array_map(fn ($r) => (int) $r['author_id'], $rows));

        return array_map(fn ($r) => [
            'id' => (int) $r['id'],
            'postId' => $postId,
            'parentId' => null === $r['parent_id'] ? null : (int) $r['parent_id'],
            'author' => $authorMap[(int) $r['author_id']],
            'body' => $r['body'],
            'createdAt' => Time::iso($r['created_at']),
            'mine' => null !== $viewerId && $viewerId === (int) $r['author_id'],
        ], $rows);
    }

    public function addComment(int $userId, int $postId, string $body, ?int $parentId): array
    {
        $post = $this->post($postId, $userId);
        $postAuthor = $post['author']['id'];
        if ($this->identity->isBlockedEitherWay($userId, $postAuthor)) {
            throw ApiException::notFound('Post');
        }
        $parentAuthor = null;
        $parent = $parentId;
        if (null !== $parentId) {
            $p = $this->db->fetchAssociative("select post_id, parent_id, author_id from comments where id = ? and status = 'VISIBLE'", [$parentId])
                ?: throw ApiException::notFound('Comment');
            if ((int) $p['post_id'] !== $postId) {
                throw ApiException::badRequest('bad_parent', 'That reply belongs to another post');
            }
            // Threads are one level deep: replying to a reply attaches to the same thread.
            $parent = null !== $p['parent_id'] ? (int) $p['parent_id'] : $parentId;
            $parentAuthor = (int) $p['author_id'];
        }
        $id = (int) $this->db->fetchOne('insert into comments (post_id, parent_id, author_id, body) values (?, ?, ?, ?) returning id',
            [$postId, $parent, $userId, trim($body)]);
        $this->db->executeStatement('update posts set comment_count = comment_count + 1 where id = ?', [$postId]);
        $this->progression->recordActivity($userId, ProgressionService::COMMENT_WRITTEN);
        $this->events->dispatch(new CommentCreated($id, $postId, $postAuthor, $userId, $parentAuthor));

        return ['id' => $id, 'postId' => $postId, 'parentId' => $parent, 'author' => $this->authors->of([$userId])[$userId],
            'body' => trim($body), 'createdAt' => Time::now(), 'mine' => true];
    }

    public function deleteComment(int $userId, int $commentId): void
    {
        $postId = $this->db->fetchOne("update comments set status = 'REMOVED' where id = ? and author_id = ? and status = 'VISIBLE' returning post_id",
            [$commentId, $userId]);
        if (false === $postId) {
            throw ApiException::notFound('Comment');
        }
        $this->recountComments((int) $postId);
    }

    private function recountComments(int $postId): void
    {
        $this->db->executeStatement("update posts set comment_count = (select count(*) from comments where post_id = ? and status = 'VISIBLE') where id = ?",
            [$postId, $postId]);
    }

    // ---- reactions ----------------------------------------------------------------------------

    public function react(int $userId, int $postId, string $type): array
    {
        if (!\in_array($type, self::REACTIONS, true)) {
            throw ApiException::badRequest('bad_reaction', 'Unknown reaction');
        }
        $post = $this->post($postId, $userId);
        $inserted = (int) $this->db->fetchOne(
            "insert into reactions (user_id, target_type, target_id, reaction_type) values (?, 'POST', ?, ?)
             on conflict (user_id, target_type, target_id) do update set reaction_type = excluded.reaction_type
             returning (xmax = 0)::int", [$userId, $postId, $type]);
        $this->recountReactions($postId);
        if (1 === $inserted && $post['author']['id'] !== $userId) {
            $this->events->dispatch(new Reacted($postId, $post['author']['id'], $userId, $type));
        }

        return $this->post($postId, $userId);
    }

    public function unreact(int $userId, int $postId): array
    {
        $this->db->executeStatement("delete from reactions where user_id = ? and target_type = 'POST' and target_id = ?", [$userId, $postId]);
        $this->recountReactions($postId);

        return $this->post($postId, $userId);
    }

    private function recountReactions(int $postId): void
    {
        $this->db->executeStatement("update posts set reaction_count = (select count(*) from reactions where target_type = 'POST' and target_id = ?) where id = ?",
            [$postId, $postId]);
    }

    // ---- follows ------------------------------------------------------------------------------

    public function follow(int $userId, string $username): void
    {
        $target = $this->identity->requireByUsername($username);
        if ($target['id'] === $userId) {
            throw ApiException::badRequest('self_follow', 'You cannot follow yourself');
        }
        if ($this->identity->isBlockedEitherWay($userId, $target['id'])) {
            throw ApiException::notFound('User');
        }
        if ($this->db->executeStatement('insert into follows (follower_id, followed_id) values (?, ?) on conflict do nothing', [$userId, $target['id']]) > 0) {
            $this->events->dispatch(new Followed($userId, $target['id']));
        }
    }

    public function unfollow(int $userId, string $username): void
    {
        $target = $this->identity->findByUsername($username);
        if (null !== $target) {
            $this->db->executeStatement('delete from follows where follower_id = ? and followed_id = ?', [$userId, $target['id']]);
        }
    }

    public function follows(string $username, bool $followers): array
    {
        $user = $this->identity->requireByUsername($username);
        $ids = array_map('intval', $this->db->fetchFirstColumn($followers
            ? 'select follower_id from follows where followed_id = ? order by created_at desc limit 200'
            : 'select followed_id from follows where follower_id = ? order by created_at desc limit 200', [$user['id']]));
        $map = $this->authors->of($ids);

        return array_map(fn ($id) => $map[$id], $ids);
    }

    // ---- journals -----------------------------------------------------------------------------

    public function createJournal(int $userId, string $title, ?string $description, ?int $categoryId): array
    {
        $id = (int) $this->db->fetchOne('insert into journals (owner_id, category_id, title, description) values (?, ?, ?, ?) returning id',
            [$userId, $categoryId, trim($title), trim($description ?? '')]);

        return $this->journals('j.id = ?', $id)[0];
    }

    public function journalsOf(int $ownerId): array
    {
        return $this->journals('j.owner_id = ?', $ownerId);
    }

    public function journal(int $id): array
    {
        return $this->journals('j.id = ?', $id)[0] ?? throw ApiException::notFound('Journal');
    }

    public function journalPosts(int $journalId, ?int $viewerId, int $before, int $limit): array
    {
        $this->journal($journalId);

        return Cursor::page($this->toViews($this->visiblePosts($viewerId, 'p.journal_id = :j', ['j' => $journalId], $before, $limit + 1), $viewerId), $limit);
    }

    private function journals(string $where, int $param): array
    {
        $rows = $this->db->fetchAllAssociative(
            "select j.id, j.owner_id, j.category_id, j.title, j.description, j.created_at,
               (select count(*) from posts p where p.journal_id = j.id and p.status = 'VISIBLE')::int as post_count
             from journals j join users u on u.id = j.owner_id where u.status = 'ACTIVE' and $where order by j.id desc", [$param]);
        $authorMap = $this->authors->of(array_map(fn ($r) => (int) $r['owner_id'], $rows));
        $cats = $this->authors->categories();

        return array_map(fn ($r) => [
            'id' => (int) $r['id'],
            'owner' => $authorMap[(int) $r['owner_id']],
            'title' => $r['title'],
            'description' => $r['description'],
            'category' => null === $r['category_id'] ? null : ($cats[(int) $r['category_id']] ?? null),
            'createdAt' => Time::iso($r['created_at']),
            'postCount' => (int) $r['post_count'],
        ], $rows);
    }

    // ---- public profile -----------------------------------------------------------------------

    public function profile(string $username, ?int $viewerId): array
    {
        $user = $this->identity->requireByUsername($username);
        $uid = $user['id'];
        $blockedByMe = null !== $viewerId && (bool) $this->db->fetchOne('select exists(select 1 from user_blocks where blocker_id = ? and blocked_id = ?)', [$viewerId, $uid]);
        if (null !== $viewerId && !$blockedByMe && \in_array($uid, $this->identity->hiddenUserIds($viewerId), true)) {
            throw ApiException::notFound('User');
        }
        $isMe = $viewerId === $uid;
        $following = null !== $viewerId && (bool) $this->db->fetchOne('select exists(select 1 from follows where follower_id = ? and followed_id = ?)', [$viewerId, $uid]);
        // Private profiles show their name and character but keep progress for followers only.
        $restricted = 'PRIVATE' === $user['profileVisibility'] && !$isMe && !$following;
        $bio = $this->db->fetchOne('select bio from user_profiles where user_id = ?', [$uid]);

        return [
            'user' => $this->authors->of([$uid])[$uid],
            'bio' => $restricted || false === $bio ? null : $bio,
            'restricted' => $restricted,
            'premium' => $this->billing->isPremium($uid),
            'progression' => $restricted ? null : $this->progression->view($uid),
            'showcase' => $this->progression->showcase($uid),
            'followers' => (int) $this->db->fetchOne('select count(*) from follows where followed_id = ?', [$uid]),
            'following' => (int) $this->db->fetchOne('select count(*) from follows where follower_id = ?', [$uid]),
            'posts' => (int) $this->db->fetchOne("select count(*) from posts where author_id = ? and status = 'VISIBLE' and visibility = 'PUBLIC'", [$uid]),
            'isFollowing' => $following,
            'blockedByMe' => $blockedByMe,
            'isMe' => $isMe,
        ];
    }

    // ---- moderation hooks ---------------------------------------------------------------------

    public function authorOf(string $targetType, int $id): ?int
    {
        $author = $this->db->fetchOne('select author_id from '.('POST' === $targetType ? 'posts' : 'comments').' where id = ?', [$id]);

        return false === $author ? null : (int) $author;
    }

    public function setStatus(string $targetType, int $id, string $status): void
    {
        if ('POST' === $targetType) {
            $this->db->executeStatement('update posts set status = ? where id = ?', [$status, $id]);
            if ('REMOVED' === $status) {
                foreach ($this->db->fetchFirstColumn('select media_id from post_media where post_id = ?', [$id]) as $m) {
                    $this->media->remove((int) $m);
                }
            }

            return;
        }
        $postId = $this->db->fetchOne('update comments set status = ? where id = ? returning post_id', [$status, $id]);
        if (false !== $postId) {
            $this->recountComments((int) $postId);
        }
    }

    /** Snippet shown to moderators next to a report. */
    public function excerpt(string $targetType, int $id): ?string
    {
        $text = $this->db->fetchOne('select left(body, 280) from '.('POST' === $targetType ? 'posts' : 'comments').' where id = ?', [$id]);

        return false === $text ? null : $text;
    }

    #[AsEventListener]
    public function onUserDeleted(UserDeleted $e): void
    {
        $this->db->executeStatement("update posts set status = 'REMOVED' where author_id = ?", [$e->userId]);
        foreach (array_unique($this->db->fetchFirstColumn("update comments set status = 'REMOVED' where author_id = ? returning post_id", [$e->userId])) as $postId) {
            $this->recountComments((int) $postId);
        }
        $this->db->executeStatement('delete from follows where follower_id = :u or followed_id = :u', ['u' => $e->userId]);
        foreach (array_unique($this->db->fetchFirstColumn('delete from reactions where user_id = ? returning target_id', [$e->userId])) as $postId) {
            $this->recountReactions((int) $postId);
        }
    }
}
