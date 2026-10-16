package com.ecoquest.quests;

import com.ecoquest.catalog.CatalogModels.ChallengeBrief;
import com.ecoquest.catalog.CatalogModels.ChallengeView;
import com.ecoquest.media.MediaService.MediaView;
import com.ecoquest.progression.ProgressionModels.AwardResult;
import java.time.Instant;
import java.time.LocalDate;
import java.util.List;

public final class QuestModels {

    private QuestModels() {}

    /** A player's quest and where it stands in the current period. */
    public record QuestView(long userChallengeId, ChallengeView challenge, String status, Instant startedAt,
                            String periodKey, int progress, int target, List<LocalDate> loggedDates,
                            List<Long> stepsDone, String periodCompletionStatus, Long periodCompletionId,
                            int streak, boolean canSubmit, String blockedReason) {}

    public record CompletionView(long id, long challengeId, String challengeTitle, String periodKey, String status,
                                 int xpReward, String note, Instant submittedAt, Instant approvedAt,
                                 List<MediaView> evidence, AwardResult award) {}

    /** Minimal completion facts other modules need (e.g. to attach a progress post). */
    public record CompletionInfo(long id, long userId, long challengeId, long categoryId, String status, int xpReward,
                                 List<Long> evidenceMediaIds) {}

    public record PendingReview(long completionId, long userId, ChallengeBrief challenge, String verificationPolicy,
                                Instant submittedAt, String note, List<MediaView> evidence) {}

    public record Eligibility(boolean eligible, String reason) {}
}
