package com.ecoquest.shared.security;

import java.util.Optional;
import org.springframework.security.core.context.SecurityContextHolder;

/** Static access to the signed-in user for code paths that cannot take {@code @AuthenticationPrincipal}. */
public final class CurrentUser {

    private CurrentUser() {}

    public static Optional<AuthUser> get() {
        var auth = SecurityContextHolder.getContext().getAuthentication();
        return auth != null && auth.getPrincipal() instanceof AuthUser u ? Optional.of(u) : Optional.empty();
    }

    public static Long idOrNull() {
        return get().map(AuthUser::id).orElse(null);
    }
}
