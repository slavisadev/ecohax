<?php

namespace App\Progression;

use App\Catalog\CatalogService;
use App\Events\AchievementUnlocked;
use App\Events\LevelReached;
use App\Events\XpAwarded;
use App\Shared\ApiException;
use App\Shared\AuditLog;
use App\Shared\Time;
use Doctrine\DBAL\Connection;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * XP only enters through award(), which callers invoke after their own server-side eligibility checks,
 * inside the request transaction.
 */
final class ProgressionService
{
    public const string POST_SHARED = 'posts_shared';
    public const string COMMENT_WRITTEN = 'comments_written';
    public const string DISCUSSION_POSTED = 'discussion_posts';

    private const array EMPTY_STATS = [
        'completionsTotal' => 0, 'photoCompletions' => 0, 'postsShared' => 0, 'commentsWritten' => 0,
        'discussionPosts' => 0, 'bestDailyStreak' => 0, 'bestWeeklyStreak' => 0,
    ];

    public function __construct(
        private readonly Connection $db,
        private readonly CatalogService $catalog,
        private readonly EventDispatcherInterface $events,
        private readonly AuditLog $audit,
    ) {
    }

    public static function noAward(): array
    {
        return ['awarded' => false, 'xp' => 0, 'totalXp' => 0, 'previousLevel' => 0, 'level' => 0, 'tier' => null,
            'previousCategoryLevel' => 0, 'categoryLevel' => 0, 'achievements' => [], 'rewardAssetIds' => []];
    }

    /**
     * Records the XP for one approved completion. Idempotent per completion: a second call returns noAward().
     *
     * @param int         $streak  consecutive periods the habit has now been kept, 0 if not a habit
     * @param string|null $cadence DAILY or WEEKLY for habits, otherwise null
     */
    public function award(int $userId, int $categoryId, int $completionId, int $amount, bool $withPhoto, int $streak, ?string $cadence): array
    {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('XP award must be positive');
        }
        $inserted = $this->db->executeStatement(
            "insert into xp_transactions (user_id, category_id, completion_id, amount, reason)
             values (?, ?, ?, ?, 'COMPLETION') on conflict do nothing", [$userId, $categoryId, $completionId, $amount]);
        if (0 === $inserted) {
            return self::noAward();
        }
        $categoryXp = (int) $this->db->fetchOne(
            'insert into user_category_progress (user_id, category_id, total_xp, completions) values (?, ?, ?, 1)
             on conflict (user_id, category_id) do update
               set total_xp = user_category_progress.total_xp + excluded.total_xp,
                   completions = user_category_progress.completions + 1
             returning total_xp', [$userId, $categoryId, $amount]);
        $prevCatLevel = Levels::categoryLevelFor($categoryXp - $amount);
        $catLevel = Levels::categoryLevelFor($categoryXp);
        $this->db->executeStatement('update user_category_progress set level = ? where user_id = ? and category_id = ?',
            [$catLevel, $userId, $categoryId]);

        $this->ensureStats($userId);
        $this->db->executeStatement(
            'update user_stats set completions_total = completions_total + 1,
               photo_completions = photo_completions + :photo,
               best_daily_streak = greatest(best_daily_streak, :daily),
               best_weekly_streak = greatest(best_weekly_streak, :weekly)
             where user_id = :u',
            ['photo' => $withPhoto ? 1 : 0, 'daily' => 'DAILY' === $cadence ? $streak : 0,
                'weekly' => 'WEEKLY' === $cadence ? $streak : 0, 'u' => $userId]);

        $total = $this->totalXp($userId);
        $prevLevel = Levels::levelFor($total - $amount);
        $level = Levels::levelFor($total);
        $this->events->dispatch(new XpAwarded($userId, $categoryId, $completionId, $amount, $total, $level));

        $rewards = [];
        for ($l = $prevLevel + 1; $l <= $level; ++$l) {
            $reward = $this->db->fetchOne('select reward_asset_id from level_definitions where level = ?', [$l]);
            $reward = null === $reward || false === $reward ? null : (int) $reward;
            if (null !== $reward) {
                $rewards[] = $reward;
            }
            $this->events->dispatch(new LevelReached($userId, $l, Levels::tierFor($l), $reward));
        }
        $unlocked = $this->evaluateAchievements($userId);
        foreach ($unlocked as $a) {
            if (null !== $a['rewardAssetId']) {
                $rewards[] = $a['rewardAssetId'];
            }
        }

        return ['awarded' => true, 'xp' => $amount, 'totalXp' => $total, 'previousLevel' => $prevLevel, 'level' => $level,
            'tier' => Levels::tierFor($level), 'previousCategoryLevel' => $prevCatLevel, 'categoryLevel' => $catLevel,
            'achievements' => $unlocked, 'rewardAssetIds' => $rewards];
    }

    /** Compensates an earlier award with a negative transaction. Earned achievements and unlocks are kept. */
    public function reverse(int $completionId, ?int $actorId, ?string $reason): bool
    {
        $o = $this->db->fetchAssociative(
            "select id, user_id, category_id, amount from xp_transactions where completion_id = ? and reason = 'COMPLETION'", [$completionId]);
        if (!$o) {
            return false;
        }
        [$txId, $userId, $categoryId, $amount] = array_map('intval', [$o['id'], $o['user_id'], $o['category_id'], $o['amount']]);
        $inserted = $this->db->executeStatement(
            "insert into xp_transactions (user_id, category_id, completion_id, amount, reason, reverses_id)
             values (?, ?, ?, ?, 'REVERSAL', ?) on conflict do nothing", [$userId, $categoryId, $completionId, -$amount, $txId]);
        if (0 === $inserted) {
            return false;
        }
        $catXp = (int) $this->db->fetchOne(
            'update user_category_progress set total_xp = total_xp - ?, completions = greatest(completions - 1, 0)
             where user_id = ? and category_id = ? returning total_xp', [$amount, $userId, $categoryId]);
        $this->db->executeStatement('update user_category_progress set level = ? where user_id = ? and category_id = ?',
            [Levels::categoryLevelFor($catXp), $userId, $categoryId]);
        $this->db->executeStatement('update user_stats set completions_total = greatest(completions_total - 1, 0) where user_id = ?', [$userId]);
        $total = $this->totalXp($userId);
        $this->events->dispatch(new XpAwarded($userId, $categoryId, $completionId, -$amount, $total, Levels::levelFor($total)));
        $this->audit->record($actorId, 'xp.reversal', 'COMPLETION', $completionId, $reason);

        return true;
    }

    /** Social activity counts toward badges only; it never grants XP. */
    public function recordActivity(int $userId, string $column): void
    {
        if (!\in_array($column, [self::POST_SHARED, self::COMMENT_WRITTEN, self::DISCUSSION_POSTED], true)) {
            throw new \InvalidArgumentException($column);
        }
        $this->ensureStats($userId);
        $this->db->executeStatement("update user_stats set $column = $column + 1 where user_id = ?", [$userId]);
        $this->evaluateAchievements($userId);
    }

    public function totalXp(int $userId): int
    {
        return (int) $this->db->fetchOne('select coalesce(sum(amount), 0) from xp_transactions where user_id = ?', [$userId]);
    }

    public function overallLevel(int $userId): int
    {
        return Levels::levelFor($this->totalXp($userId));
    }

    public function view(int $userId): array
    {
        $total = $this->totalXp($userId);
        $level = Levels::levelFor($total);
        $progress = [];
        foreach ($this->db->fetchAllAssociative('select category_id, total_xp, completions from user_category_progress where user_id = ?', [$userId]) as $p) {
            $progress[(int) $p['category_id']] = [(int) $p['total_xp'], (int) $p['completions']];
        }
        $categories = array_map(function ($c) use ($progress) {
            [$xp, $completions] = $progress[$c['id']] ?? [0, 0];
            $cl = Levels::categoryLevelFor($xp);

            return ['categoryId' => $c['id'], 'slug' => $c['slug'], 'level' => $cl, 'totalXp' => $xp,
                'levelStartXp' => Levels::categoryRequiredXp($cl), 'nextLevelXp' => Levels::categoryRequiredXp($cl + 1),
                'completions' => $completions];
        }, $this->catalog->categories(false));

        return ['level' => $level, 'tier' => Levels::tierFor($level), 'totalXp' => $total,
            'levelStartXp' => Levels::requiredXp($level), 'nextLevelXp' => Levels::requiredXp($level + 1),
            'categories' => $categories, 'stats' => $this->stats($userId)];
    }

    public function stats(int $userId): array
    {
        $r = $this->db->fetchAssociative(
            'select completions_total, photo_completions, posts_shared, comments_written, discussion_posts,
                    best_daily_streak, best_weekly_streak from user_stats where user_id = ?', [$userId]);
        if (!$r) {
            return self::EMPTY_STATS;
        }

        return array_combine(array_keys(self::EMPTY_STATS), array_map('intval', array_values($r)));
    }

    /** All achievements with the user's earned state (awardedAt null when locked). */
    public function achievements(int $userId): array
    {
        return array_map(fn ($r) => [
            'id' => (int) $r['id'],
            'code' => $r['code'],
            'name' => $r['name'],
            'description' => $r['description'],
            'family' => $r['family'],
            'icon' => $r['icon'],
            'rewardAssetId' => null === $r['reward_asset_id'] ? null : (int) $r['reward_asset_id'],
            'awardedAt' => Time::iso($r['awarded_at']),
            'showcasePosition' => null === $r['showcase_position'] ? null : (int) $r['showcase_position'],
        ], $this->db->fetchAllAssociative(
            'select a.id, a.code, a.name, a.description, a.family, a.icon, a.reward_asset_id, ua.awarded_at, ua.showcase_position
             from achievements a left join user_achievements ua on ua.achievement_id = a.id and ua.user_id = ?
             order by a.sort_order', [$userId]));
    }

    public function showcase(int $userId): array
    {
        $shown = array_values(array_filter($this->achievements($userId), fn ($a) => null !== $a['showcasePosition']));
        usort($shown, fn ($a, $b) => $a['showcasePosition'] <=> $b['showcasePosition']);

        return $shown;
    }

    /** @param list<int> $achievementIds */
    public function setShowcase(int $userId, array $achievementIds): void
    {
        if (\count($achievementIds) > 3) {
            throw ApiException::badRequest('too_many', 'You can showcase up to three badges');
        }
        $this->db->executeStatement('update user_achievements set showcase_position = null where user_id = ?', [$userId]);
        foreach (array_values($achievementIds) as $i => $id) {
            $n = $this->db->executeStatement('update user_achievements set showcase_position = ? where user_id = ? and achievement_id = ?',
                [$i + 1, $userId, (int) $id]);
            if (0 === $n) {
                throw ApiException::badRequest('not_earned', 'You can only showcase badges you have earned');
            }
        }
    }

    private function ensureStats(int $userId): void
    {
        $this->db->executeStatement('insert into user_stats (user_id) values (?) on conflict do nothing', [$userId]);
    }

    private function evaluateAchievements(int $userId): array
    {
        $stats = $this->stats($userId);
        $level = $this->overallLevel($userId);
        $byCategory = [];
        foreach ($this->db->fetchAllAssociative(
            'select c.slug, p.level, p.completions from user_category_progress p join categories c on c.id = p.category_id where p.user_id = ?',
            [$userId]) as $r) {
            $byCategory[$r['slug']] = [(int) $r['level'], (int) $r['completions']];
        }
        $candidates = $this->db->fetchAllAssociative(
            'select a.id, a.code, a.name, a.criteria, a.reward_asset_id from achievements a
             where not exists (select 1 from user_achievements ua where ua.user_id = ? and ua.achievement_id = a.id)', [$userId]);
        $unlocked = [];
        foreach ($candidates as $c) {
            if (!self::met(json_decode($c['criteria'], true), $stats, $level, $byCategory)) {
                continue;
            }
            $n = $this->db->executeStatement('insert into user_achievements (user_id, achievement_id) values (?, ?) on conflict do nothing',
                [$userId, $c['id']]);
            if ($n > 0) {
                $reward = null === $c['reward_asset_id'] ? null : (int) $c['reward_asset_id'];
                $this->events->dispatch(new AchievementUnlocked($userId, (int) $c['id'], $c['code'], $c['name'], $reward));
                foreach ($this->achievements($userId) as $a) {
                    if ($a['id'] === (int) $c['id']) {
                        $unlocked[] = $a;
                    }
                }
            }
        }

        return $unlocked;
    }

    /** Shared with the demo seeder so seeded badges follow the same rules. */
    public static function met(array $criteria, array $s, int $level, array $byCategory): bool
    {
        $count = (int) ($criteria['count'] ?? 0);
        [$catLevel, $catCompletions] = $byCategory[$criteria['category'] ?? ''] ?? [1, 0];

        return match ($criteria['type'] ?? '') {
            'completions_total' => $s['completionsTotal'] >= $count,
            'photo_completions' => $s['photoCompletions'] >= $count,
            'posts_shared' => $s['postsShared'] >= $count,
            'comments_written' => $s['commentsWritten'] >= $count,
            'discussion_posts' => $s['discussionPosts'] >= $count,
            'daily_streak' => $s['bestDailyStreak'] >= $count,
            'weekly_streak' => $s['bestWeeklyStreak'] >= $count,
            'overall_level' => $level >= $count,
            'category_level' => $catLevel >= $count,
            'category_completions' => $catCompletions >= $count,
            default => false,
        };
    }
}
