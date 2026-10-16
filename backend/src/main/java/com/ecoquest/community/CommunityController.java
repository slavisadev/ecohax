package com.ecoquest.community;

import com.ecoquest.community.CommunityModels.AuthorView;
import com.ecoquest.community.CommunityModels.CommentView;
import com.ecoquest.community.CommunityModels.JournalView;
import com.ecoquest.community.CommunityModels.PostView;
import com.ecoquest.community.CommunityModels.ProfileView;
import com.ecoquest.identity.IdentityService;
import com.ecoquest.shared.ApiException;
import com.ecoquest.shared.CursorPage;
import com.ecoquest.shared.security.AuthUser;
import jakarta.validation.Valid;
import jakarta.validation.constraints.NotBlank;
import jakarta.validation.constraints.Size;
import java.util.List;
import org.springframework.http.HttpStatus;
import org.springframework.security.core.annotation.AuthenticationPrincipal;
import org.springframework.web.bind.annotation.DeleteMapping;
import org.springframework.web.bind.annotation.GetMapping;
import org.springframework.web.bind.annotation.PathVariable;
import org.springframework.web.bind.annotation.PostMapping;
import org.springframework.web.bind.annotation.PutMapping;
import org.springframework.web.bind.annotation.RequestBody;
import org.springframework.web.bind.annotation.RequestParam;
import org.springframework.web.bind.annotation.ResponseStatus;
import org.springframework.web.bind.annotation.RestController;

@RestController
class CommunityController {

    record PostRequest(Long completionId, Long journalId, Long categoryId, @Size(max = 2000) String body,
                       List<Long> mediaIds, String visibility) {}

    record CommentRequest(@NotBlank @Size(max = 1000) String body, Long parentId) {}

    record ReactionRequest(@NotBlank String type) {}

    record JournalRequest(@NotBlank @Size(max = 80) String title, @Size(max = 500) String description, Long categoryId) {}

    private final CommunityService community;
    private final IdentityService identity;

    CommunityController(CommunityService community, IdentityService identity) {
        this.community = community;
        this.identity = identity;
    }

    private static Long id(AuthUser me) {
        return me == null ? null : me.id();
    }

    @GetMapping("/api/v1/feed")
    CursorPage<PostView> feed(@AuthenticationPrincipal AuthUser me, @RequestParam(defaultValue = "everyone") String scope,
                              @RequestParam(required = false) String category, @RequestParam(required = false) Long before,
                              @RequestParam(required = false) Integer limit) {
        return community.feed(id(me), scope, category, before, CursorPage.clampLimit(limit));
    }

    @PostMapping("/api/v1/posts")
    @ResponseStatus(HttpStatus.CREATED)
    PostView create(@AuthenticationPrincipal AuthUser me, @Valid @RequestBody PostRequest r) {
        return community.createPost(me.id(), r.completionId(), r.journalId(), r.categoryId(), r.body(), r.mediaIds(), r.visibility());
    }

    @GetMapping("/api/v1/posts/{id}")
    PostView post(@AuthenticationPrincipal AuthUser me, @PathVariable long id) {
        return community.post(id, id(me));
    }

    @DeleteMapping("/api/v1/posts/{id}")
    @ResponseStatus(HttpStatus.NO_CONTENT)
    void delete(@AuthenticationPrincipal AuthUser me, @PathVariable long id) {
        community.deletePost(me.id(), id);
    }

    @GetMapping("/api/v1/posts/{id}/comments")
    List<CommentView> comments(@AuthenticationPrincipal AuthUser me, @PathVariable long id) {
        return community.comments(id, id(me));
    }

    @PostMapping("/api/v1/posts/{id}/comments")
    @ResponseStatus(HttpStatus.CREATED)
    CommentView comment(@AuthenticationPrincipal AuthUser me, @PathVariable long id, @Valid @RequestBody CommentRequest r) {
        return community.addComment(me.id(), id, r.body(), r.parentId());
    }

    @DeleteMapping("/api/v1/comments/{id}")
    @ResponseStatus(HttpStatus.NO_CONTENT)
    void deleteComment(@AuthenticationPrincipal AuthUser me, @PathVariable long id) {
        community.deleteComment(me.id(), id);
    }

    @PutMapping("/api/v1/posts/{id}/reactions")
    PostView react(@AuthenticationPrincipal AuthUser me, @PathVariable long id, @Valid @RequestBody ReactionRequest r) {
        return community.react(me.id(), id, r.type());
    }

    @DeleteMapping("/api/v1/posts/{id}/reactions")
    PostView unreact(@AuthenticationPrincipal AuthUser me, @PathVariable long id) {
        return community.unreact(me.id(), id);
    }

    @GetMapping("/api/v1/users/{username}")
    ProfileView profile(@AuthenticationPrincipal AuthUser me, @PathVariable String username) {
        return community.profile(username, id(me));
    }

    @GetMapping("/api/v1/users/{username}/posts")
    CursorPage<PostView> userPosts(@AuthenticationPrincipal AuthUser me, @PathVariable String username,
                                   @RequestParam(required = false) Long before, @RequestParam(required = false) Integer limit) {
        return community.userPosts(username, id(me), before, CursorPage.clampLimit(limit));
    }

    @PostMapping("/api/v1/users/{username}/follow")
    @ResponseStatus(HttpStatus.NO_CONTENT)
    void follow(@AuthenticationPrincipal AuthUser me, @PathVariable String username) {
        community.follow(me.id(), username);
    }

    @DeleteMapping("/api/v1/users/{username}/follow")
    @ResponseStatus(HttpStatus.NO_CONTENT)
    void unfollow(@AuthenticationPrincipal AuthUser me, @PathVariable String username) {
        community.unfollow(me.id(), username);
    }

    @GetMapping("/api/v1/users/{username}/followers")
    List<AuthorView> followers(@PathVariable String username) {
        return community.follows(username, true);
    }

    @GetMapping("/api/v1/users/{username}/following")
    List<AuthorView> following(@PathVariable String username) {
        return community.follows(username, false);
    }

    @GetMapping("/api/v1/users/{username}/journals")
    List<JournalView> userJournals(@PathVariable String username) {
        var user = identity.findByUsername(username).orElseThrow(() -> ApiException.notFound("User"));
        return community.journalsOf(user.id());
    }

    @GetMapping("/api/v1/me/journals")
    List<JournalView> myJournals(@AuthenticationPrincipal AuthUser me) {
        return community.journalsOf(me.id());
    }

    @PostMapping("/api/v1/journals")
    @ResponseStatus(HttpStatus.CREATED)
    JournalView createJournal(@AuthenticationPrincipal AuthUser me, @Valid @RequestBody JournalRequest r) {
        return community.createJournal(me.id(), r.title(), r.description(), r.categoryId());
    }

    @GetMapping("/api/v1/journals/{id}")
    JournalView journal(@PathVariable long id) {
        return community.journal(id);
    }

    @GetMapping("/api/v1/journals/{id}/posts")
    CursorPage<PostView> journalPosts(@AuthenticationPrincipal AuthUser me, @PathVariable long id,
                                      @RequestParam(required = false) Long before, @RequestParam(required = false) Integer limit) {
        return community.journalPosts(id, id(me), before, CursorPage.clampLimit(limit));
    }
}
