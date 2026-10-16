package com.ecoquest.shared;

import java.util.List;
import java.util.function.ToLongFunction;

/** Keyset pagination: {@code nextCursor} is the id to pass as {@code before} for the next page. */
public record CursorPage<T>(List<T> items, Long nextCursor) {

    /** Builds a page from a query that fetched {@code limit + 1} rows ordered by id descending. */
    public static <T> CursorPage<T> of(List<T> rows, int limit, ToLongFunction<T> id) {
        if (rows.size() <= limit) {
            return new CursorPage<>(rows, null);
        }
        var page = rows.subList(0, limit);
        return new CursorPage<>(List.copyOf(page), id.applyAsLong(page.getLast()));
    }

    public static int clampLimit(Integer limit) {
        return limit == null ? 20 : Math.max(1, Math.min(limit, 50));
    }
}
