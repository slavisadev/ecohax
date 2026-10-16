package com.ecoquest.discussions;

import com.ecoquest.discussions.DiscussionService.ReplyView;
import com.ecoquest.discussions.DiscussionService.TopicDetail;
import com.ecoquest.discussions.DiscussionService.TopicView;
import com.ecoquest.shared.CursorPage;
import com.ecoquest.shared.security.AuthUser;
import jakarta.validation.Valid;
import jakarta.validation.constraints.NotBlank;
import jakarta.validation.constraints.Size;
import org.springframework.http.HttpStatus;
import org.springframework.security.core.annotation.AuthenticationPrincipal;
import org.springframework.web.bind.annotation.DeleteMapping;
import org.springframework.web.bind.annotation.GetMapping;
import org.springframework.web.bind.annotation.PathVariable;
import org.springframework.web.bind.annotation.PostMapping;
import org.springframework.web.bind.annotation.RequestBody;
import org.springframework.web.bind.annotation.RequestParam;
import org.springframework.web.bind.annotation.ResponseStatus;
import org.springframework.web.bind.annotation.RestController;

@RestController
class DiscussionController {

    record TopicRequest(@NotBlank String category, @NotBlank String kind, @NotBlank @Size(min = 5, max = 120) String title,
                        @NotBlank @Size(max = 4000) String body, Long challengeId) {}

    record ReplyRequest(@NotBlank @Size(max = 2000) String body, Long parentId) {}

    private final DiscussionService discussions;

    DiscussionController(DiscussionService discussions) {
        this.discussions = discussions;
    }

    @GetMapping("/api/v1/discussions")
    CursorPage<TopicView> list(@AuthenticationPrincipal AuthUser me, @RequestParam(required = false) String category,
                               @RequestParam(required = false) String kind, @RequestParam(required = false) Long before,
                               @RequestParam(required = false) Integer limit) {
        return discussions.topics(me == null ? null : me.id(), category, kind, before, CursorPage.clampLimit(limit));
    }

    @PostMapping("/api/v1/discussions")
    @ResponseStatus(HttpStatus.CREATED)
    TopicView create(@AuthenticationPrincipal AuthUser me, @Valid @RequestBody TopicRequest r) {
        return discussions.create(me.id(), r.category(), r.kind().toUpperCase(), r.title(), r.body(), r.challengeId());
    }

    @GetMapping("/api/v1/discussions/{id}")
    TopicDetail topic(@AuthenticationPrincipal AuthUser me, @PathVariable long id) {
        return discussions.topic(id, me == null ? null : me.id());
    }

    @DeleteMapping("/api/v1/discussions/{id}")
    @ResponseStatus(HttpStatus.NO_CONTENT)
    void delete(@AuthenticationPrincipal AuthUser me, @PathVariable long id) {
        discussions.deleteTopic(me.id(), id);
    }

    @PostMapping("/api/v1/discussions/{id}/replies")
    @ResponseStatus(HttpStatus.CREATED)
    ReplyView reply(@AuthenticationPrincipal AuthUser me, @PathVariable long id, @Valid @RequestBody ReplyRequest r) {
        return discussions.reply(me.id(), id, r.body(), r.parentId());
    }

    @DeleteMapping("/api/v1/discussion-replies/{id}")
    @ResponseStatus(HttpStatus.NO_CONTENT)
    void deleteReply(@AuthenticationPrincipal AuthUser me, @PathVariable long id) {
        discussions.deleteReply(me.id(), id);
    }
}
