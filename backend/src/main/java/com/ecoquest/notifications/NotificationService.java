package com.ecoquest.notifications;

import com.ecoquest.catalog.CatalogService;
import com.ecoquest.community.CommunityModels.Events.CommentCreated;
import com.ecoquest.community.CommunityModels.Events.Followed;
import com.ecoquest.community.CommunityModels.Events.Reacted;
import com.ecoquest.discussions.DiscussionService.ReplyCreated;
import com.ecoquest.identity.IdentityService;
import com.ecoquest.moderation.ModerationService.ContentModerated;
import com.ecoquest.progression.ProgressionEvents.AchievementUnlocked;
import com.ecoquest.progression.ProgressionEvents.LevelReached;
import com.ecoquest.quests.QuestEvents.CompletionApproved;
import com.ecoquest.quests.QuestEvents.CompletionRejected;
import com.ecoquest.quests.QuestEvents.CompletionReversed;
import com.ecoquest.shared.CursorPage;
import java.time.Instant;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;
import org.springframework.jdbc.core.simple.JdbcClient;
import org.springframework.modulith.events.ApplicationModuleListener;
import org.springframework.stereotype.Service;
import org.springframework.transaction.annotation.Transactional;
import tools.jackson.core.type.TypeReference;
import tools.jackson.databind.json.JsonMapper;

/**
 * In-app notifications. Listeners run asynchronously after the triggering transaction commits; the event
 * publication registry retries them if the app stops before they finish.
 */
@Service
class NotificationService {

    record NotificationView(long id, String type, Map<String, Object> payload, Instant createdAt, boolean read) {}

    private final JdbcClient jdbc;
    private final JsonMapper json;
    private final IdentityService identity;
    private final CatalogService catalog;

    NotificationService(JdbcClient jdbc, JsonMapper json, IdentityService identity, CatalogService catalog) {
        this.jdbc = jdbc;
        this.json = json;
        this.identity = identity;
        this.catalog = catalog;
    }

    private void notify(long userId, String type, Map<String, Object> payload) {
        jdbc.sql("insert into notifications (user_id, type, payload) values (?, ?, ?)")
                .params(userId, type, json.writeValueAsString(payload)).update();
    }

    private Map<String, Object> actor(long userId) {
        Map<String, Object> m = new LinkedHashMap<>();
        identity.summary(userId).ifPresent(u -> {
            m.put("actorUsername", u.username());
            m.put("actorName", u.displayName());
        });
        return m;
    }

    @ApplicationModuleListener
    void on(LevelReached e) {
        notify(e.userId(), "LEVEL_UP", Map.of("level", e.level(), "tier", e.tier()));
    }

    @ApplicationModuleListener
    void on(AchievementUnlocked e) {
        notify(e.userId(), "ACHIEVEMENT", Map.of("code", e.code(), "name", e.name()));
    }

    @ApplicationModuleListener
    void on(CompletionApproved e) {
        if (e.reviewed()) {
            notify(e.userId(), "REVIEW_APPROVED", Map.of("challengeId", e.challengeId(),
                    "challengeTitle", catalog.get(e.challengeId()).title(), "xp", e.xp(), "completionId", e.completionId()));
        }
    }

    @ApplicationModuleListener
    void on(CompletionRejected e) {
        var p = new LinkedHashMap<String, Object>(Map.of("challengeId", e.challengeId(),
                "challengeTitle", catalog.get(e.challengeId()).title()));
        if (e.reason() != null) p.put("reason", e.reason());
        notify(e.userId(), "REVIEW_REJECTED", p);
    }

    @ApplicationModuleListener
    void on(CompletionReversed e) {
        var p = new LinkedHashMap<String, Object>(Map.of("challengeId", e.challengeId(),
                "challengeTitle", catalog.get(e.challengeId()).title()));
        if (e.reason() != null) p.put("reason", e.reason());
        notify(e.userId(), "COMPLETION_REVERSED", p);
    }

    @ApplicationModuleListener
    void on(CommentCreated e) {
        if (e.postAuthorId() != e.commenterId()) {
            var p = actor(e.commenterId());
            p.put("postId", e.postId());
            notify(e.postAuthorId(), "COMMENT", p);
        }
        if (e.parentAuthorId() != null && e.parentAuthorId() != e.commenterId() && e.parentAuthorId() != e.postAuthorId()) {
            var p = actor(e.commenterId());
            p.put("postId", e.postId());
            notify(e.parentAuthorId(), "COMMENT_REPLY", p);
        }
    }

    @ApplicationModuleListener
    void on(ReplyCreated e) {
        if (e.topicAuthorId() != e.replierId()) {
            var p = actor(e.replierId());
            p.put("topicId", e.topicId());
            notify(e.topicAuthorId(), "DISCUSSION_REPLY", p);
        }
        if (e.parentAuthorId() != null && e.parentAuthorId() != e.replierId() && e.parentAuthorId() != e.topicAuthorId()) {
            var p = actor(e.replierId());
            p.put("topicId", e.topicId());
            notify(e.parentAuthorId(), "DISCUSSION_REPLY", p);
        }
    }

    @ApplicationModuleListener
    void on(Followed e) {
        notify(e.followedId(), "FOLLOW", actor(e.followerId()));
    }

    @ApplicationModuleListener
    void on(Reacted e) {
        var p = actor(e.userId());
        p.put("postId", e.postId());
        p.put("reaction", e.type());
        notify(e.postAuthorId(), "REACTION", p);
    }

    @ApplicationModuleListener
    void on(ContentModerated e) {
        var p = new LinkedHashMap<String, Object>(Map.of("targetType", e.targetType(), "targetId", e.targetId(), "action", e.action()));
        if (e.reason() != null) p.put("reason", e.reason());
        notify(e.authorId(), "MODERATION", p);
    }

    // ---- inbox ----------------------------------------------------------------------------

    @Transactional(readOnly = true)
    CursorPage<NotificationView> list(long userId, Long before, int limit) {
        var rows = jdbc.sql("""
                select id, type, payload, created_at, read_at from notifications
                where user_id = ? and id < ? order by id desc limit ?""")
                .params(userId, before == null ? Long.MAX_VALUE : before, limit + 1)
                .query((rs, n) -> new NotificationView(rs.getLong(1), rs.getString(2),
                        json.readValue(rs.getString(3), new TypeReference<Map<String, Object>>() {}),
                        rs.getTimestamp(4).toInstant(), rs.getTimestamp(5) != null))
                .list();
        return CursorPage.of(rows, limit, NotificationView::id);
    }

    int unread(long userId) {
        return jdbc.sql("select count(*) from notifications where user_id = ? and read_at is null").param(userId)
                .query(Integer.class).single();
    }

    @Transactional
    void markRead(long userId, List<Long> ids) {
        if (ids == null || ids.isEmpty()) {
            jdbc.sql("update notifications set read_at = now() where user_id = ? and read_at is null").param(userId).update();
        } else {
            jdbc.sql("update notifications set read_at = now() where user_id = :u and id in (:ids) and read_at is null")
                    .param("u", userId).param("ids", ids).update();
        }
    }
}
