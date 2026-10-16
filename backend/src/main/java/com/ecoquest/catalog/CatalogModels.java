package com.ecoquest.catalog;

import java.util.List;

/** Read models exposed by the catalog module. */
public final class CatalogModels {

    private CatalogModels() {}

    public static final List<String> TYPES = List.of("ONE_TIME", "DAILY", "WEEKLY", "MILESTONE", "LEARNING", "PROJECT");
    public static final List<String> DIFFICULTIES = List.of("TRIVIAL", "EASY", "MEDIUM", "HARD", "EPIC");
    public static final List<String> POLICIES = List.of("SELF", "PHOTO_OPTIONAL", "EVIDENCE_REQUIRED");

    public record Branch(long id, String slug, String name, String description, int sortOrder) {}

    public record Category(long id, String slug, String name, String description, String icon, String color,
                           boolean active, List<Branch> branches) {}

    public record Step(long id, String title, int position) {}

    /** Quiz question including the correct answer: never serialised to players. */
    public record QuizQuestion(String q, List<String> options, int answer) {}

    public record PublicQuizQuestion(String q, List<String> options) {}

    /** Full challenge definition used by the quest engine and admins. */
    public record ChallengeDef(long id, String slug, long categoryId, String categorySlug, long branchId, String title,
                               String summary, String description, String type, String difficulty, int xpReward,
                               String verificationPolicy, String status, int minLevel, int targetCount, String unit,
                               List<QuizQuestion> quiz, String localNote, boolean starter, int version,
                               List<Step> steps, List<Long> prerequisiteIds) {

        public boolean isRepeatable() { return "DAILY".equals(type) || "WEEKLY".equals(type); }

        public ChallengeView toPublic() {
            return new ChallengeView(id, slug, categoryId, categorySlug, branchId, title, summary, description, type,
                    difficulty, xpReward, verificationPolicy, minLevel, targetCount, unit,
                    quiz == null ? null : quiz.stream().map(x -> new PublicQuizQuestion(x.q(), x.options())).toList(),
                    localNote, starter, version, steps, prerequisiteIds);
        }
    }

    /** What players see. */
    public record ChallengeView(long id, String slug, long categoryId, String categorySlug, long branchId, String title,
                                String summary, String description, String type, String difficulty, int xpReward,
                                String verificationPolicy, int minLevel, int targetCount, String unit,
                                List<PublicQuizQuestion> quiz, String localNote, boolean starter, int version,
                                List<Step> steps, List<Long> prerequisiteIds) {}

    /** Compact reference used in feeds and lists. */
    public record ChallengeBrief(long id, String slug, String title, long categoryId, String categorySlug, String type,
                                 String difficulty, int xpReward) {}
}
