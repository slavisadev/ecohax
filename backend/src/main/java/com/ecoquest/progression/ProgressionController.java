package com.ecoquest.progression;

import com.ecoquest.progression.ProgressionModels.AchievementView;
import com.ecoquest.progression.ProgressionModels.ProgressionView;
import com.ecoquest.shared.security.AuthUser;
import jakarta.validation.constraints.NotNull;
import java.util.List;
import org.springframework.security.core.annotation.AuthenticationPrincipal;
import org.springframework.web.bind.annotation.GetMapping;
import org.springframework.web.bind.annotation.PutMapping;
import org.springframework.web.bind.annotation.RequestBody;
import org.springframework.web.bind.annotation.RestController;

@RestController
class ProgressionController {

    record ShowcaseRequest(@NotNull List<Long> achievementIds) {}

    private final ProgressionService progression;

    ProgressionController(ProgressionService progression) {
        this.progression = progression;
    }

    @GetMapping("/api/v1/me/progression")
    ProgressionView progression(@AuthenticationPrincipal AuthUser me) {
        return progression.view(me.id());
    }

    @GetMapping("/api/v1/me/achievements")
    List<AchievementView> achievements(@AuthenticationPrincipal AuthUser me) {
        return progression.achievements(me.id());
    }

    @PutMapping("/api/v1/me/achievements/showcase")
    List<AchievementView> showcase(@AuthenticationPrincipal AuthUser me, @RequestBody ShowcaseRequest r) {
        progression.setShowcase(me.id(), r.achievementIds());
        return progression.showcase(me.id());
    }
}
