package com.ecoquest.identity;

/** Public, safe-to-expose identity of a user. */
public record UserSummary(long id, String username, String displayName, String profileVisibility, boolean active) {

    public static UserSummary deleted(long id) {
        return new UserSummary(id, "deleted", "Former adventurer", "PRIVATE", false);
    }
}
