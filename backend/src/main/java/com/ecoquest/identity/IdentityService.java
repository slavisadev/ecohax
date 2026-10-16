package com.ecoquest.identity;

import com.ecoquest.shared.ApiException;
import com.ecoquest.shared.AuditLog;
import com.ecoquest.shared.security.AuthUser;
import java.time.Clock;
import java.time.Instant;
import java.time.ZoneId;
import java.util.Collection;
import java.util.HashMap;
import java.util.HashSet;
import java.util.List;
import java.util.Map;
import java.util.Optional;
import java.util.Set;
import java.util.UUID;
import org.springframework.context.ApplicationEventPublisher;
import org.springframework.jdbc.core.simple.JdbcClient;
import org.springframework.security.core.userdetails.UserDetailsService;
import org.springframework.security.core.userdetails.UsernameNotFoundException;
import org.springframework.security.crypto.password.PasswordEncoder;
import org.springframework.stereotype.Service;
import org.springframework.transaction.annotation.Transactional;

/** Public API of the identity module. */
@Service
public class IdentityService implements UserDetailsService {

    private final UserRepository users;
    private final UserProfileRepository profiles;
    private final PasswordEncoder encoder;
    private final ApplicationEventPublisher events;
    private final JdbcClient jdbc;
    private final AuditLog audit;
    private final SessionTerminator sessions;
    private final Clock clock;

    IdentityService(UserRepository users, UserProfileRepository profiles, PasswordEncoder encoder,
                    ApplicationEventPublisher events, JdbcClient jdbc, AuditLog audit,
                    SessionTerminator sessions, Clock clock) {
        this.users = users;
        this.profiles = profiles;
        this.encoder = encoder;
        this.events = events;
        this.jdbc = jdbc;
        this.audit = audit;
        this.sessions = sessions;
        this.clock = clock;
    }

    @Override
    @Transactional(readOnly = true)
    public AuthUser loadUserByUsername(String login) {
        return users.findByLogin(login.trim())
                .filter(u -> !"DELETED".equals(u.status))
                .map(IdentityService::toAuthUser)
                .orElseThrow(() -> new UsernameNotFoundException("unknown user"));
    }

    static AuthUser toAuthUser(User u) {
        return new AuthUser(u.id, u.username, u.passwordHash, u.role, u.isActive());
    }

    @Transactional
    AuthUser register(String email, String username, String password, String displayName, String timezone) {
        if (users.emailTaken(email)) {
            throw ApiException.conflict("email_taken", "An account with this email already exists");
        }
        if (users.usernameTaken(username)) {
            throw ApiException.conflict("username_taken", "That username is taken");
        }
        var user = users.save(new User(email.trim(), username, encoder.encode(password), Instant.now(clock)));
        String name = displayName == null || displayName.isBlank() ? username : displayName.trim();
        profiles.save(new UserProfile(user.id, name, validZone(timezone)));
        events.publishEvent(new IdentityEvents.UserRegistered(user.id, user.username, name));
        return toAuthUser(user);
    }

    static String validZone(String tz) {
        try {
            return tz == null || tz.isBlank() ? "UTC" : ZoneId.of(tz).getId();
        } catch (Exception e) {
            return "UTC";
        }
    }

    // ---- lookups used by other modules -------------------------------------------------------

    @Transactional(readOnly = true)
    public Optional<UserSummary> summary(long userId) {
        return Optional.ofNullable(summaries(List.of(userId)).get(userId));
    }

    @Transactional(readOnly = true)
    public Map<Long, UserSummary> summaries(Collection<Long> ids) {
        Map<Long, UserSummary> out = new HashMap<>();
        if (ids.isEmpty()) {
            return out;
        }
        jdbc.sql("""
                select u.id, u.username, p.display_name, p.visibility, u.status
                from users u join user_profiles p on p.user_id = u.id where u.id in (:ids)""")
                .param("ids", Set.copyOf(ids))
                .query((rs, n) -> "DELETED".equals(rs.getString(5))
                        ? UserSummary.deleted(rs.getLong(1))
                        : new UserSummary(rs.getLong(1), rs.getString(2), rs.getString(3), rs.getString(4),
                                "ACTIVE".equals(rs.getString(5))))
                .list()
                .forEach(s -> out.put(s.id(), s));
        return out;
    }

    @Transactional(readOnly = true)
    public Optional<UserSummary> findByUsername(String username) {
        return users.findByUsernameIgnoreCase(username)
                .filter(u -> !"DELETED".equals(u.status))
                .flatMap(u -> summary(u.id));
    }

    public ZoneId zoneOf(long userId) {
        return jdbc.sql("select timezone from user_profiles where user_id = ?").param(userId)
                .query(String.class).optional().map(ZoneId::of).orElse(ZoneId.of("UTC"));
    }

    /** Users the viewer must not see: anyone they blocked or who blocked them. */
    public Set<Long> hiddenUserIds(Long viewerId) {
        if (viewerId == null) {
            return Set.of();
        }
        return new HashSet<>(jdbc.sql("""
                select blocked_id from user_blocks where blocker_id = :v
                union select blocker_id from user_blocks where blocked_id = :v""")
                .param("v", viewerId).query(Long.class).list());
    }

    public boolean isBlockedEitherWay(long a, long b) {
        return jdbc.sql("""
                select exists(select 1 from user_blocks where (blocker_id = :a and blocked_id = :b)
                                                       or (blocker_id = :b and blocked_id = :a))""")
                .param("a", a).param("b", b).query(Boolean.class).single();
    }

    public List<String> starterCategories(long userId) {
        String raw = jdbc.sql("select starter_categories from user_profiles where user_id = ?")
                .param(userId).query(String.class).optional().orElse("");
        return raw.isBlank() ? List.of() : List.of(raw.split(","));
    }

    // ---- account state ---------------------------------------------------------------------

    @Transactional
    public void setStatus(long userId, String status, Long actorId, String reason) {
        var user = users.findById(userId).orElseThrow(() -> ApiException.notFound("User"));
        if ("DELETED".equals(user.status)) {
            throw ApiException.conflict("deleted", "This account was deleted");
        }
        user.status = status;
        audit.record(actorId, "user." + status.toLowerCase(), "USER", userId, reason);
        if (!"ACTIVE".equals(status)) {
            sessions.terminateAll(user.username);
            events.publishEvent(new IdentityEvents.UserSuspended(userId, actorId, reason));
        }
    }

    @Transactional
    public void setRole(long userId, String role, long actorId) {
        if (!List.of("USER", "MODERATOR", "ADMIN").contains(role)) {
            throw ApiException.badRequest("bad_role", "Unknown role");
        }
        var user = users.findById(userId).orElseThrow(() -> ApiException.notFound("User"));
        user.role = role;
        audit.record(actorId, "user.role", "USER", userId, role);
        sessions.terminateAll(user.username);
    }

    /** Deletes an account by anonymising it; XP history stays for integrity but is no longer linked to a person. */
    @Transactional
    void deleteAccount(long userId, String password) {
        var user = users.findById(userId).orElseThrow(() -> ApiException.notFound("User"));
        if (!encoder.matches(password, user.passwordHash)) {
            throw ApiException.forbidden("Password is incorrect");
        }
        anonymise(user, userId);
    }

    /** Admin removal of an account (e.g. spam or test accounts); same anonymisation as self-deletion. */
    @Transactional
    void deleteAccountAsAdmin(long userId, long actorId) {
        if (userId == actorId) {
            throw ApiException.badRequest("self_delete", "Delete your own account from Settings instead");
        }
        var user = users.findById(userId).orElseThrow(() -> ApiException.notFound("User"));
        if ("DELETED".equals(user.status)) {
            throw ApiException.notFound("User");
        }
        if ("ADMIN".equals(user.role)) {
            throw ApiException.badRequest("admin_delete", "Remove the admin role before deleting this account");
        }
        audit.record(actorId, "user.admin_delete", "USER", userId, user.username);
        anonymise(user, actorId);
    }

    private void anonymise(User user, long actorId) {
        long userId = user.id;
        String oldUsername = user.username;
        String token = UUID.randomUUID().toString().replace("-", "");
        user.status = "DELETED";
        user.deletedAt = Instant.now(clock);
        user.email = "deleted+" + token + "@invalid";
        user.username = "deleted_" + token.substring(0, 12);
        user.passwordHash = encoder.encode(UUID.randomUUID().toString());
        profiles.findById(userId).ifPresent(p -> {
            p.displayName = "Former adventurer";
            p.bio = null;
            p.country = null;
            p.lifestyle = "{}";
            p.visibility = "PRIVATE";
        });
        jdbc.sql("delete from user_blocks where blocker_id = :u or blocked_id = :u").param("u", userId).update();
        audit.record(actorId, "user.deleted", "USER", userId, null);
        events.publishEvent(new IdentityEvents.UserDeleted(userId));
        sessions.terminateAll(oldUsername);
    }
}
