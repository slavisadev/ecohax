package com.ecoquest.shared.security;

import java.io.Serial;
import java.io.Serializable;
import java.util.Collection;
import java.util.List;
import org.springframework.security.core.GrantedAuthority;
import org.springframework.security.core.authority.SimpleGrantedAuthority;
import org.springframework.security.core.userdetails.UserDetails;

/** The authenticated principal stored in the session. Kept small because it is serialized to Redis. */
public record AuthUser(long id, String username, String passwordHash, String role, boolean active)
        implements UserDetails, Serializable {

    @Serial
    private static final long serialVersionUID = 1L;

    @Override
    public Collection<? extends GrantedAuthority> getAuthorities() {
        return List.of(new SimpleGrantedAuthority("ROLE_" + role));
    }

    @Override
    public String getPassword() { return passwordHash; }

    @Override
    public String getUsername() { return username; }

    @Override
    public boolean isEnabled() { return active; }

    public boolean isModerator() { return "MODERATOR".equals(role) || "ADMIN".equals(role); }

    /** Never leak the hash into logs. */
    @Override
    public String toString() { return "AuthUser[" + id + ", " + username + ", " + role + "]"; }
}
