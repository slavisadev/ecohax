package com.ecoquest.moderation;

import com.ecoquest.moderation.ModerationService.ActionView;
import com.ecoquest.moderation.ModerationService.ReportGroup;
import com.ecoquest.progression.ProgressionModels.AwardResult;
import com.ecoquest.quests.QuestModels.PendingReview;
import com.ecoquest.shared.security.AuthUser;
import jakarta.validation.Valid;
import jakarta.validation.constraints.NotBlank;
import jakarta.validation.constraints.NotNull;
import jakarta.validation.constraints.Size;
import java.util.List;
import org.springframework.http.HttpStatus;
import org.springframework.security.core.annotation.AuthenticationPrincipal;
import org.springframework.web.bind.annotation.GetMapping;
import org.springframework.web.bind.annotation.PathVariable;
import org.springframework.web.bind.annotation.PostMapping;
import org.springframework.web.bind.annotation.RequestBody;
import org.springframework.web.bind.annotation.ResponseStatus;
import org.springframework.web.bind.annotation.RestController;

@RestController
class ModerationController {

    record ReportRequest(@NotBlank String targetType, @NotNull Long targetId, @NotBlank String reason,
                         @Size(max = 500) String details) {}

    record ResolveRequest(@NotBlank String targetType, @NotNull Long targetId, @NotBlank String action,
                          @Size(max = 500) String reason) {}

    record ReviewRequest(@NotBlank String decision, @Size(max = 500) String notes) {}

    record ReasonRequest(@Size(max = 500) String reason) {}

    private final ModerationService moderation;

    ModerationController(ModerationService moderation) {
        this.moderation = moderation;
    }

    @PostMapping("/api/v1/reports")
    @ResponseStatus(HttpStatus.NO_CONTENT)
    void report(@AuthenticationPrincipal AuthUser me, @Valid @RequestBody ReportRequest r) {
        moderation.report(me.id(), r.targetType().toUpperCase(), r.targetId(), r.reason().toUpperCase(), r.details());
    }

    @GetMapping("/api/v1/moderation/reports")
    List<ReportGroup> reports() {
        return moderation.openReports();
    }

    @PostMapping("/api/v1/moderation/resolve")
    @ResponseStatus(HttpStatus.NO_CONTENT)
    void resolve(@AuthenticationPrincipal AuthUser me, @Valid @RequestBody ResolveRequest r) {
        moderation.resolve(me.id(), r.targetType().toUpperCase(), r.targetId(), r.action().toUpperCase(), r.reason());
    }

    @GetMapping("/api/v1/moderation/reviews")
    List<PendingReview> reviews() {
        return moderation.pendingReviews();
    }

    @PostMapping("/api/v1/moderation/reviews/{completionId}")
    AwardResult review(@AuthenticationPrincipal AuthUser me, @PathVariable long completionId, @Valid @RequestBody ReviewRequest r) {
        return moderation.review(me.id(), completionId, r.decision().toUpperCase(), r.notes());
    }

    @PostMapping("/api/v1/moderation/users/{id}/suspend")
    @ResponseStatus(HttpStatus.NO_CONTENT)
    void suspend(@AuthenticationPrincipal AuthUser me, @PathVariable long id, @RequestBody ReasonRequest r) {
        moderation.setUserStatus(me.id(), id, true, r.reason());
    }

    @PostMapping("/api/v1/moderation/users/{id}/unsuspend")
    @ResponseStatus(HttpStatus.NO_CONTENT)
    void unsuspend(@AuthenticationPrincipal AuthUser me, @PathVariable long id, @RequestBody ReasonRequest r) {
        moderation.setUserStatus(me.id(), id, false, r.reason());
    }

    @GetMapping("/api/v1/moderation/actions")
    List<ActionView> actions() {
        return moderation.recentActions();
    }
}
