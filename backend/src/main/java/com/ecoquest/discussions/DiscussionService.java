package com.ecoquest.discussions;

import com.ecoquest.catalog.CatalogModels.ChallengeBrief;
import com.ecoquest.catalog.CatalogService;
import com.ecoquest.community.Authors;
import com.ecoquest.community.CommunityModels.AuthorView;
import com.ecoquest.community.CommunityModels.CategoryRef;
import com.ecoquest.identity.IdentityEvents.UserDeleted;
import com.ecoquest.identity.IdentityService;
import com.ecoquest.progression.ProgressionModels.Activity;
import com.ecoquest.progression.ProgressionService;
import com.ecoquest.shared.ApiException;
import com.ecoquest.shared.CursorPage;
import java.time.Instant;
import java.util.List;
import java.util.Map;
import java.util.Objects;
import java.util.Set;
import org.springframework.context.ApplicationEventPublisher;
import org.springframework.context.event.EventListener;
import org.springframework.jdbc.core.simple.JdbcClient;
import org.springframework.stereotype.Service;
import org.springframework.transaction.annotation.Transactional;

/** Public API of the discussions module: topic boards per ecological category, separate from progress posts. */
@Service
public class DiscussionService {

    public static final List<String> KINDS = List.of("QUESTION", "GUIDE", "EXPERIENCE", "LOCAL");

    public record TopicView(long id, CategoryRef category, AuthorView author, String kind, String title, String body,
                            ChallengeBrief challenge, int replyCount, Instant lastActivityAt, Instant createdAt,
                            boolean mine) {}

    public record ReplyView(long id, long topicId, Long parentId, AuthorView author, String body, Instant createdAt,
                            boolean mine) {}

    public record TopicDetail(TopicView topic, List<ReplyView> replies) {}

    public record ReplyCreated(long replyId, long topicId, long topicAuthorId, long replierId, Long parentAuthorId) {}

    record TopicRow(long id, long categoryId, long authorId, String kind, String title, String body, Long challengeId,
                    int replyCount, Instant lastActivityAt, Instant createdAt) {}

    private final JdbcClient jdbc;
    private final Authors authors;
    private final CatalogService catalog;
    private final IdentityService identity;
    private final ProgressionService progression;
    private final ApplicationEventPublisher events;

    DiscussionService(JdbcClient jdbc, Authors authors, CatalogService catalog, IdentityService identity,
                      ProgressionService progression, ApplicationEventPublisher events) {
        this.jdbc = jdbc;
        this.authors = authors;
        this.catalog = catalog;
        this.identity = identity;
        this.progression = progression;
        this.events = events;
    }

    @Transactional(readOnly = true)
    public CursorPage<TopicView> topics(Long viewerId, String categorySlug, String kind, Long before, int limit) {
        var hidden = identity.hiddenUserIds(viewerId);
        var rows = jdbc.sql("""
                select t.id, t.category_id, t.author_id, t.kind, t.title, t.body, t.challenge_id, t.reply_count,
                       t.last_activity_at, t.created_at
                from discussion_topics t join users u on u.id = t.author_id
                where t.status = 'VISIBLE' and u.status = 'ACTIVE' and t.id < :before
                  and t.author_id not in (:hidden)
                  and (:cat = '' or t.category_id = (select id from categories where slug = :cat))
                  and (:kind = '' or t.kind = :kind)
                order by t.id desc limit :limit""")
                .param("before", before == null ? Long.MAX_VALUE : before)
                .param("hidden", hidden.isEmpty() ? Set.of(-1L) : hidden)
                .param("cat", categorySlug == null ? "" : categorySlug)
                .param("kind", kind == null ? "" : kind.toUpperCase())
                .param("limit", limit + 1)
                .query(TopicRow.class).list();
        return CursorPage.of(views(rows, viewerId), limit, TopicView::id);
    }

    @Transactional(readOnly = true)
    public TopicDetail topic(long id, Long viewerId) {
        var row = row(id);
        if (row == null || identity.hiddenUserIds(viewerId).contains(row.authorId())) throw ApiException.notFound("Topic");
        var hidden = identity.hiddenUserIds(viewerId);
        record R(long id, Long parentId, long authorId, String body, Instant createdAt) {}
        var replies = jdbc.sql("""
                select r.id, r.parent_id, r.author_id, r.body, r.created_at from discussion_replies r
                join users u on u.id = r.author_id
                where r.topic_id = ? and r.status = 'VISIBLE' and u.status = 'ACTIVE' order by r.id limit 500""")
                .param(id).query(R.class).list().stream().filter(r -> !hidden.contains(r.authorId())).toList();
        var authorMap = authors.of(replies.stream().map(R::authorId).distinct().toList());
        return new TopicDetail(views(List.of(row), viewerId).getFirst(),
                replies.stream().map(r -> new ReplyView(r.id(), id, r.parentId(), authorMap.get(r.authorId()), r.body(),
                        r.createdAt(), viewerId != null && viewerId == r.authorId())).toList());
    }

    @Transactional
    public TopicView create(long userId, String categorySlug, String kind, String title, String body, Long challengeId) {
        var category = catalog.categoryBySlug(categorySlug).filter(c -> c.active())
                .orElseThrow(() -> ApiException.badRequest("bad_category", "Unknown category"));
        if (!KINDS.contains(kind)) throw ApiException.badRequest("bad_kind", "Unknown topic type");
        if (challengeId != null) {
            var def = catalog.get(challengeId);
            if (!"PUBLISHED".equals(def.status())) throw ApiException.badRequest("bad_challenge", "Unknown challenge");
        }
        long id = jdbc.sql("""
                insert into discussion_topics (category_id, author_id, kind, title, body, challenge_id)
                values (?, ?, ?, ?, ?, ?) returning id""")
                .params(category.id(), userId, kind, title.trim(), body.trim(), challengeId).query(Long.class).single();
        progression.recordActivity(userId, Activity.DISCUSSION_POSTED);
        return views(List.of(row(id)), userId).getFirst();
    }

    @Transactional
    public ReplyView reply(long userId, long topicId, String body, Long parentId) {
        var topic = row(topicId);
        if (topic == null || identity.isBlockedEitherWay(userId, topic.authorId())) throw ApiException.notFound("Topic");
        Long parent = parentId;
        Long parentAuthor = null;
        if (parentId != null) {
            record P(long topicId, Long parentId, long authorId) {}
            var p = jdbc.sql("select topic_id, parent_id, author_id from discussion_replies where id = ? and status = 'VISIBLE'")
                    .param(parentId).query(P.class).optional().orElseThrow(() -> ApiException.notFound("Reply"));
            if (p.topicId() != topicId) throw ApiException.badRequest("bad_parent", "That reply belongs to another topic");
            parent = p.parentId() != null ? p.parentId() : parentId;
            parentAuthor = p.authorId();
        }
        long id = jdbc.sql("insert into discussion_replies (topic_id, parent_id, author_id, body) values (?, ?, ?, ?) returning id")
                .params(topicId, parent, userId, body.trim()).query(Long.class).single();
        jdbc.sql("update discussion_topics set reply_count = reply_count + 1, last_activity_at = now() where id = ?").param(topicId).update();
        progression.recordActivity(userId, Activity.COMMENT_WRITTEN);
        events.publishEvent(new ReplyCreated(id, topicId, topic.authorId(), userId, parentAuthor));
        return new ReplyView(id, topicId, parent, authors.of(List.of(userId)).get(userId), body.trim(), Instant.now(), true);
    }

    @Transactional
    public void deleteTopic(long userId, long topicId) {
        if (jdbc.sql("update discussion_topics set status = 'REMOVED' where id = ? and author_id = ?").params(topicId, userId).update() == 0) {
            throw ApiException.notFound("Topic");
        }
    }

    @Transactional
    public void deleteReply(long userId, long replyId) {
        var topicId = jdbc.sql("update discussion_replies set status = 'REMOVED' where id = ? and author_id = ? returning topic_id")
                .params(replyId, userId).query(Long.class).optional().orElseThrow(() -> ApiException.notFound("Reply"));
        recount(topicId);
    }

    private void recount(long topicId) {
        jdbc.sql("update discussion_topics set reply_count = (select count(*) from discussion_replies where topic_id = ? and status = 'VISIBLE') where id = ?")
                .params(topicId, topicId).update();
    }

    // ---- moderation hooks -----------------------------------------------------------------

    public Long authorOf(String targetType, long id) {
        String table = "TOPIC".equals(targetType) ? "discussion_topics" : "discussion_replies";
        return jdbc.sql("select author_id from " + table + " where id = ?").param(id).query(Long.class).optional().orElse(null);
    }

    public String excerpt(String targetType, long id) {
        String sql = "TOPIC".equals(targetType)
                ? "select left(title || ': ' || body, 280) from discussion_topics where id = ?"
                : "select left(body, 280) from discussion_replies where id = ?";
        return jdbc.sql(sql).param(id).query(String.class).optional().orElse(null);
    }

    @Transactional
    public void setStatus(String targetType, long id, String status) {
        if ("TOPIC".equals(targetType)) {
            jdbc.sql("update discussion_topics set status = ? where id = ?").params(status, id).update();
        } else {
            jdbc.sql("update discussion_replies set status = ? where id = ? returning topic_id").params(status, id)
                    .query(Long.class).optional().ifPresent(this::recount);
        }
    }

    @EventListener
    void onUserDeleted(UserDeleted e) {
        jdbc.sql("update discussion_topics set status = 'REMOVED' where author_id = ?").param(e.userId()).update();
        jdbc.sql("update discussion_replies set status = 'REMOVED' where author_id = ? returning topic_id")
                .param(e.userId()).query(Long.class).list().stream().distinct().forEach(this::recount);
    }

    private TopicRow row(long id) {
        return jdbc.sql("""
                select id, category_id, author_id, kind, title, body, challenge_id, reply_count, last_activity_at, created_at
                from discussion_topics where id = ? and status = 'VISIBLE'""")
                .param(id).query(TopicRow.class).optional().orElse(null);
    }

    private List<TopicView> views(List<TopicRow> rows, Long viewerId) {
        var authorMap = authors.of(rows.stream().map(TopicRow::authorId).distinct().toList());
        var cats = authors.categories();
        Map<Long, ChallengeBrief> briefs = catalog.briefs(rows.stream().map(TopicRow::challengeId).filter(Objects::nonNull).toList());
        return rows.stream().map(r -> new TopicView(r.id(), cats.get(r.categoryId()), authorMap.get(r.authorId()), r.kind(),
                r.title(), r.body(), r.challengeId() == null ? null : briefs.get(r.challengeId()), r.replyCount(),
                r.lastActivityAt(), r.createdAt(), viewerId != null && viewerId == r.authorId())).toList();
    }
}
