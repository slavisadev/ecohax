<?php

namespace App\Quests;

use App\Catalog\CatalogService;
use App\Events\CompletionApproved;
use App\Events\CompletionRejected;
use App\Events\CompletionReversed;
use App\Identity\IdentityService;
use App\Media\MediaService;
use App\Progression\ProgressionService;
use App\Shared\ApiException;
use App\Shared\Cursor;
use App\Shared\Time;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * The challenge lifecycle from start to approved completion. All eligibility rules are enforced here,
 * server-side, before any XP is awarded.
 */
final class QuestService
{
    public const int MAX_ACTIVE = 30;
    public const int LOG_WINDOW_DAYS = 6;
    private const string MILESTONE_START = '2000-01-01';
    private const string UC_COLS = 'id, user_id, challenge_id, status, started_at';
    private const string COMPLETION_COLS = 'id, user_challenge_id, user_id, challenge_id, challenge_version, period_key, status, xp_reward, note, streak, submitted_at, approved_at';

    public function __construct(
        private readonly Connection $db,
        private readonly CatalogService $catalog,
        private readonly ProgressionService $progression,
        private readonly MediaService $media,
        private readonly IdentityService $identity,
        private readonly EventDispatcherInterface $events,
    ) {
    }

    public function today(int $userId): \DateTimeImmutable
    {
        return Time::today($this->identity->zoneOf($userId));
    }

    // ---- starting -------------------------------------------------------------------------------

    /** @return array{0: bool, 1: string|null} */
    public function eligibility(int $userId, array $def, ?int $level = null): array
    {
        if ('PUBLISHED' !== $def['status']) {
            return [false, 'This challenge is not available'];
        }
        $level ??= $this->progression->overallLevel($userId);
        if ($level < $def['minLevel']) {
            return [false, 'Reach level '.$def['minLevel'].' to unlock this quest'];
        }
        foreach ($def['prerequisiteIds'] as $prereq) {
            if (!$this->db->fetchOne("select exists(select 1 from challenge_completions where user_id = ? and challenge_id = ? and status = 'APPROVED')", [$userId, $prereq])) {
                return [false, 'Complete "'.$this->catalog->get($prereq)['title'].'" first'];
            }
        }

        return [true, null];
    }

    public function start(int $userId, int $challengeId): array
    {
        $def = $this->catalog->get($challengeId);
        $existing = $this->uc($userId, $challengeId);
        if (null !== $existing && 'ACTIVE' === $existing['status']) {
            return $this->view($existing, $def);
        }
        if (null !== $existing && 'COMPLETED' === $existing['status']) {
            throw ApiException::conflict('already_completed', 'You already completed this quest');
        }
        [$ok, $reason] = $this->eligibility($userId, $def);
        if (!$ok) {
            throw ApiException::unprocessable('not_eligible', $reason);
        }
        if ((int) $this->db->fetchOne("select count(*) from user_challenges where user_id = ? and status = 'ACTIVE'", [$userId]) >= self::MAX_ACTIVE) {
            throw ApiException::unprocessable('too_many_active', 'You can track up to '.self::MAX_ACTIVE.' quests at once');
        }
        if (null !== $existing) {
            $this->db->executeStatement("update user_challenges set status = 'ACTIVE' where id = ?", [$existing['id']]);
        } else {
            $this->db->executeStatement('insert into user_challenges (user_id, challenge_id) values (?, ?)', [$userId, $challengeId]);
        }

        return $this->view($this->uc($userId, $challengeId), $def);
    }

    public function abandon(int $userId, int $challengeId): void
    {
        $uc = $this->requireUc($userId, $challengeId);
        if ('ACTIVE' === $uc['status']) {
            $this->db->executeStatement("update user_challenges set status = 'ABANDONED' where id = ?", [$uc['id']]);
        }
    }

    // ---- tracking -------------------------------------------------------------------------------

    public function log(int $userId, int $challengeId, ?string $date, int $value): array
    {
        $uc = $this->requireActive($userId, $challengeId);
        $def = $this->catalog->get($challengeId);
        if ('WEEKLY' !== $def['type'] && 'MILESTONE' !== $def['type']) {
            throw ApiException::badRequest('not_trackable', 'This quest is completed directly, not logged by day');
        }
        $today = $this->today($userId);
        $day = null === $date ? $today : self::parseDate($date);
        if ($day > $today || $day < $today->modify('-'.self::LOG_WINDOW_DAYS.' days')) {
            throw ApiException::unprocessable('bad_date', 'You can log today or up to '.self::LOG_WINDOW_DAYS.' days back');
        }
        if ($value < 1 || $value > 50) {
            throw ApiException::badRequest('bad_value', 'Value must be between 1 and 50');
        }
        $this->db->executeStatement(
            'insert into user_habit_logs (user_challenge_id, activity_date, value) values (?, ?, ?)
             on conflict (user_challenge_id, activity_date) do update set value = excluded.value',
            [$uc['id'], $day->format('Y-m-d'), $value]);

        return $this->view($uc, $def);
    }

    public function unlog(int $userId, int $challengeId, string $date): array
    {
        $uc = $this->requireActive($userId, $challengeId);
        $this->db->executeStatement('delete from user_habit_logs where user_challenge_id = ? and activity_date = ?',
            [$uc['id'], self::parseDate($date)->format('Y-m-d')]);

        return $this->view($uc, $this->catalog->get($challengeId));
    }

    public function setStep(int $userId, int $challengeId, int $stepId, bool $done): array
    {
        $uc = $this->requireActive($userId, $challengeId);
        $def = $this->catalog->get($challengeId);
        if (!\in_array($stepId, array_column($def['steps'], 'id'), true)) {
            throw ApiException::notFound('Step');
        }
        $this->db->executeStatement($done
            ? 'insert into user_step_progress (user_challenge_id, step_id) values (?, ?) on conflict do nothing'
            : 'delete from user_step_progress where user_challenge_id = ? and step_id = ?', [$uc['id'], $stepId]);

        return $this->view($uc, $def);
    }

    // ---- completing -----------------------------------------------------------------------------

    public function submit(int $userId, int $challengeId, ?string $note, ?array $mediaIds, ?array $quizAnswers, ?string $idempotencyKey): array
    {
        $key = null === $idempotencyKey || '' === trim($idempotencyKey) ? null : $idempotencyKey;
        if (null !== $key) {
            $replay = $this->db->fetchOne('select id from challenge_completions where user_id = ? and idempotency_key = ?', [$userId, $key]);
            if (false !== $replay) {
                return $this->completionView((int) $replay, null);
            }
        }
        // Lock the quest row so concurrent submissions for the same quest are serialised.
        $uc = $this->db->fetchAssociative('select '.self::UC_COLS.' from user_challenges where user_id = ? and challenge_id = ? for update', [$userId, $challengeId])
            ?: throw ApiException::conflict('not_started', 'Start this quest first');
        if ('ACTIVE' !== $uc['status']) {
            throw ApiException::conflict('not_active', 'This quest is not active');
        }
        $def = $this->catalog->get($challengeId);
        if ('PUBLISHED' !== $def['status']) {
            throw ApiException::unprocessable('unavailable', 'This challenge is no longer available');
        }
        $today = $this->today($userId);
        $periodKey = Periods::key($def['type'], $today);
        $existing = $this->completionFor((int) $uc['id'], $periodKey);
        if (null !== $existing && 'REJECTED' !== $existing['status']) {
            throw ApiException::conflict('already_submitted', CatalogService::isRepeatable($def)
                ? 'Already completed for this period. Come back '.('DAILY' === $def['type'] ? 'tomorrow' : 'next week').'!'
                : 'You already submitted this quest');
        }
        $this->checkRequirements((int) $uc['id'], $def, $today, $quizAnswers);

        $photos = $this->media->requireReadyOwned($userId, $mediaIds);
        $needsReview = 'EVIDENCE_REQUIRED' === $def['verificationPolicy'];
        if ($needsReview && [] === $photos) {
            throw ApiException::unprocessable('evidence_required', 'This milestone needs a photo as evidence');
        }
        $streak = $this->streakFor((int) $uc['id'], $def['type'], $today);
        $status = $needsReview ? 'PENDING_REVIEW' : 'APPROVED';
        $cleanNote = null === $note || '' === trim($note) ? null : trim($note);

        if (null !== $existing) {
            // Resubmission after a rejection reuses the period's row.
            $this->db->executeStatement(
                'update challenge_completions set status = ?, xp_reward = ?, challenge_version = ?, note = ?,
                   idempotency_key = ?, streak = ?, submitted_at = now(), approved_at = null where id = ?',
                [$status, $def['xpReward'], $def['version'], $cleanNote, $key, $streak, $existing['id']]);
            $this->db->executeStatement('delete from completion_evidence where completion_id = ?', [$existing['id']]);
            $completionId = (int) $existing['id'];
        } else {
            $completionId = (int) $this->db->fetchOne(
                'insert into challenge_completions (user_challenge_id, user_id, challenge_id, challenge_version, period_key, status, xp_reward, note, idempotency_key, streak)
                 values (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) returning id',
                [$uc['id'], $userId, $challengeId, $def['version'], $periodKey, $status, $def['xpReward'], $cleanNote, $key, $streak]);
        }
        foreach ($photos as $m) {
            $this->db->executeStatement('insert into completion_evidence (completion_id, media_id) values (?, ?)', [$completionId, $m]);
        }
        $award = $needsReview ? null : $this->approveLocked($completionId, false);

        return $this->completionView($completionId, $award);
    }

    private function checkRequirements(int $ucId, array $def, \DateTimeImmutable $today, ?array $quizAnswers): void
    {
        $unit = $def['unit'] ?? 'times';
        switch ($def['type']) {
            case 'WEEKLY':
                $done = $this->sumLogs($ucId, Periods::weekStart($today), $today);
                if ($done < $def['targetCount']) {
                    throw ApiException::unprocessable('threshold_not_met', "Log {$def['targetCount']} $unit this week first ($done so far)");
                }
                break;
            case 'MILESTONE':
                $done = $this->sumLogs($ucId, new \DateTimeImmutable(self::MILESTONE_START), $today);
                if ($done < $def['targetCount']) {
                    throw ApiException::unprocessable('threshold_not_met', "Reach {$def['targetCount']} $unit first ($done so far)");
                }
                break;
            case 'PROJECT':
                if ([] !== array_diff(array_column($def['steps'], 'id'), $this->stepsDone($ucId))) {
                    throw ApiException::unprocessable('steps_incomplete', 'Finish every step of the project first');
                }
                break;
            case 'LEARNING':
                $quiz = $def['quiz'] ?? [];
                if (null === $quizAnswers || \count($quizAnswers) !== \count($quiz)) {
                    throw ApiException::unprocessable('quiz_incomplete', 'Answer every question');
                }
                foreach (array_values($quiz) as $i => $q) {
                    if (!is_numeric($quizAnswers[$i] ?? null) || (int) $quizAnswers[$i] !== $q['answer']) {
                        throw ApiException::unprocessable('quiz_wrong', 'Not quite. Review the lesson and try again');
                    }
                }
                break;
        }
    }

    /** Consecutive approved periods ending with the one being submitted. */
    private function streakFor(int $ucId, string $type, \DateTimeImmutable $today): int
    {
        $prev = Periods::previousKey($type, $today);
        if (null === $prev) {
            return 0;
        }
        $previous = $this->completionFor($ucId, $prev);

        return null !== $previous && 'APPROVED' === $previous['status'] ? (int) $previous['streak'] + 1 : 1;
    }

    /** Approval shared by self-approval and moderator review. */
    private function approveLocked(int $completionId, bool $reviewed): array
    {
        $c = $this->lockCompletion($completionId);
        $def = $this->catalog->get((int) $c['challenge_id']);
        $this->db->executeStatement("update challenge_completions set status = 'APPROVED', approved_at = now() where id = ?", [$completionId]);
        if (!CatalogService::isRepeatable($def)) {
            $this->db->executeStatement("update user_challenges set status = 'COMPLETED' where id = ?", [$c['user_challenge_id']]);
        }
        $withPhoto = (bool) $this->db->fetchOne('select exists(select 1 from completion_evidence where completion_id = ?)', [$completionId]);
        $award = $this->progression->award((int) $c['user_id'], $def['categoryId'], $completionId, (int) $c['xp_reward'], $withPhoto,
            (int) $c['streak'], CatalogService::isRepeatable($def) ? $def['type'] : null);
        $this->events->dispatch(new CompletionApproved($completionId, (int) $c['user_id'], (int) $c['challenge_id'], $def['categoryId'], (int) $c['xp_reward'], $reviewed));

        return $award;
    }

    // ---- review (called by moderation) --------------------------------------------------------

    public function approve(int $completionId): array
    {
        if ('PENDING_REVIEW' !== $this->lockCompletion($completionId)['status']) {
            throw ApiException::conflict('not_pending', 'This completion is not waiting for review');
        }

        return $this->approveLocked($completionId, true);
    }

    public function reject(int $completionId, ?string $reason): void
    {
        $c = $this->lockCompletion($completionId);
        if ('PENDING_REVIEW' !== $c['status']) {
            throw ApiException::conflict('not_pending', 'This completion is not waiting for review');
        }
        $this->db->executeStatement("update challenge_completions set status = 'REJECTED' where id = ?", [$completionId]);
        $this->events->dispatch(new CompletionRejected($completionId, (int) $c['user_id'], (int) $c['challenge_id'], $reason));
    }

    /** Takes back an approved completion (confirmed cheating) with a compensating XP transaction. */
    public function reverse(int $completionId, ?int $actorId, ?string $reason): void
    {
        $c = $this->lockCompletion($completionId);
        if ('APPROVED' !== $c['status']) {
            throw ApiException::conflict('not_approved', 'Only approved completions can be reversed');
        }
        $this->db->executeStatement("update challenge_completions set status = 'REVERSED' where id = ?", [$completionId]);
        $this->db->executeStatement("update user_challenges set status = 'ACTIVE' where id = ? and status = 'COMPLETED'", [$c['user_challenge_id']]);
        $this->progression->reverse($completionId, $actorId, $reason);
        $this->events->dispatch(new CompletionReversed($completionId, (int) $c['user_id'], (int) $c['challenge_id'], $reason));
    }

    public function pendingReviews(): array
    {
        $rows = $this->db->fetchAllAssociative(
            "select id, user_id, challenge_id, submitted_at, note from challenge_completions
             where status = 'PENDING_REVIEW' order by submitted_at limit 100");
        $briefs = $this->catalog->briefs(array_map(fn ($r) => (int) $r['challenge_id'], $rows));
        $evidence = $this->evidenceFor(array_map(fn ($r) => (int) $r['id'], $rows));
        $mediaViews = $this->media->views(array_merge([], ...array_values($evidence)));

        return array_map(fn ($r) => [
            'completionId' => (int) $r['id'],
            'userId' => (int) $r['user_id'],
            'challenge' => $briefs[(int) $r['challenge_id']] ?? null,
            'verificationPolicy' => $this->catalog->get((int) $r['challenge_id'])['verificationPolicy'],
            'submittedAt' => Time::iso($r['submitted_at']),
            'note' => $r['note'],
            'evidence' => self::pick($mediaViews, $evidence[(int) $r['id']] ?? []),
        ], $rows);
    }

    // ---- reads ----------------------------------------------------------------------------------

    public function myQuests(int $userId, string $status): array
    {
        $rows = $this->db->fetchAllAssociative('select '.self::UC_COLS." from user_challenges where user_id = ? and (? = 'ALL' or status = ?) order by started_at desc",
            [$userId, $status, $status]);
        $out = [];
        foreach ($rows as $uc) {
            $def = $this->catalog->find((int) $uc['challenge_id']);
            if (null !== $def) {
                $out[] = $this->view($uc, $def);
            }
        }

        return $out;
    }

    public function myQuest(int $userId, int $challengeId): array
    {
        return $this->view($this->requireUc($userId, $challengeId), $this->catalog->get($challengeId));
    }

    /** Suggestions for Home: eligible, not yet started, favouring the player's starter categories. */
    public function recommendations(int $userId, int $limit): array
    {
        $preferred = $this->identity->starterCategories($userId);
        $started = array_flip(array_map('intval', $this->db->fetchFirstColumn('select challenge_id from user_challenges where user_id = ?', [$userId])));
        $level = $this->progression->overallLevel($userId);
        $all = array_values(array_filter($this->catalog->search(null, null, null, null, null, false),
            fn ($d) => !isset($started[$d['id']]) && $d['minLevel'] <= $level && $this->eligibility($userId, $d, $level)[0]));
        usort($all, function ($a, $b) use ($preferred) {
            $pa = \in_array($a['categorySlug'], $preferred, true) ? 0 : 1;
            $pb = \in_array($b['categorySlug'], $preferred, true) ? 0 : 1;

            return $pa <=> $pb ?: $b['minLevel'] <=> $a['minLevel'];
        });
        // Spread suggestions across categories rather than listing one category's quests.
        $picked = [];
        $usedCats = [];
        foreach ($all as $d) {
            if (\count($picked) < $limit && !isset($usedCats[$d['categoryId']])) {
                $usedCats[$d['categoryId']] = true;
                $picked[$d['id']] = $d;
            }
        }
        foreach ($all as $d) {
            if (\count($picked) < $limit && !isset($picked[$d['id']])) {
                $picked[$d['id']] = $d;
            }
        }

        return array_values(array_map(CatalogService::toPublic(...), $picked));
    }

    public function history(int $userId, int $before, int $limit): array
    {
        $ids = $this->db->fetchFirstColumn('select id from challenge_completions where user_id = ? and id < ? order by id desc limit ?',
            [$userId, $before, $limit + 1]);

        return Cursor::page(array_map(fn ($id) => $this->completionView((int) $id, null), $ids), $limit);
    }

    /** Minimal completion facts other modules need (for example to attach a progress post). */
    public function completionInfo(int $completionId): array
    {
        $c = $this->completion($completionId) ?? throw ApiException::notFound('Completion');
        $def = $this->catalog->get((int) $c['challenge_id']);

        return ['id' => (int) $c['id'], 'userId' => (int) $c['user_id'], 'challengeId' => (int) $c['challenge_id'], 'categoryId' => $def['categoryId'],
            'status' => $c['status'], 'xpReward' => (int) $c['xp_reward'], 'evidenceMediaIds' => $this->evidenceFor([$completionId])[$completionId] ?? []];
    }

    // ---- view assembly --------------------------------------------------------------------------

    public function view(array $uc, array $def): array
    {
        $ucId = (int) $uc['id'];
        $today = $this->today((int) $uc['user_id']);
        $periodKey = Periods::key($def['type'], $today);
        $current = $this->completionFor($ucId, $periodKey);
        $logged = [];
        $target = $def['targetCount'];
        switch ($def['type']) {
            case 'WEEKLY':
                $logged = $this->loggedDates($ucId, Periods::weekStart($today), $today);
                $progress = $this->sumLogs($ucId, Periods::weekStart($today), $today);
                break;
            case 'MILESTONE':
                $logged = $this->loggedDates($ucId, $today->modify('-'.self::LOG_WINDOW_DAYS.' days'), $today);
                $progress = $this->sumLogs($ucId, new \DateTimeImmutable(self::MILESTONE_START), $today);
                break;
            case 'PROJECT':
                $progress = \count($this->stepsDone($ucId));
                $target = \count($def['steps']);
                break;
            default:
                $progress = null !== $current && 'APPROVED' === $current['status'] ? 1 : 0;
        }
        $blocked = null;
        if ('ACTIVE' !== $uc['status']) {
            $blocked = 'This quest is '.strtolower($uc['status']);
        } elseif (null !== $current && 'REJECTED' !== $current['status']) {
            $blocked = 'Done for this period';
        } elseif (\in_array($def['type'], ['WEEKLY', 'MILESTONE', 'PROJECT'], true) && $progress < $target) {
            $blocked = "Keep going: $progress / $target";
        }
        $streak = 0;
        if (CatalogService::isRepeatable($def)) {
            if (null !== $current && 'APPROVED' === $current['status']) {
                $streak = (int) $current['streak'];
            } else {
                $prev = $this->completionFor($ucId, Periods::previousKey($def['type'], $today));
                $streak = null !== $prev && 'APPROVED' === $prev['status'] ? (int) $prev['streak'] : 0;
            }
        }

        return [
            'userChallengeId' => $ucId,
            'challenge' => CatalogService::toPublic($def),
            'status' => $uc['status'],
            'startedAt' => Time::iso($uc['started_at']),
            'periodKey' => $periodKey,
            'progress' => $progress,
            'target' => $target,
            'loggedDates' => $logged,
            'stepsDone' => 'PROJECT' === $def['type'] ? $this->stepsDone($ucId) : [],
            'periodCompletionStatus' => $current['status'] ?? null,
            'periodCompletionId' => null === $current ? null : (int) $current['id'],
            'streak' => $streak,
            'canSubmit' => null === $blocked,
            'blockedReason' => $blocked,
        ];
    }

    public function completionView(int $id, ?array $award): array
    {
        $c = $this->completion($id);
        $def = $this->catalog->get((int) $c['challenge_id']);
        $mediaIds = $this->evidenceFor([$id])[$id] ?? [];

        return [
            'id' => (int) $c['id'],
            'challengeId' => (int) $c['challenge_id'],
            'challengeTitle' => $def['title'],
            'periodKey' => $c['period_key'],
            'status' => $c['status'],
            'xpReward' => (int) $c['xp_reward'],
            'note' => $c['note'],
            'submittedAt' => Time::iso($c['submitted_at']),
            'approvedAt' => Time::iso($c['approved_at']),
            'evidence' => self::pick($this->media->views($mediaIds), $mediaIds),
            'award' => $award,
        ];
    }

    private static function pick(array $views, array $ids): array
    {
        return array_values(array_filter(array_map(fn ($id) => $views[$id] ?? null, $ids)));
    }

    private static function parseDate(string $date): \DateTimeImmutable
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return false === $d ? throw ApiException::badRequest('malformed_request', 'Dates use the YYYY-MM-DD format') : $d;
    }

    // ---- data access ----------------------------------------------------------------------------

    private function uc(int $userId, int $challengeId): ?array
    {
        return $this->db->fetchAssociative('select '.self::UC_COLS.' from user_challenges where user_id = ? and challenge_id = ?', [$userId, $challengeId]) ?: null;
    }

    private function requireUc(int $userId, int $challengeId): array
    {
        return $this->uc($userId, $challengeId) ?? throw ApiException::notFound('Quest');
    }

    private function requireActive(int $userId, int $challengeId): array
    {
        $uc = $this->requireUc($userId, $challengeId);

        return 'ACTIVE' === $uc['status'] ? $uc : throw ApiException::conflict('not_active', 'This quest is not active');
    }

    private function completionFor(int $ucId, ?string $periodKey): ?array
    {
        if (null === $periodKey) {
            return null;
        }

        return $this->db->fetchAssociative('select '.self::COMPLETION_COLS.' from challenge_completions where user_challenge_id = ? and period_key = ?', [$ucId, $periodKey]) ?: null;
    }

    private function completion(int $id): ?array
    {
        return $this->db->fetchAssociative('select '.self::COMPLETION_COLS.' from challenge_completions where id = ?', [$id]) ?: null;
    }

    private function lockCompletion(int $id): array
    {
        return $this->db->fetchAssociative('select '.self::COMPLETION_COLS.' from challenge_completions where id = ? for update', [$id])
            ?: throw ApiException::notFound('Completion');
    }

    private function sumLogs(int $ucId, \DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        return (int) $this->db->fetchOne('select coalesce(sum(value), 0) from user_habit_logs where user_challenge_id = ? and activity_date between ? and ?',
            [$ucId, $from->format('Y-m-d'), $to->format('Y-m-d')]);
    }

    private function loggedDates(int $ucId, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return $this->db->fetchFirstColumn('select activity_date::text from user_habit_logs where user_challenge_id = ? and activity_date between ? and ? order by activity_date',
            [$ucId, $from->format('Y-m-d'), $to->format('Y-m-d')]);
    }

    /** @return list<int> */
    private function stepsDone(int $ucId): array
    {
        return array_map('intval', $this->db->fetchFirstColumn('select step_id from user_step_progress where user_challenge_id = ?', [$ucId]));
    }

    /** @return array<int, list<int>> */
    private function evidenceFor(array $completionIds): array
    {
        if ([] === $completionIds) {
            return [];
        }
        $out = [];
        foreach ($this->db->fetchAllAssociative('select completion_id, media_id from completion_evidence where completion_id in (?) order by id',
            [$completionIds], [ArrayParameterType::INTEGER]) as $r) {
            $out[(int) $r['completion_id']][] = (int) $r['media_id'];
        }

        return $out;
    }
}
