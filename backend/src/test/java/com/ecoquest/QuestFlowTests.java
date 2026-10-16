package com.ecoquest;

import static org.assertj.core.api.Assertions.assertThat;
import static org.assertj.core.api.Assertions.assertThatThrownBy;
import static org.springframework.test.web.servlet.request.MockMvcRequestBuilders.get;
import static org.springframework.test.web.servlet.request.MockMvcRequestBuilders.post;
import static org.springframework.test.web.servlet.result.MockMvcResultMatchers.jsonPath;
import static org.springframework.test.web.servlet.result.MockMvcResultMatchers.status;

import com.ecoquest.shared.security.AuthUser;
import org.junit.jupiter.api.Test;

class QuestFlowTests extends IntegrationTestBase {

    private void start(AuthUser u, long challengeId) throws Exception {
        mvc.perform(as(u, post("/api/v1/me/challenges")).content("{\"challengeId\":" + challengeId + "}"))
                .andExpect(status().isCreated());
    }

    @Test
    void dailyCompletionAwardsXpExactlyOnce() throws Exception {
        var u = register();
        long id = challengeId("tap-off-brushing");
        start(u, id);

        var first = body(mvc.perform(as(u, post("/api/v1/me/challenges/{id}/completions", id))
                        .header("Idempotency-Key", "abc").content("{}"))
                .andExpect(status().isCreated())
                .andExpect(jsonPath("$.status").value("APPROVED"))
                .andExpect(jsonPath("$.award.xp").value(5))
                .andExpect(jsonPath("$.award.achievements[0].code").value("first_step")));

        // Replaying the same idempotency key returns the original completion without a second award.
        mvc.perform(as(u, post("/api/v1/me/challenges/{id}/completions", id)).header("Idempotency-Key", "abc").content("{}"))
                .andExpect(status().isCreated())
                .andExpect(jsonPath("$.id").value(first.get("id").asLong()));

        // A new submission in the same day is refused.
        mvc.perform(as(u, post("/api/v1/me/challenges/{id}/completions", id)).content("{}"))
                .andExpect(status().isConflict())
                .andExpect(jsonPath("$.code").value("already_submitted"));

        assertThat(totalXp(u.id())).isEqualTo(5);
        mvc.perform(as(u, get("/api/v1/me/character"))).andExpect(jsonPath("$.totalXp").value(5));
    }

    @Test
    void weeklyQuestNeedsItsThreshold() throws Exception {
        var u = register();
        long id = challengeId("sort-week");
        start(u, id);
        for (String day : new String[] {"2026-10-12", "2026-10-13", "2026-10-14", "2026-10-15"}) {
            mvc.perform(as(u, post("/api/v1/me/challenges/{id}/logs", id)).content("{\"date\":\"" + day + "\"}"))
                    .andExpect(status().isOk());
        }
        mvc.perform(as(u, post("/api/v1/me/challenges/{id}/completions", id)).content("{}"))
                .andExpect(status().isUnprocessableContent())
                .andExpect(jsonPath("$.code").value("threshold_not_met"));

        // Logging in the future or outside the window is rejected.
        mvc.perform(as(u, post("/api/v1/me/challenges/{id}/logs", id)).content("{\"date\":\"2026-10-19\"}"))
                .andExpect(status().isUnprocessableContent());

        mvc.perform(as(u, post("/api/v1/me/challenges/{id}/logs", id)).content("{\"date\":\"2026-10-16\"}"))
                .andExpect(jsonPath("$.progress").value(5))
                .andExpect(jsonPath("$.canSubmit").value(true));
        mvc.perform(as(u, post("/api/v1/me/challenges/{id}/completions", id)).content("{}"))
                .andExpect(status().isCreated())
                .andExpect(jsonPath("$.periodKey").value("2026-W42"))
                .andExpect(jsonPath("$.award.xp").value(10));
    }

    @Test
    void lockedQuestsCannotBeStarted() throws Exception {
        var u = register();
        mvc.perform(as(u, post("/api/v1/me/challenges")).content("{\"challengeId\":" + challengeId("compost-system") + "}"))
                .andExpect(status().isUnprocessableContent())
                .andExpect(jsonPath("$.code").value("not_eligible"));
    }

    @Test
    void learningQuestChecksAnswersServerSide() throws Exception {
        var u = register();
        long id = challengeId("learn-water-footprint");
        start(u, id);
        // Quiz answers are never sent to players.
        mvc.perform(as(u, get("/api/v1/challenges/{id}", id))).andExpect(jsonPath("$.quiz[0].answer").doesNotExist());
        mvc.perform(as(u, post("/api/v1/me/challenges/{id}/completions", id)).content("{\"quizAnswers\":[1,1]}"))
                .andExpect(status().isUnprocessableContent()).andExpect(jsonPath("$.code").value("quiz_wrong"));
        mvc.perform(as(u, post("/api/v1/me/challenges/{id}/completions", id)).content("{\"quizAnswers\":[0,1]}"))
                .andExpect(status().isCreated()).andExpect(jsonPath("$.status").value("APPROVED"));
    }

    @Test
    void xpLedgerIsAppendOnly() throws Exception {
        var u = register();
        long id = challengeId("lights-off");
        start(u, id);
        mvc.perform(as(u, post("/api/v1/me/challenges/{id}/completions", id)).content("{}")).andExpect(status().isCreated());
        assertThatThrownBy(() -> jdbc.sql("update xp_transactions set amount = 1000 where user_id = ?").param(u.id()).update())
                .hasMessageContaining("append-only");
    }

    @Test
    void everyEndpointNeedsAuthExceptPublicReads() throws Exception {
        mvc.perform(get("/api/v1/me/progression")).andExpect(status().isUnauthorized());
        mvc.perform(get("/api/v1/categories")).andExpect(status().isOk()).andExpect(jsonPath("$.length()").value(6));
        var u = register();
        mvc.perform(as(u, get("/api/v1/moderation/reports"))).andExpect(status().isForbidden());
        mvc.perform(as(u, get("/api/v1/admin/users"))).andExpect(status().isForbidden());
    }
}
