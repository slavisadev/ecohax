package com.ecoquest.identity;

import com.ecoquest.shared.ApiException;
import com.ecoquest.shared.security.AuthUser;
import jakarta.servlet.http.HttpServletRequest;
import jakarta.validation.Valid;
import jakarta.validation.constraints.NotBlank;
import jakarta.validation.constraints.Pattern;
import jakarta.validation.constraints.Size;
import java.time.Instant;
import java.util.List;
import java.util.Map;
import org.springframework.http.HttpStatus;
import org.springframework.security.core.annotation.AuthenticationPrincipal;
import org.springframework.security.core.context.SecurityContextHolder;
import org.springframework.transaction.annotation.Transactional;
import org.springframework.web.bind.annotation.DeleteMapping;
import org.springframework.web.bind.annotation.GetMapping;
import org.springframework.web.bind.annotation.PatchMapping;
import org.springframework.web.bind.annotation.PostMapping;
import org.springframework.web.bind.annotation.RequestBody;
import org.springframework.web.bind.annotation.RequestMapping;
import org.springframework.web.bind.annotation.ResponseStatus;
import org.springframework.web.bind.annotation.RestController;
import tools.jackson.databind.json.JsonMapper;

@RestController
@RequestMapping("/api/v1/me")
class ProfileController {

    record ProfileView(String email, String username, String displayName, String bio, String country, String locale,
                       String timezone, String visibility, Map<String, Object> lifestyle,
                       List<String> starterCategories, boolean onboarded, String role) {}

    record ProfileUpdate(@Size(min = 1, max = 40) String displayName, @Size(max = 280) String bio,
                         @Pattern(regexp = "^[A-Z]{2}$") String country, @Size(max = 10) String locale,
                         String timezone, @Pattern(regexp = "^(PUBLIC|PRIVATE)$") String visibility) {}

    record OnboardingRequest(Map<String, Object> lifestyle, @Size(min = 1, max = 3) List<@NotBlank String> starterCategories) {}

    record DeleteRequest(@NotBlank String password) {}

    private final UserRepository users;
    private final UserProfileRepository profiles;
    private final IdentityService identity;
    private final JsonMapper json;

    ProfileController(UserRepository users, UserProfileRepository profiles, IdentityService identity, JsonMapper json) {
        this.users = users;
        this.profiles = profiles;
        this.identity = identity;
        this.json = json;
    }

    @GetMapping("/profile")
    @Transactional(readOnly = true)
    ProfileView get(@AuthenticationPrincipal AuthUser me) {
        return view(me.id());
    }

    @PatchMapping("/profile")
    @Transactional
    ProfileView update(@AuthenticationPrincipal AuthUser me, @Valid @RequestBody ProfileUpdate u) {
        var p = profiles.findById(me.id()).orElseThrow(() -> ApiException.notFound("Profile"));
        if (u.displayName() != null) p.displayName = u.displayName().trim();
        if (u.bio() != null) p.bio = u.bio().isBlank() ? null : u.bio().trim();
        if (u.country() != null) p.country = u.country();
        if (u.locale() != null) p.locale = u.locale();
        if (u.timezone() != null) p.timezone = IdentityService.validZone(u.timezone());
        if (u.visibility() != null) p.visibility = u.visibility();
        p.updatedAt = Instant.now();
        return view(me.id());
    }

    @PostMapping("/onboarding")
    @Transactional
    ProfileView onboarding(@AuthenticationPrincipal AuthUser me, @Valid @RequestBody OnboardingRequest r) {
        var p = profiles.findById(me.id()).orElseThrow(() -> ApiException.notFound("Profile"));
        p.lifestyle = json.writeValueAsString(r.lifestyle() == null ? Map.of() : r.lifestyle());
        p.starterCategories = String.join(",", r.starterCategories());
        if (p.onboardedAt == null) {
            p.onboardedAt = Instant.now();
        }
        return view(me.id());
    }

    @DeleteMapping
    @ResponseStatus(HttpStatus.NO_CONTENT)
    void delete(@AuthenticationPrincipal AuthUser me, @Valid @RequestBody DeleteRequest r, HttpServletRequest req) {
        identity.deleteAccount(me.id(), r.password());
        var session = req.getSession(false);
        if (session != null) {
            session.invalidate();
        }
        SecurityContextHolder.clearContext();
    }

    @SuppressWarnings("unchecked")
    private ProfileView view(long userId) {
        var u = users.findById(userId).orElseThrow(() -> ApiException.notFound("User"));
        var p = profiles.findById(userId).orElseThrow(() -> ApiException.notFound("Profile"));
        Map<String, Object> lifestyle = json.readValue(p.lifestyle, Map.class);
        return new ProfileView(u.email, u.username, p.displayName, p.bio, p.country, p.locale, p.timezone,
                p.visibility, lifestyle, identity.starterCategories(userId), p.onboardedAt != null, u.role);
    }
}
