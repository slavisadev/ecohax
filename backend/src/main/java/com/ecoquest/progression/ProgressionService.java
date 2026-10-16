package com.ecoquest.progression;

import com.ecoquest.catalog.CatalogService;
import com.ecoquest.progression.ProgressionEvents.AchievementUnlocked;
import com.ecoquest.progression.ProgressionEvents.CategoryLevelReached;
import com.ecoquest.progression.ProgressionEvents.LevelReached;
import com.ecoquest.progression.ProgressionEvents.XpAwarded;
import com.ecoquest.progression.ProgressionModels.AchievementView;
import com.ecoquest.progression.ProgressionModels.Activity;
import com.ecoquest.progression.ProgressionModels.AwardResult;
import com.ecoquest.progression.ProgressionModels.CategoryProgress;
import com.ecoquest.progression.ProgressionModels.ProgressionView;
import com.ecoquest.progression.ProgressionModels.Stats;
import com.ecoquest.shared.ApiException;
import com.ecoquest.shared.AuditLog;
import java.util.ArrayList;
import java.util.HashMap;
import java.util.List;
import java.util.Map;
import org.springframework.context.ApplicationEventPublisher;
import org.springframework.jdbc.core.simple.JdbcClient;
import org.springframework.stereotype.Service;
import org.springframework.transaction.annotation.Propagation;
import org.springframework.transaction.annotation.Transactional;
import tools.jackson.databind.JsonNode;
import tools.jackson.databind.json.JsonMapper;

/**
 * Public API of the progression module. XP only ever enters through {@link #award}, which callers invoke after
 * their own server-side eligibility checks, inside their transaction.
 */
@Service
public class ProgressionService {

    private final JdbcClient jdbc;
    private final CatalogService catalog;
    private final ApplicationEventPublisher events;
    private final JsonMapper json;
    private final AuditLog audit;

    ProgressionService(JdbcClient jdbc, CatalogService catalog, ApplicationEventPublisher events, JsonMapper json,
                       AuditLog audit) {
        this.jdbc = jdbc;
        this.catalog = catalog;
        this.events = events;
        this.json = json;
        this.audit = audit;
    }

    /**
     * Records the XP for one approved completion. Idempotent per completion: a second call returns
     * {@link AwardResult#none()} without touching anything.
     *
     * @param streak consecutive periods (days or weeks) the habit has now been kept, 0 if not a habit
     * @param cadence "DAILY" or "WEEKLY" for habits, otherwise null
     */
    @Transactional(propagation = Propagation.MANDATORY)
    public AwardResult award(long userId, long categoryId, long completionId, int amount, boolean withPhoto,
                             int streak, String cadence) {
        if (amount <= 0) {
            throw new IllegalArgumentException("XP award must be positive");
        }
        int inserted = jdbc.sql("""
                insert into xp_transactions (user_id, category_id, completion_id, amount, reason)
                values (?, ?, ?, ?, 'COMPLETION') on conflict do nothing""")
                .params(userId, categoryId, completionId, amount).update();
        if (inserted == 0) {
            return AwardResult.none();
        }
        long categoryXp = jdbc.sql("""
                insert into user_category_progress (user_id, category_id, total_xp, completions) values (?, ?, ?, 1)
                on conflict (user_id, category_id) do update
                  set total_xp = user_category_progress.total_xp + excluded.total_xp,
                      completions = user_category_progress.completions + 1
                returning total_xp""").params(userId, categoryId, amount).query(Long.class).single();
        int prevCatLevel = Levels.categoryLevelFor(categoryXp - amount);
        int catLevel = Levels.categoryLevelFor(categoryXp);
        jdbc.sql("update user_category_progress set level = ? where user_id = ? and category_id = ?")
                .params(catLevel, userId, categoryId).update();

        ensureStats(userId);
        jdbc.sql("""
                update user_stats set completions_total = completions_total + 1,
                  photo_completions = photo_completions + :photo,
                  best_daily_streak = greatest(best_daily_streak, :daily),
                  best_weekly_streak = greatest(best_weekly_streak, :weekly)
                where user_id = :u""")
                .param("photo", withPhoto ? 1 : 0)
                .param("daily", "DAILY".equals(cadence) ? streak : 0)
                .param("weekly", "WEEKLY".equals(cadence) ? streak : 0)
                .param("u", userId).update();

        long total = totalXp(userId);
        int prevLevel = Levels.levelFor(total - amount);
        int level = Levels.levelFor(total);
        events.publishEvent(new XpAwarded(userId, categoryId, completionId, amount, total, level));

        List<Long> rewards = new ArrayList<>();
        for (int l = prevLevel + 1; l <= level; l++) {
            Long reward = jdbc.sql("select reward_asset_id from level_definitions where level = ?").param(l)
                    .query(Long.class).optional().orElse(null);
            if (reward != null) rewards.add(reward);
            events.publishEvent(new LevelReached(userId, l, Levels.tierFor(l), reward));
        }
        if (catLevel > prevCatLevel) {
            events.publishEvent(new CategoryLevelReached(userId, categoryId, catLevel));
        }
        var unlocked = evaluateAchievements(userId);
        unlocked.stream().map(AchievementView::rewardAssetId).filter(java.util.Objects::nonNull).forEach(rewards::add);
        return new AwardResult(true, amount, total, prevLevel, level, Levels.tierFor(level), prevCatLevel, catLevel,
                unlocked, rewards);
    }

    /** Compensates an earlier award with a negative transaction. Earned achievements and unlocks are kept. */
    @Transactional(propagation = Propagation.MANDATORY)
    public boolean reverse(long completionId, Long actorId, String reason) {
        var original = jdbc.sql("""
                select id, user_id, category_id, amount from xp_transactions
                where completion_id = ? and reason = 'COMPLETION'""")
                .param(completionId)
                .query((rs, n) -> new long[] {rs.getLong(1), rs.getLong(2), rs.getLong(3), rs.getLong(4)})
                .optional();
        if (original.isEmpty()) {
            return false;
        }
        long[] o = original.get();
        int inserted = jdbc.sql("""
                insert into xp_transactions (user_id, category_id, completion_id, amount, reason, reverses_id)
                values (?, ?, ?, ?, 'REVERSAL', ?) on conflict do nothing""")
                .params(o[1], o[2], completionId, -o[3], o[0]).update();
        if (inserted == 0) {
            return false;
        }
        long catXp = jdbc.sql("""
                update user_category_progress set total_xp = total_xp - ?, completions = greatest(completions - 1, 0)
                where user_id = ? and category_id = ? returning total_xp""")
                .params(o[3], o[1], o[2]).query(Long.class).single();
        jdbc.sql("update user_category_progress set level = ? where user_id = ? and category_id = ?")
                .params(Levels.categoryLevelFor(catXp), o[1], o[2]).update();
        jdbc.sql("update user_stats set completions_total = greatest(completions_total - 1, 0) where user_id = ?")
                .param(o[1]).update();
        long total = totalXp(o[1]);
        events.publishEvent(new XpAwarded(o[1], o[2], completionId, (int) -o[3], total, Levels.levelFor(total)));
        audit.record(actorId, "xp.reversal", "COMPLETION", completionId, reason);
        return true;
    }

    /** Social activity counts toward badges only; it never grants XP. */
    @Transactional
    public void recordActivity(long userId, Activity activity) {
        ensureStats(userId);
        String column = switch (activity) {
            case POST_SHARED -> "posts_shared";
            case COMMENT_WRITTEN -> "comments_written";
            case DISCUSSION_POSTED -> "discussion_posts";
        };
        jdbc.sql("update user_stats set " + column + " = " + column + " + 1 where user_id = ?").param(userId).update();
        evaluateAchievements(userId);
    }

    public long totalXp(long userId) {
        return jdbc.sql("select coalesce(sum(amount), 0) from xp_transactions where user_id = ?")
                .param(userId).query(Long.class).single();
    }

    public int overallLevel(long userId) {
        return Levels.levelFor(totalXp(userId));
    }

    @Transactional(readOnly = true)
    public ProgressionView view(long userId) {
        long total = totalXp(userId);
        int level = Levels.levelFor(total);
        Map<Long, long[]> progress = new HashMap<>();
        jdbc.sql("select category_id, total_xp, completions from user_category_progress where user_id = ?")
                .param(userId)
                .query((rs, n) -> progress.put(rs.getLong(1), new long[] {rs.getLong(2), rs.getLong(3)}))
                .list();
        var categories = catalog.categories(false).stream().map(c -> {
            long[] p = progress.getOrDefault(c.id(), new long[] {0, 0});
            int cl = Levels.categoryLevelFor(p[0]);
            return new CategoryProgress(c.id(), c.slug(), cl, p[0], Levels.categoryRequiredXp(cl),
                    Levels.categoryRequiredXp(cl + 1), (int) p[1]);
        }).toList();
        return new ProgressionView(level, Levels.tierFor(level), total, Levels.requiredXp(level),
                Levels.requiredXp(level + 1), categories, stats(userId));
    }

    public Stats stats(long userId) {
        return jdbc.sql("""
                select completions_total, photo_completions, posts_shared, comments_written, discussion_posts,
                       best_daily_streak, best_weekly_streak from user_stats where user_id = ?""")
                .param(userId).query(Stats.class).optional().orElse(Stats.EMPTY);
    }

    /** All achievements with the user's earned state (awardedAt null when locked). */
    @Transactional(readOnly = true)
    public List<AchievementView> achievements(long userId) {
        return jdbc.sql("""
                select a.id, a.code, a.name, a.description, a.family, a.icon, a.reward_asset_id,
                       ua.awarded_at, ua.showcase_position
                from achievements a left join user_achievements ua on ua.achievement_id = a.id and ua.user_id = ?
                order by a.sort_order""")
                .param(userId).query(AchievementView.class).list();
    }

    public List<AchievementView> showcase(long userId) {
        return achievements(userId).stream().filter(a -> a.showcasePosition() != null)
                .sorted(java.util.Comparator.comparing(AchievementView::showcasePosition)).toList();
    }

    @Transactional
    public void setShowcase(long userId, List<Long> achievementIds) {
        if (achievementIds.size() > 3) {
            throw ApiException.badRequest("too_many", "You can showcase up to three badges");
        }
        jdbc.sql("update user_achievements set showcase_position = null where user_id = ?").param(userId).update();
        for (int i = 0; i < achievementIds.size(); i++) {
            int n = jdbc.sql("update user_achievements set showcase_position = ? where user_id = ? and achievement_id = ?")
                    .params(i + 1, userId, achievementIds.get(i)).update();
            if (n == 0) {
                throw ApiException.badRequest("not_earned", "You can only showcase badges you have earned");
            }
        }
    }

    private void ensureStats(long userId) {
        jdbc.sql("insert into user_stats (user_id) values (?) on conflict do nothing").param(userId).update();
    }

    private List<AchievementView> evaluateAchievements(long userId) {
        var stats = stats(userId);
        int level = overallLevel(userId);
        Map<String, long[]> byCategory = new HashMap<>();
        jdbc.sql("""
                select c.slug, p.level, p.completions from user_category_progress p
                join categories c on c.id = p.category_id where p.user_id = ?""")
                .param(userId)
                .query((rs, n) -> byCategory.put(rs.getString(1), new long[] {rs.getLong(2), rs.getLong(3)}))
                .list();
        record Candidate(long id, String code, String name, String criteria, Long reward) {}
        var candidates = jdbc.sql("""
                select a.id, a.code, a.name, a.criteria, a.reward_asset_id as reward from achievements a
                where not exists (select 1 from user_achievements ua where ua.user_id = ? and ua.achievement_id = a.id)""")
                .param(userId).query(Candidate.class).list();
        List<AchievementView> unlocked = new ArrayList<>();
        for (var c : candidates) {
            if (met(json.readTree(c.criteria()), stats, level, byCategory)) {
                int n = jdbc.sql("insert into user_achievements (user_id, achievement_id) values (?, ?) on conflict do nothing")
                        .params(userId, c.id()).update();
                if (n > 0) {
                    events.publishEvent(new AchievementUnlocked(userId, c.id(), c.code(), c.name(), c.reward()));
                    unlocked.add(achievements(userId).stream().filter(a -> a.id() == c.id()).findFirst().orElseThrow());
                }
            }
        }
        return unlocked;
    }

    static boolean met(JsonNode criteria, Stats s, int level, Map<String, long[]> byCategory) {
        long count = criteria.path("count").asLong();
        String category = criteria.path("category").asString("");
        long[] cat = byCategory.getOrDefault(category, new long[] {1, 0});
        return switch (criteria.path("type").asString("")) {
            case "completions_total" -> s.completionsTotal() >= count;
            case "photo_completions" -> s.photoCompletions() >= count;
            case "posts_shared" -> s.postsShared() >= count;
            case "comments_written" -> s.commentsWritten() >= count;
            case "discussion_posts" -> s.discussionPosts() >= count;
            case "daily_streak" -> s.bestDailyStreak() >= count;
            case "weekly_streak" -> s.bestWeeklyStreak() >= count;
            case "overall_level" -> level >= count;
            case "category_level" -> cat[0] >= count;
            case "category_completions" -> cat[1] >= count;
            default -> false;
        };
    }
}
