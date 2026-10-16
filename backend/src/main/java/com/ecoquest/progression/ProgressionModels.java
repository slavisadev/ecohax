package com.ecoquest.progression;

import java.time.Instant;
import java.util.List;

public final class ProgressionModels {

    private ProgressionModels() {}

    public enum Activity { POST_SHARED, COMMENT_WRITTEN, DISCUSSION_POSTED }

    public record AchievementView(long id, String code, String name, String description, String family, String icon,
                                  Long rewardAssetId, Instant awardedAt, Integer showcasePosition) {}

    public record CategoryProgress(long categoryId, String slug, int level, long totalXp, long levelStartXp,
                                   long nextLevelXp, int completions) {}

    public record Stats(int completionsTotal, int photoCompletions, int postsShared, int commentsWritten,
                        int discussionPosts, int bestDailyStreak, int bestWeeklyStreak) {
        static final Stats EMPTY = new Stats(0, 0, 0, 0, 0, 0, 0);
    }

    public record ProgressionView(int level, String tier, long totalXp, long levelStartXp, long nextLevelXp,
                                  List<CategoryProgress> categories, Stats stats) {}

    /** What a single award produced, returned to the player straight away for the reward moment. */
    public record AwardResult(boolean awarded, int xp, long totalXp, int previousLevel, int level, String tier,
                              int previousCategoryLevel, int categoryLevel, List<AchievementView> achievements,
                              List<Long> rewardAssetIds) {
        static AwardResult none() {
            return new AwardResult(false, 0, 0, 0, 0, null, 0, 0, List.of(), List.of());
        }
    }
}
