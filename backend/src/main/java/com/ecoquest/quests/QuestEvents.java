package com.ecoquest.quests;

public final class QuestEvents {

    private QuestEvents() {}

    public record ChallengeStarted(long userId, long challengeId) {}

    public record CompletionSubmitted(long completionId, long userId, long challengeId, boolean needsReview) {}

    /** {@code reviewed} is true when a moderator approved it (the player is waiting to hear back). */
    public record CompletionApproved(long completionId, long userId, long challengeId, long categoryId, int xp,
                                     boolean reviewed) {}

    public record CompletionRejected(long completionId, long userId, long challengeId, String reason) {}

    public record CompletionReversed(long completionId, long userId, long challengeId, String reason) {}
}
