package com.ecoquest.identity;

import com.ecoquest.shared.security.AuthUser;
import jakarta.validation.constraints.NotBlank;
import java.time.Instant;
import java.util.List;
import org.springframework.http.HttpStatus;
import org.springframework.jdbc.core.simple.JdbcClient;
import org.springframework.security.core.annotation.AuthenticationPrincipal;
import org.springframework.web.bind.annotation.DeleteMapping;
import org.springframework.web.bind.annotation.GetMapping;
import org.springframework.web.bind.annotation.PathVariable;
import org.springframework.web.bind.annotation.PutMapping;
import org.springframework.web.bind.annotation.RequestBody;
import org.springframework.web.bind.annotation.RequestParam;
import org.springframework.web.bind.annotation.ResponseStatus;
import org.springframework.web.bind.annotation.RestController;

@RestController
class AdminUserController {

    record AdminUserRow(long id, String username, String email, String displayName, String role, String status, Instant createdAt) {}

    record RoleRequest(@NotBlank String role) {}

    private final JdbcClient jdbc;
    private final IdentityService identity;

    AdminUserController(JdbcClient jdbc, IdentityService identity) {
        this.jdbc = jdbc;
        this.identity = identity;
    }

    @GetMapping("/api/v1/admin/users")
    List<AdminUserRow> list(@RequestParam(defaultValue = "") String q) {
        return jdbc.sql("""
                select u.id, u.username, u.email, p.display_name, u.role, u.status, u.created_at
                from users u join user_profiles p on p.user_id = u.id
                where u.status <> 'DELETED' and (:q = '' or u.username ilike :like or u.email ilike :like)
                order by u.id desc limit 100""")
                .param("q", q).param("like", "%" + q + "%")
                .query(AdminUserRow.class).list();
    }

    @PutMapping("/api/v1/admin/users/{id}/role")
    @ResponseStatus(HttpStatus.NO_CONTENT)
    void role(@AuthenticationPrincipal AuthUser me, @PathVariable long id, @RequestBody RoleRequest r) {
        identity.setRole(id, r.role(), me.id());
    }

    @DeleteMapping("/api/v1/admin/users/{id}")
    @ResponseStatus(HttpStatus.NO_CONTENT)
    void delete(@AuthenticationPrincipal AuthUser me, @PathVariable long id) {
        identity.deleteAccountAsAdmin(id, me.id());
    }
}
