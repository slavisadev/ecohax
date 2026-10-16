package com.ecoquest.quests;

import java.time.DayOfWeek;
import java.time.LocalDate;
import java.time.temporal.IsoFields;
import java.time.temporal.TemporalAdjusters;

/** Completion periods. A challenge can be completed once per period. */
public final class Periods {

    public static final String ONCE = "once";

    private Periods() {}

    public static String key(String type, LocalDate today) {
        return switch (type) {
            case "DAILY" -> today.toString();
            case "WEEKLY" -> isoWeek(today);
            default -> ONCE;
        };
    }

    /** The key of the period just before the one containing {@code today}, used for streaks. */
    public static String previousKey(String type, LocalDate today) {
        return switch (type) {
            case "DAILY" -> today.minusDays(1).toString();
            case "WEEKLY" -> isoWeek(today.minusWeeks(1));
            default -> null;
        };
    }

    public static String isoWeek(LocalDate d) {
        return String.format("%d-W%02d", d.get(IsoFields.WEEK_BASED_YEAR), d.get(IsoFields.WEEK_OF_WEEK_BASED_YEAR));
    }

    public static LocalDate weekStart(LocalDate d) {
        return d.with(TemporalAdjusters.previousOrSame(DayOfWeek.MONDAY));
    }
}
