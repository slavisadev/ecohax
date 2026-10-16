package com.ecoquest.progression;

public final class ProgressionEvents {

    private ProgressionEvents() {}

    /** Amount may be negative for reversals. Totals are after the transaction. */
    public record XpAwarded(long userId, long categoryId, long completionId, int amount, long totalXp, int level) {}

    public record LevelReached(long userId, int level, String tier, Long rewardAssetId) {}

    public record CategoryLevelReached(long userId, long categoryId, int level) {}

    public record AchievementUnlocked(long userId, long achievementId, String code, String name, Long rewardAssetId) {}
}
