package com.ecoquest.quests;

import com.ecoquest.catalog.CatalogModels.ChallengeView;
import com.ecoquest.quests.QuestModels.CompletionView;
import com.ecoquest.quests.QuestModels.QuestView;
import com.ecoquest.shared.CursorPage;
import com.ecoquest.shared.security.AuthUser;
import jakarta.validation.Valid;
import jakarta.validation.constraints.NotNull;
import jakarta.validation.constraints.Size;
import java.time.LocalDate;
import java.util.List;
import org.springframework.format.annotation.DateTimeFormat;
import org.springframework.http.HttpStatus;
import org.springframework.security.core.annotation.AuthenticationPrincipal;
import org.springframework.web.bind.annotation.DeleteMapping;
import org.springframework.web.bind.annotation.GetMapping;
import org.springframework.web.bind.annotation.PathVariable;
import org.springframework.web.bind.annotation.PostMapping;
import org.springframework.web.bind.annotation.PutMapping;
import org.springframework.web.bind.annotation.RequestBody;
import org.springframework.web.bind.annotation.RequestHeader;
import org.springframework.web.bind.annotation.RequestMapping;
import org.springframework.web.bind.annotation.RequestParam;
import org.springframework.web.bind.annotation.ResponseStatus;
import org.springframework.web.bind.annotation.RestController;

/** The player's quests. Path ids are challenge ids: a player has at most one quest per challenge. */
@RestController
@RequestMapping("/api/v1/me")
class QuestController {

    record StartRequest(@NotNull Long challengeId) {}

    record LogRequest(LocalDate date, Integer value) {}

    record CompletionRequest(@Size(max = 500) String note, List<Long> mediaIds, List<Integer> quizAnswers) {}

    private final QuestService quests;

    QuestController(QuestService quests) {
        this.quests = quests;
    }

    @GetMapping("/challenges")
    List<QuestView> mine(@AuthenticationPrincipal AuthUser me, @RequestParam(defaultValue = "ACTIVE") String status) {
        return quests.myQuests(me.id(), status.toUpperCase());
    }

    @PostMapping("/challenges")
    @ResponseStatus(HttpStatus.CREATED)
    QuestView start(@AuthenticationPrincipal AuthUser me, @Valid @RequestBody StartRequest r) {
        return quests.start(me.id(), r.challengeId());
    }

    @GetMapping("/challenges/{challengeId}")
    QuestView one(@AuthenticationPrincipal AuthUser me, @PathVariable long challengeId) {
        return quests.myQuest(me.id(), challengeId);
    }

    @DeleteMapping("/challenges/{challengeId}")
    @ResponseStatus(HttpStatus.NO_CONTENT)
    void abandon(@AuthenticationPrincipal AuthUser me, @PathVariable long challengeId) {
        quests.abandon(me.id(), challengeId);
    }

    @PostMapping("/challenges/{challengeId}/logs")
    QuestView log(@AuthenticationPrincipal AuthUser me, @PathVariable long challengeId, @RequestBody LogRequest r) {
        return quests.log(me.id(), challengeId, r.date(), r.value() == null ? 1 : r.value());
    }

    @DeleteMapping("/challenges/{challengeId}/logs/{date}")
    QuestView unlog(@AuthenticationPrincipal AuthUser me, @PathVariable long challengeId,
                    @PathVariable @DateTimeFormat(iso = DateTimeFormat.ISO.DATE) LocalDate date) {
        return quests.unlog(me.id(), challengeId, date);
    }

    @PutMapping("/challenges/{challengeId}/steps/{stepId}")
    QuestView stepDone(@AuthenticationPrincipal AuthUser me, @PathVariable long challengeId, @PathVariable long stepId) {
        return quests.setStep(me.id(), challengeId, stepId, true);
    }

    @DeleteMapping("/challenges/{challengeId}/steps/{stepId}")
    QuestView stepUndone(@AuthenticationPrincipal AuthUser me, @PathVariable long challengeId, @PathVariable long stepId) {
        return quests.setStep(me.id(), challengeId, stepId, false);
    }

    @PostMapping("/challenges/{challengeId}/completions")
    @ResponseStatus(HttpStatus.CREATED)
    CompletionView complete(@AuthenticationPrincipal AuthUser me, @PathVariable long challengeId,
                            @RequestHeader(name = "Idempotency-Key", required = false) String idempotencyKey,
                            @Valid @RequestBody CompletionRequest r) {
        return quests.submit(me.id(), challengeId, r.note(), r.mediaIds(), r.quizAnswers(), idempotencyKey);
    }

    @GetMapping("/completions")
    CursorPage<CompletionView> history(@AuthenticationPrincipal AuthUser me, @RequestParam(required = false) Long before,
                                       @RequestParam(required = false) Integer limit) {
        return quests.history(me.id(), before, CursorPage.clampLimit(limit));
    }

    @GetMapping("/recommendations")
    List<ChallengeView> recommendations(@AuthenticationPrincipal AuthUser me) {
        return quests.recommendations(me.id(), 4);
    }
}
