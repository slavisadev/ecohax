package com.ecoquest.identity;

/** Events other modules react to. */
public final class IdentityEvents {

    private IdentityEvents() {}

    /** Published synchronously inside the registration transaction so dependants exist before the response. */
    public record UserRegistered(long userId, String username, String displayName) {}

    /** The account was anonymised; owners of user content should remove or detach it. */
    public record UserDeleted(long userId) {}

    public record UserSuspended(long userId, Long moderatorId, String reason) {}
}
