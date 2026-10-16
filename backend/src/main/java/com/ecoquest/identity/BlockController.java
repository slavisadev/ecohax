package com.ecoquest.identity;

import com.ecoquest.shared.ApiException;
import com.ecoquest.shared.security.AuthUser;
import java.util.List;
import org.springframework.http.HttpStatus;
import org.springframework.jdbc.core.simple.JdbcClient;
import org.springframework.security.core.annotation.AuthenticationPrincipal;
import org.springframework.web.bind.annotation.DeleteMapping;
import org.springframework.web.bind.annotation.GetMapping;
import org.springframework.web.bind.annotation.PathVariable;
import org.springframework.web.bind.annotation.PostMapping;
import org.springframework.web.bind.annotation.ResponseStatus;
import org.springframework.web.bind.annotation.RestController;

@RestController
class BlockController {

    private final JdbcClient jdbc;
    private final IdentityService identity;

    BlockController(JdbcClient jdbc, IdentityService identity) {
        this.jdbc = jdbc;
        this.identity = identity;
    }

    @PostMapping("/api/v1/users/{id}/block")
    @ResponseStatus(HttpStatus.NO_CONTENT)
    void block(@AuthenticationPrincipal AuthUser me, @PathVariable long id) {
        if (id == me.id()) {
            throw ApiException.badRequest("self_block", "You cannot block yourself");
        }
        identity.summary(id).orElseThrow(() -> ApiException.notFound("User"));
        jdbc.sql("insert into user_blocks (blocker_id, blocked_id) values (?, ?) on conflict do nothing")
                .params(me.id(), id).update();
        // Blocking also removes follows in both directions.
        jdbc.sql("delete from follows where (follower_id = :a and followed_id = :b) or (follower_id = :b and followed_id = :a)")
                .param("a", me.id()).param("b", id).update();
    }

    @DeleteMapping("/api/v1/users/{id}/block")
    @ResponseStatus(HttpStatus.NO_CONTENT)
    void unblock(@AuthenticationPrincipal AuthUser me, @PathVariable long id) {
        jdbc.sql("delete from user_blocks where blocker_id = ? and blocked_id = ?").params(me.id(), id).update();
    }

    @GetMapping("/api/v1/me/blocks")
    List<UserSummary> blocks(@AuthenticationPrincipal AuthUser me) {
        var ids = jdbc.sql("select blocked_id from user_blocks where blocker_id = ? order by created_at desc")
                .param(me.id()).query(Long.class).list();
        var map = identity.summaries(ids);
        return ids.stream().map(map::get).filter(java.util.Objects::nonNull).toList();
    }
}
