package com.ecoquest.identity;

import com.ecoquest.shared.security.AuthUser;
import jakarta.servlet.http.HttpServletRequest;
import jakarta.servlet.http.HttpServletResponse;
import jakarta.validation.Valid;
import jakarta.validation.constraints.AssertTrue;
import jakarta.validation.constraints.Email;
import jakarta.validation.constraints.NotBlank;
import jakarta.validation.constraints.Pattern;
import jakarta.validation.constraints.Size;
import org.springframework.http.HttpStatus;
import org.springframework.security.authentication.AuthenticationManager;
import org.springframework.security.authentication.UsernamePasswordAuthenticationToken;
import org.springframework.security.core.Authentication;
import org.springframework.security.core.annotation.AuthenticationPrincipal;
import org.springframework.security.core.context.SecurityContextHolder;
import org.springframework.security.web.context.SecurityContextRepository;
import org.springframework.security.web.csrf.CsrfToken;
import org.springframework.web.bind.annotation.GetMapping;
import org.springframework.web.bind.annotation.PostMapping;
import org.springframework.web.bind.annotation.RequestBody;
import org.springframework.web.bind.annotation.RequestMapping;
import org.springframework.web.bind.annotation.ResponseStatus;
import org.springframework.web.bind.annotation.RestController;

@RestController
@RequestMapping("/api/v1/auth")
class AuthController {

    record RegisterRequest(
            @NotBlank @Email @Size(max = 254) String email,
            @NotBlank @Pattern(regexp = "^[A-Za-z0-9_]{3,24}$", message = "3–24 letters, numbers or underscores") String username,
            @NotBlank @Size(min = 10, max = 200, message = "At least 10 characters") String password,
            @Size(max = 40) String displayName,
            @AssertTrue(message = "EcoQuest is currently for adults (18+) only") boolean adult,
            String timezone) {}

    record LoginRequest(@NotBlank String login, @NotBlank String password) {}

    record SessionResponse(SessionUser user) {}

    record SessionUser(long id, String username, String role) {}

    private final IdentityService identity;
    private final AuthenticationManager authManager;
    private final SecurityContextRepository contextRepository;

    AuthController(IdentityService identity, AuthenticationManager authManager, SecurityContextRepository contextRepository) {
        this.identity = identity;
        this.authManager = authManager;
        this.contextRepository = contextRepository;
    }

    /** Returns the current session (user may be null) and makes sure the CSRF cookie is issued. */
    @GetMapping("/session")
    SessionResponse session(@AuthenticationPrincipal AuthUser me, CsrfToken csrf) {
        csrf.getToken();
        return new SessionResponse(me == null ? null : new SessionUser(me.id(), me.username(), me.role()));
    }

    @PostMapping("/register")
    @ResponseStatus(HttpStatus.CREATED)
    SessionResponse register(@Valid @RequestBody RegisterRequest r, HttpServletRequest req, HttpServletResponse res) {
        var user = identity.register(r.email(), r.username(), r.password(), r.displayName(), r.timezone());
        signIn(new UsernamePasswordAuthenticationToken(user, null, user.getAuthorities()), req, res);
        return new SessionResponse(new SessionUser(user.id(), user.username(), user.role()));
    }

    @PostMapping("/login")
    SessionResponse login(@Valid @RequestBody LoginRequest r, HttpServletRequest req, HttpServletResponse res) {
        Authentication auth = authManager.authenticate(
                UsernamePasswordAuthenticationToken.unauthenticated(r.login().trim(), r.password()));
        signIn(auth, req, res);
        var user = (AuthUser) auth.getPrincipal();
        return new SessionResponse(new SessionUser(user.id(), user.username(), user.role()));
    }

    @PostMapping("/logout")
    @ResponseStatus(HttpStatus.NO_CONTENT)
    void logout(HttpServletRequest req) {
        var session = req.getSession(false);
        if (session != null) {
            session.invalidate();
        }
        SecurityContextHolder.clearContext();
    }

    private void signIn(Authentication auth, HttpServletRequest req, HttpServletResponse res) {
        // Rotate the session id to prevent fixation; credentials never stay in the session.
        req.getSession(true);
        req.changeSessionId();
        var context = SecurityContextHolder.createEmptyContext();
        var principal = (AuthUser) auth.getPrincipal();
        context.setAuthentication(new UsernamePasswordAuthenticationToken(principal, null, principal.getAuthorities()));
        SecurityContextHolder.setContext(context);
        contextRepository.saveContext(context, req, res);
    }
}
