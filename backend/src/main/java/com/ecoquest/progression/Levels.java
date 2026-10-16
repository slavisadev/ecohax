package com.ecoquest.progression;

/** Level curves from the spec: overall XP to reach level L = 50·(L−1)²; categories use an easier 25·(L−1)². */
public final class Levels {

    private Levels() {}

    public static long requiredXp(int level) {
        return 50L * (level - 1) * (level - 1);
    }

    public static int levelFor(long xp) {
        return xp <= 0 ? 1 : 1 + (int) Math.floor(Math.sqrt(xp / 50.0) + 1e-9);
    }

    public static long categoryRequiredXp(int level) {
        return 25L * (level - 1) * (level - 1);
    }

    public static int categoryLevelFor(long xp) {
        return xp <= 0 ? 1 : 1 + (int) Math.floor(Math.sqrt(xp / 25.0) + 1e-9);
    }

    public static String tierFor(int level) {
        if (level < 5) return "BEGINNER";
        if (level < 10) return "LEARNER";
        if (level < 15) return "PRACTITIONER";
        if (level < 25) return "CHANGEMAKER";
        return "ECO_HERO";
    }
}
