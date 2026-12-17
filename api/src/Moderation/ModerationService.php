<?php

namespace App\Moderation;

use App\Community\Authors;
use App\Community\CommunityService;
use App\Discussions\DiscussionService;
use App\Events\ContentModerated;
use App\Identity\IdentityService;
use App\Quests\QuestService;
use App\Shared\ApiException;
use App\Shared\AuditLog;
use App\Shared\Time;
use Doctrine\DBAL\Connection;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/** Reports, content actions, evidence review and suspensions. */
final class ModerationService
{
    public const array TARGETS = ['POST', 'COMMENT', 'TOPIC', 'REPLY', 'USER'];
    public const array REASONS = ['SPAM', 'HARASSMENT', 'INAPPROPRIATE', 'MISINFORMATION', 'PRIVACY', 'CHEATING', 'OTHER'];
    public const int AUTO_HIDE_THRESHOLD = 3;

    public function __construct(
        private readonly Connection $db,
        private readonly CommunityService $community,
        private readonly DiscussionService $discussions,
        private readonly QuestService $quests,
        private readonly IdentityService $identity,
        private readonly Authors $authors,
        private readonly AuditLog $audit,
        private readonly EventDispatcherInterface $events,
    ) {
    }

    private function authorOf(string $type, int $id): ?int
    {
        return match ($type) {
            'POST', 'COMMENT' => $this->community->authorOf($type, $id),
            'TOPIC', 'REPLY' => $this->discussions->authorOf($type, $id),
            'USER' => $this->identity->summary($id)['id'] ?? null,
            default => null,
        };
    }

    private function excerpt(string $type, int $id): ?string
    {
        if ('USER' === $type) {
            $u = $this->identity->summary($id);

            return null === $u ? null : '@'.$u['username'].' ('.$u['displayName'].')';
        }

        return match ($type) {
            'POST', 'COMMENT' => $this->community->excerpt($type, $id),
            'TOPIC', 'REPLY' => $this->discussions->excerpt($type, $id),
            default => null,
        };
    }

    private function setStatus(string $type, int $id, string $status): void
    {
        match ($type) {
            'POST', 'COMMENT' => $this->community->setStatus($type, $id, $status),
            'TOPIC', 'REPLY' => $this->discussions->setStatus($type, $id, $status),
            default => throw ApiException::badRequest('bad_target', 'Users are suspended, not hidden'),
        };
    }

    public function report(int $reporterId, string $targetType, int $targetId, string $reason, ?string $details): void
    {
        if (!\in_array($targetType, self::TARGETS, true)) {
            throw ApiException::badRequest('bad_target', 'Unknown report target');
        }
        if (!\in_array($reason, self::REASONS, true)) {
            throw ApiException::badRequest('bad_reason', 'Unknown reason');
        }
        $author = $this->authorOf($targetType, $targetId) ?? throw ApiException::notFound('Content');
        if ($author === $reporterId) {
            throw ApiException::badRequest('self_report', 'You cannot report yourself');
        }
        $n = $this->db->executeStatement(
            'insert into reports (reporter_id, target_type, target_id, reason, details) values (?, ?, ?, ?, ?)
             on conflict (reporter_id, target_type, target_id) do nothing',
            [$reporterId, $targetType, $targetId, $reason, null === $details || '' === trim($details) ? null : trim($details)]);
        if (0 === $n || 'USER' === $targetType) {
            return;
        }
        $open = (int) $this->db->fetchOne("select count(*) from reports where target_type = ? and target_id = ? and status = 'OPEN'", [$targetType, $targetId]);
        if (self::AUTO_HIDE_THRESHOLD === $open) {
            // Hide pending review once several people independently flag something.
            $this->setStatus($targetType, $targetId, 'HIDDEN');
            $this->recordAction(null, $targetType, $targetId, 'AUTO_HIDE', $open.' reports');
        }
    }

    public function openReports(): array
    {
        $rows = $this->db->fetchAllAssociative(
            "select target_type, target_id, count(*)::int as report_count, string_agg(reason, ',') as reasons,
                    string_agg(details, ' | ') filter (where details is not null) as details, min(created_at) as first_reported_at
             from reports where status = 'OPEN' group by target_type, target_id
             order by count(*) desc, min(created_at) limit 100");
        $authorIds = [];
        foreach ($rows as $i => $r) {
            $rows[$i]['author'] = $this->authorOf($r['target_type'], (int) $r['target_id']);
            if (null !== $rows[$i]['author']) {
                $authorIds[] = $rows[$i]['author'];
            }
        }
        $authorMap = $this->authors->of($authorIds);

        return array_map(function ($r) use ($authorMap) {
            $reasons = array_count_values(explode(',', $r['reasons']));
            ksort($reasons);

            return [
                'targetType' => $r['target_type'],
                'targetId' => (int) $r['target_id'],
                'excerpt' => $this->excerpt($r['target_type'], (int) $r['target_id']),
                'author' => null === $r['author'] ? null : $authorMap[$r['author']],
                'reportCount' => (int) $r['report_count'],
                'reasons' => $reasons,
                'details' => null === $r['details'] ? [] : explode(' | ', $r['details']),
                'firstReportedAt' => Time::iso($r['first_reported_at']),
            ];
        }, $rows);
    }

    /** Applies a moderator decision to reported (or any) content and closes its open reports. */
    public function resolve(int $moderatorId, string $targetType, int $targetId, string $action, ?string $reason): void
    {
        $author = $this->authorOf($targetType, $targetId) ?? throw ApiException::notFound('Content');
        $reportStatus = 'RESOLVED';
        switch ($action) {
            case 'DISMISS':
                $reportStatus = 'DISMISSED';
                if ('USER' !== $targetType) {
                    $this->setStatus($targetType, $targetId, 'VISIBLE');
                }
                break;
            case 'HIDE': $this->setStatus($targetType, $targetId, 'HIDDEN');
                break;
            case 'REMOVE': $this->setStatus($targetType, $targetId, 'REMOVED');
                break;
            case 'RESTORE': $this->setStatus($targetType, $targetId, 'VISIBLE');
                break;
            case 'SUSPEND_USER': $this->identity->setStatus($author, 'SUSPENDED', $moderatorId, $reason);
                break;
            default: throw ApiException::badRequest('bad_action', 'Unknown action');
        }
        $this->db->executeStatement("update reports set status = ?, resolved_at = now() where target_type = ? and target_id = ? and status = 'OPEN'",
            [$reportStatus, $targetType, $targetId]);
        $this->recordAction($moderatorId, $targetType, $targetId, $action, $reason);
        if (\in_array($action, ['HIDE', 'REMOVE', 'RESTORE'], true)) {
            $this->events->dispatch(new ContentModerated($author, $targetType, $targetId, $action, $reason));
        }
    }

    public function setUserStatus(int $moderatorId, int $userId, bool $suspend, ?string $reason): void
    {
        $this->identity->setStatus($userId, $suspend ? 'SUSPENDED' : 'ACTIVE', $moderatorId, $reason);
        $this->recordAction($moderatorId, 'USER', $userId, $suspend ? 'SUSPEND' : 'UNSUSPEND', $reason);
    }

    public function pendingReviews(): array
    {
        return $this->quests->pendingReviews();
    }

    public function review(int $moderatorId, int $completionId, string $decision, ?string $notes): ?array
    {
        $result = null;
        match ($decision) {
            'APPROVE' => $result = $this->quests->approve($completionId),
            'REJECT' => $this->quests->reject($completionId, $notes),
            'REVERSE' => $this->quests->reverse($completionId, $moderatorId, $notes),
            default => throw ApiException::badRequest('bad_decision', 'Decision must be APPROVE, REJECT or REVERSE'),
        };
        $this->db->executeStatement('insert into challenge_reviews (completion_id, reviewer_id, decision, notes) values (?, ?, ?, ?)',
            [$completionId, $moderatorId, $decision, $notes]);
        $this->recordAction($moderatorId, 'COMPLETION', $completionId, $decision, $notes);

        return $result;
    }

    public function recentActions(): array
    {
        $rows = $this->db->fetchAllAssociative('select id, moderator_id, target_type, target_id, action, reason, created_at from moderation_actions order by id desc limit 100');
        $mods = $this->authors->of(array_map('intval', array_filter(array_column($rows, 'moderator_id'))));

        return array_map(fn ($r) => [
            'id' => (int) $r['id'],
            'moderator' => null === $r['moderator_id'] ? null : $mods[(int) $r['moderator_id']],
            'targetType' => $r['target_type'],
            'targetId' => (int) $r['target_id'],
            'action' => $r['action'],
            'reason' => $r['reason'],
            'createdAt' => Time::iso($r['created_at']),
        ], $rows);
    }

    private function recordAction(?int $moderatorId, string $targetType, int $targetId, string $action, ?string $reason): void
    {
        $this->db->executeStatement('insert into moderation_actions (moderator_id, target_type, target_id, action, reason) values (?, ?, ?, ?, ?)',
            [$moderatorId, $targetType, $targetId, $action, $reason]);
        $this->audit->record($moderatorId, 'moderation.'.strtolower($action), $targetType, $targetId, $reason);
    }
}
