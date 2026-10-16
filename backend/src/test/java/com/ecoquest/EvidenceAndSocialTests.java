package com.ecoquest;

import static org.assertj.core.api.Assertions.assertThat;
import static org.springframework.test.web.servlet.request.MockMvcRequestBuilders.get;
import static org.springframework.test.web.servlet.request.MockMvcRequestBuilders.post;
import static org.springframework.test.web.servlet.request.MockMvcRequestBuilders.put;
import static org.springframework.test.web.servlet.result.MockMvcResultMatchers.jsonPath;
import static org.springframework.test.web.servlet.result.MockMvcResultMatchers.status;

import com.ecoquest.shared.security.AuthUser;
import java.awt.image.BufferedImage;
import java.io.ByteArrayOutputStream;
import java.nio.charset.StandardCharsets;
import javax.imageio.ImageIO;
import org.junit.jupiter.api.Test;
import org.springframework.http.MediaType;

class EvidenceAndSocialTests extends IntegrationTestBase {

    /** A JPEG carrying a fake EXIF segment with a GPS marker, as phone photos do. */
    static byte[] jpegWithExif() throws Exception {
        var img = new BufferedImage(64, 48, BufferedImage.TYPE_INT_RGB);
        var out = new ByteArrayOutputStream();
        ImageIO.write(img, "jpeg", out);
        byte[] plain = out.toByteArray();
        byte[] payload = "Exif\0\0GPSLatitude=44.8125N".getBytes(StandardCharsets.ISO_8859_1);
        int len = payload.length + 2;
        var withExif = new ByteArrayOutputStream();
        withExif.write(plain, 0, 2); // SOI
        withExif.write(new byte[] {(byte) 0xFF, (byte) 0xE1, (byte) (len >> 8), (byte) len});
        withExif.write(payload);
        withExif.write(plain, 2, plain.length - 2);
        return withExif.toByteArray();
    }

    long uploadEvidence(AuthUser u) throws Exception {
        byte[] data = jpegWithExif();
        assertThat(new String(data, StandardCharsets.ISO_8859_1)).contains("GPSLatitude");
        var intent = body(mvc.perform(as(u, post("/api/v1/media/upload-intents"))
                .content("{\"purpose\":\"EVIDENCE\",\"contentType\":\"image/jpeg\",\"size\":" + data.length + "}"))
                .andExpect(status().isCreated()));
        long id = intent.get("mediaId").asLong();
        mvc.perform(as(u, put("/api/v1/media/{id}/content", id)).contentType(MediaType.IMAGE_JPEG).content(data))
                .andExpect(status().isNoContent());
        mvc.perform(as(u, post("/api/v1/media/{id}/finalize", id))).andExpect(status().isOk());
        return id;
    }

    long createEvidenceChallenge(AuthUser admin) throws Exception {
        long branch = jdbc.sql("select id from skill_branches where slug = 'fixes'").query(Long.class).single();
        var created = body(mvc.perform(as(admin, post("/api/v1/admin/challenges")).content("""
                {"slug":"test-evidence-%d","branchId":%d,"title":"Fit a rain sensor","summary":"Prove it",
                 "description":"Needs a photo","type":"ONE_TIME","difficulty":"HARD","xpReward":50,
                 "verificationPolicy":"EVIDENCE_REQUIRED","status":"PUBLISHED","minLevel":1,"targetCount":1,"starter":false}"""
                .formatted(System.nanoTime(), branch))).andExpect(status().isCreated()));
        return created.get("id").asLong();
    }

    @Test
    void evidenceIsReviewedStrippedAndPrivate() throws Exception {
        var admin = registerWithRole("ADMIN");
        var player = register();
        var stranger = register();
        long challenge = createEvidenceChallenge(admin);
        mvc.perform(as(player, post("/api/v1/me/challenges")).content("{\"challengeId\":" + challenge + "}"))
                .andExpect(status().isCreated());

        mvc.perform(as(player, post("/api/v1/me/challenges/{id}/completions", challenge)).content("{}"))
                .andExpect(status().isUnprocessableContent()).andExpect(jsonPath("$.code").value("evidence_required"));

        long media = uploadEvidence(player);
        var completion = body(mvc.perform(as(player, post("/api/v1/me/challenges/{id}/completions", challenge))
                        .content("{\"mediaIds\":[" + media + "]}"))
                .andExpect(status().isCreated()).andExpect(jsonPath("$.status").value("PENDING_REVIEW")));
        long completionId = completion.get("id").asLong();
        assertThat(totalXp(player.id())).isZero();

        // Stored photo has been re-encoded without EXIF/GPS.
        byte[] stored = mvc.perform(as(player, get("/api/v1/media/{id}", media))).andExpect(status().isOk())
                .andReturn().getResponse().getContentAsByteArray();
        assertThat(new String(stored, StandardCharsets.ISO_8859_1)).doesNotContain("GPSLatitude").doesNotContain("Exif");

        // Private evidence is invisible to other players but visible to moderators.
        mvc.perform(as(stranger, get("/api/v1/media/{id}", media))).andExpect(status().isNotFound());
        mvc.perform(get("/api/v1/media/{id}", media)).andExpect(status().isNotFound());
        mvc.perform(as(admin, get("/api/v1/media/{id}", media))).andExpect(status().isOk());

        mvc.perform(as(admin, get("/api/v1/moderation/reviews")))
                .andExpect(jsonPath("$[?(@.completionId == " + completionId + ")]").exists());
        mvc.perform(as(admin, post("/api/v1/moderation/reviews/{id}", completionId)).content("{\"decision\":\"APPROVE\"}"))
                .andExpect(status().isOk()).andExpect(jsonPath("$.xp").value(50));
        mvc.perform(as(admin, post("/api/v1/moderation/reviews/{id}", completionId)).content("{\"decision\":\"APPROVE\"}"))
                .andExpect(status().isConflict());
        assertThat(totalXp(player.id())).isEqualTo(50);

        // Reversal writes a compensating row rather than deleting history.
        mvc.perform(as(admin, post("/api/v1/moderation/reviews/{id}", completionId))
                .content("{\"decision\":\"REVERSE\",\"notes\":\"stock photo\"}")).andExpect(status().isOk());
        assertThat(totalXp(player.id())).isZero();
        assertThat(jdbc.sql("select amount from xp_transactions where completion_id = ? order by id").param(completionId)
                .query(Integer.class).list()).containsExactly(50, -50);
    }

    @Test
    void sharingEvidenceMakesAPublicCopy() throws Exception {
        var player = register();
        long id = challengeId("leak-hunt");
        mvc.perform(as(player, post("/api/v1/me/challenges")).content("{\"challengeId\":" + id + "}")).andExpect(status().isCreated());
        long media = uploadEvidence(player);
        long completion = body(mvc.perform(as(player, post("/api/v1/me/challenges/{id}/completions", id))
                .content("{\"mediaIds\":[" + media + "]}")).andExpect(status().isCreated())).get("id").asLong();
        var post = body(mvc.perform(as(player, post("/api/v1/posts"))
                        .content("{\"completionId\":" + completion + ",\"body\":\"No leaks!\",\"mediaIds\":[" + media + "]}"))
                .andExpect(status().isCreated())
                .andExpect(jsonPath("$.xpEarned").value(10))
                .andExpect(jsonPath("$.challenge.slug").value("leak-hunt")));
        long publicMedia = post.get("media").get(0).get("id").asLong();
        assertThat(publicMedia).isNotEqualTo(media);
        mvc.perform(get("/api/v1/media/{id}", publicMedia)).andExpect(status().isOk());
        mvc.perform(get("/api/v1/media/{id}", media)).andExpect(status().isNotFound());
        // One post per completion.
        mvc.perform(as(player, post("/api/v1/posts")).content("{\"completionId\":" + completion + ",\"body\":\"again\"}"))
                .andExpect(status().isConflict());
    }

    @Test
    void blocksHideContentBothWays() throws Exception {
        var alice = register();
        var bob = register();
        long postId = body(mvc.perform(as(alice, post("/api/v1/posts")).content("{\"body\":\"Hello from the forest\"}"))
                .andExpect(status().isCreated())).get("id").asLong();
        mvc.perform(as(bob, get("/api/v1/feed"))).andExpect(jsonPath("$.items[?(@.id == " + postId + ")]").exists());

        mvc.perform(as(bob, post("/api/v1/users/{id}/block", alice.id()))).andExpect(status().isNoContent());
        mvc.perform(as(bob, get("/api/v1/feed"))).andExpect(jsonPath("$.items[?(@.id == " + postId + ")]").doesNotExist());
        mvc.perform(as(bob, post("/api/v1/posts/{id}/comments", postId)).content("{\"body\":\"hi\"}"))
                .andExpect(status().isNotFound());
        // Anonymous visitors still see public posts.
        mvc.perform(get("/api/v1/feed")).andExpect(jsonPath("$.items[?(@.id == " + postId + ")]").exists());
    }

    @Test
    void reportsAutoHideAfterThreeReporters() throws Exception {
        var author = register();
        long postId = body(mvc.perform(as(author, post("/api/v1/posts")).content("{\"body\":\"Buy cheap stuff here\"}"))
                .andExpect(status().isCreated())).get("id").asLong();
        for (int i = 0; i < 3; i++) {
            var reporter = register();
            mvc.perform(as(reporter, post("/api/v1/reports"))
                    .content("{\"targetType\":\"POST\",\"targetId\":" + postId + ",\"reason\":\"SPAM\"}"))
                    .andExpect(status().isNoContent());
        }
        mvc.perform(get("/api/v1/posts/{id}", postId)).andExpect(status().isNotFound());

        var mod = registerWithRole("MODERATOR");
        mvc.perform(as(mod, get("/api/v1/moderation/reports")))
                .andExpect(jsonPath("$[?(@.targetId == " + postId + ")].reportCount").value(3));
        mvc.perform(as(mod, post("/api/v1/moderation/resolve"))
                .content("{\"targetType\":\"POST\",\"targetId\":" + postId + ",\"action\":\"DISMISS\"}"))
                .andExpect(status().isNoContent());
        mvc.perform(get("/api/v1/posts/{id}", postId)).andExpect(status().isOk());
    }
}
