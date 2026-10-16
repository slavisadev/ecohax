package com.ecoquest.community;

import com.ecoquest.catalog.CatalogService;
import com.ecoquest.community.CommunityModels.CommentView;
import com.ecoquest.community.CommunityModels.Events.CommentCreated;
import com.ecoquest.community.CommunityModels.Events.Followed;
import com.ecoquest.community.CommunityModels.Events.PostPublished;
import com.ecoquest.community.CommunityModels.Events.Reacted;
import com.ecoquest.community.CommunityModels.JournalRef;
import com.ecoquest.community.CommunityModels.JournalView;
import com.ecoquest.community.CommunityModels.PostView;
import com.ecoquest.community.CommunityModels.ProfileView;
import com.ecoquest.identity.IdentityEvents.UserDeleted;
import com.ecoquest.identity.IdentityService;
import com.ecoquest.media.MediaService;
import com.ecoquest.progression.ProgressionModels.Activity;
import com.ecoquest.progression.ProgressionService;
import com.ecoquest.quests.QuestService;
import com.ecoquest.shared.ApiException;
import com.ecoquest.shared.CursorPage;
import java.sql.ResultSet;
import java.sql.SQLException;
import java.time.Instant;
import java.util.ArrayList;
import java.util.HashMap;
import java.util.HashSet;
import java.util.List;
import java.util.Map;
import java.util.Objects;
import java.util.Set;
import org.springframework.context.ApplicationEventPublisher;
import org.springframework.context.event.EventListener;
import org.springframework.jdbc.core.simple.JdbcClient;
import org.springframework.stereotype.Service;
import org.springframework.transaction.annotation.Transactional;

/**
 * Public API of the community module. Posts wrap completed real-world actions; nothing here grants XP.
 */
@Service
public class CommunityService {

    public static final List<String> REACTIONS = List.of("LIKE", "INSPIRED", "CHEER");

    record PostRow(long id, long authorId, Long completionId, Long challengeId, Long categoryId, Long journalId,
                   Integer xpEarned, String body, String visibility, String status, int commentCount,
                   int reactionCount, Instant createdAt) {}

    private final JdbcClient jdbc;
    private final Authors authors;
    private final IdentityService identity;
    private final QuestService quests;
    private final MediaService media;
    private final CatalogService catalog;
    private final ProgressionService progression;
    private final ApplicationEventPublisher events;

    CommunityService(JdbcClient jdbc, Authors authors, IdentityService identity, QuestService quests, MediaService media,
                     CatalogService catalog, ProgressionService progression, ApplicationEventPublisher events) {
        this.jdbc = jdbc;
        this.authors = authors;
        this.identity = identity;
        this.quests = quests;
        this.media = media;
        this.catalog = catalog;
        this.progression = progression;
        this.events = events;
    }

    // ---- posts ----------------------------------------------------------------------------

    @Transactional
    public PostView createPost(long userId, Long completionId, Long journalId, Long categoryId, String body,
                               List<Long> mediaIds, String visibility) {
        String vis = visibility == null ? "PUBLIC" : visibility;
        if (!vis.equals("PUBLIC") && !vis.equals("FOLLOWERS")) {
            throw ApiException.badRequest("bad_visibility", "Visibility must be PUBLIC or FOLLOWERS");
        }
        Long challengeId = null;
        Integer xp = null;
        Long category = categoryId;
        if (completionId != null) {
            var info = quests.completionInfo(completionId);
            if (info.userId() != userId) throw ApiException.notFound("Completion");
            if (!"APPROVED".equals(info.status())) {
                throw ApiException.unprocessable("not_approved", "You can share a completion once it is approved");
            }
            boolean shared = jdbc.sql("select exists(select 1 from posts where completion_id = ?)").param(completionId)
                    .query(Boolean.class).single();
            if (shared) throw ApiException.conflict("already_shared", "You already shared this completion");
            challengeId = info.challengeId();
            xp = info.xpReward();
            category = info.categoryId();
        }
        if (journalId != null) {
            long owner = jdbc.sql("select owner_id from journals where id = ?").param(journalId).query(Long.class)
                    .optional().orElseThrow(() -> ApiException.notFound("Journal"));
            if (owner != userId) throw ApiException.notFound("Journal");
        }
        if (category != null && !catalog.categoriesById().containsKey(category)) {
            throw ApiException.badRequest("bad_category", "Unknown category");
        }
        var photos = media.requireReadyOwned(userId, mediaIds);
        if (completionId == null && journalId == null && (body == null || body.isBlank())) {
            throw ApiException.badRequest("empty_post", "Write something or attach a completion");
        }
        long postId = jdbc.sql("""
                insert into posts (author_id, completion_id, challenge_id, category_id, journal_id, xp_earned, body, visibility)
                values (?, ?, ?, ?, ?, ?, ?, ?) returning id""")
                .params(userId, completionId, challengeId, category, journalId, xp, body == null ? "" : body.trim(), vis)
                .query(Long.class).single();
        for (int i = 0; i < photos.size(); i++) {
            // Private evidence is never exposed directly: sharing makes a separate public copy.
            long publicId = media.publicCopy(userId, photos.get(i));
            jdbc.sql("insert into post_media (post_id, media_id, position) values (?, ?, ?)").params(postId, publicId, i).update();
        }
        progression.recordActivity(userId, Activity.POST_SHARED);
        events.publishEvent(new PostPublished(postId, userId));
        return post(postId, userId);
    }

    @Transactional
    public void deletePost(long userId, long postId) {
        int n = jdbc.sql("update posts set status = 'REMOVED' where id = ? and author_id = ?").params(postId, userId).update();
        if (n == 0) throw ApiException.notFound("Post");
    }

    @Transactional(readOnly = true)
    public PostView post(long postId, Long viewerId) {
        var rows = visiblePosts(viewerId, "p.id = :id", Map.of("id", postId), null, 1);
        if (rows.isEmpty()) throw ApiException.notFound("Post");
        return toViews(rows, viewerId).getFirst();
    }

    @Transactional(readOnly = true)
    public CursorPage<PostView> feed(Long viewerId, String scope, String categorySlug, Long before, int limit) {
        var where = new StringBuilder("true");
        Map<String, Object> params = new HashMap<>();
        if ("following".equals(scope)) {
            if (viewerId == null) return new CursorPage<>(List.of(), null);
            where.append(" and (p.author_id = :viewer or p.author_id in (select followed_id from follows where follower_id = :viewer))");
        }
        if (categorySlug != null && !categorySlug.isBlank()) {
            where.append(" and p.category_id = (select id from categories where slug = :cat)");
            params.put("cat", categorySlug);
        }
        var rows = visiblePosts(viewerId, where.toString(), params, before, limit + 1);
        return CursorPage.of(toViews(rows, viewerId), limit, PostView::id);
    }

    @Transactional(readOnly = true)
    public CursorPage<PostView> userPosts(String username, Long viewerId, Long before, int limit) {
        var user = identity.findByUsername(username).orElseThrow(() -> ApiException.notFound("User"));
        var rows = visiblePosts(viewerId, "p.author_id = :author", Map.of("author", user.id()), before, limit + 1);
        return CursorPage.of(toViews(rows, viewerId), limit, PostView::id);
    }

    /**
     * Single source of truth for post visibility: visible status, PUBLIC or own or followed-for-FOLLOWERS,
     * author account not deleted, and no block in either direction.
     */
    private List<PostRow> visiblePosts(Long viewerId, String extraWhere, Map<String, Object> extraParams, Long before,
                                       int limit) {
        Map<String, Object> params = new HashMap<>(extraParams);
        params.put("viewer", viewerId == null ? -1L : viewerId);
        params.put("before", before == null ? Long.MAX_VALUE : before);
        params.put("limit", limit);
        var hidden = identity.hiddenUserIds(viewerId);
        params.put("hidden", hidden.isEmpty() ? Set.of(-1L) : hidden);
        return jdbc.sql("""
                select p.id, p.author_id, p.completion_id, p.challenge_id, p.category_id, p.journal_id, p.xp_earned,
                       p.body, p.visibility, p.status, p.comment_count, p.reaction_count, p.created_at
                from posts p join users u on u.id = p.author_id
                where p.status = 'VISIBLE' and u.status = 'ACTIVE' and p.id < :before
                  and p.author_id not in (:hidden)
                  and (p.visibility = 'PUBLIC' or p.author_id = :viewer
                       or exists (select 1 from follows f where f.follower_id = :viewer and f.followed_id = p.author_id))
                """ + " and " + extraWhere + " order by p.id desc limit :limit")
                .params(params).query(CommunityService::postRow).list();
    }

    private static PostRow postRow(ResultSet rs, int n) throws SQLException {
        return new PostRow(rs.getLong(1), rs.getLong(2), rs.getObject(3, Long.class), rs.getObject(4, Long.class),
                rs.getObject(5, Long.class), rs.getObject(6, Long.class), rs.getObject(7, Integer.class), rs.getString(8),
                rs.getString(9), rs.getString(10), rs.getInt(11), rs.getInt(12), rs.getTimestamp(13).toInstant());
    }

    private List<PostView> toViews(List<PostRow> rows, Long viewerId) {
        if (rows.isEmpty()) return List.of();
        var postIds = rows.stream().map(PostRow::id).toList();
        var authorMap = authors.of(rows.stream().map(PostRow::authorId).distinct().toList());
        var cats = authors.categories();
        var briefs = catalog.briefs(rows.stream().map(PostRow::challengeId).filter(Objects::nonNull).toList());
        Map<Long, List<Long>> mediaIds = new HashMap<>();
        jdbc.sql("select post_id, media_id from post_media where post_id in (:ids) order by position")
                .param("ids", postIds)
                .query((rs, n) -> mediaIds.computeIfAbsent(rs.getLong(1), k -> new ArrayList<>()).add(rs.getLong(2)))
                .list();
        var mediaViews = media.views(mediaIds.values().stream().flatMap(List::stream).toList());
        Map<Long, String> mine = new HashMap<>();
        if (viewerId != null) {
            jdbc.sql("select target_id, reaction_type from reactions where user_id = :u and target_type = 'POST' and target_id in (:ids)")
                    .param("u", viewerId).param("ids", postIds)
                    .query((rs, n) -> mine.put(rs.getLong(1), rs.getString(2))).list();
        }
        Map<Long, JournalRef> journals = new HashMap<>();
        var journalIds = rows.stream().map(PostRow::journalId).filter(Objects::nonNull).distinct().toList();
        if (!journalIds.isEmpty()) {
            jdbc.sql("select id, title from journals where id in (:ids)").param("ids", journalIds)
                    .query((rs, n) -> journals.put(rs.getLong(1), new JournalRef(rs.getLong(1), rs.getString(2)))).list();
        }
        return rows.stream().map(r -> new PostView(r.id(), authorMap.get(r.authorId()), r.body(), r.visibility(), r.status(),
                r.categoryId() == null ? null : cats.get(r.categoryId()),
                r.challengeId() == null ? null : briefs.get(r.challengeId()), r.xpEarned(),
                r.journalId() == null ? null : journals.get(r.journalId()),
                mediaIds.getOrDefault(r.id(), List.of()).stream().map(mediaViews::get).filter(Objects::nonNull).toList(),
                r.commentCount(), r.reactionCount(), mine.get(r.id()), r.createdAt(),
                viewerId != null && viewerId == r.authorId())).toList();
    }

    // ---- comments -------------------------------------------------------------------------

    @Transactional(readOnly = true)
    public List<CommentView> comments(long postId, Long viewerId) {
        post(postId, viewerId);
        var hidden = identity.hiddenUserIds(viewerId);
        record Row(long id, Long parentId, long authorId, String body, Instant createdAt) {}
        var rows = jdbc.sql("""
                select c.id, c.parent_id, c.author_id, c.body, c.created_at from comments c join users u on u.id = c.author_id
                where c.post_id = ? and c.status = 'VISIBLE' and u.status = 'ACTIVE' order by c.id limit 500""")
                .param(postId).query(Row.class).list().stream().filter(r -> !hidden.contains(r.authorId())).toList();
        var authorMap = authors.of(rows.stream().map(Row::authorId).distinct().toList());
        return rows.stream().map(r -> new CommentView(r.id(), postId, r.parentId(), authorMap.get(r.authorId()), r.body(),
                r.createdAt(), viewerId != null && viewerId == r.authorId())).toList();
    }

    @Transactional
    public CommentView addComment(long userId, long postId, String body, Long parentId) {
        var post = post(postId, userId);
        if (identity.isBlockedEitherWay(userId, post.author().id())) throw ApiException.notFound("Post");
        Long parentAuthor = null;
        Long parent = parentId;
        if (parentId != null) {
            record P(long postId, Long parentId, long authorId) {}
            var p = jdbc.sql("select post_id, parent_id, author_id from comments where id = ? and status = 'VISIBLE'")
                    .param(parentId).query(P.class).optional().orElseThrow(() -> ApiException.notFound("Comment"));
            if (p.postId() != postId) throw ApiException.badRequest("bad_parent", "That reply belongs to another post");
            // Threads are one level deep: replying to a reply attaches to the same thread.
            parent = p.parentId() != null ? p.parentId() : parentId;
            parentAuthor = p.authorId();
        }
        long id = jdbc.sql("insert into comments (post_id, parent_id, author_id, body) values (?, ?, ?, ?) returning id")
                .params(postId, parent, userId, body.trim()).query(Long.class).single();
        jdbc.sql("update posts set comment_count = comment_count + 1 where id = ?").param(postId).update();
        progression.recordActivity(userId, Activity.COMMENT_WRITTEN);
        events.publishEvent(new CommentCreated(id, postId, post.author().id(), userId, parentAuthor));
        var author = authors.of(List.of(userId)).get(userId);
        return new CommentView(id, postId, parent, author, body.trim(), Instant.now(), true);
    }

    @Transactional
    public void deleteComment(long userId, long commentId) {
        var postId = jdbc.sql("update comments set status = 'REMOVED' where id = ? and author_id = ? and status = 'VISIBLE' returning post_id")
                .params(commentId, userId).query(Long.class).optional().orElseThrow(() -> ApiException.notFound("Comment"));
        recountComments(postId);
    }

    private void recountComments(long postId) {
        jdbc.sql("update posts set comment_count = (select count(*) from comments where post_id = ? and status = 'VISIBLE') where id = ?")
                .params(postId, postId).update();
    }

    // ---- reactions ------------------------------------------------------------------------

    @Transactional
    public PostView react(long userId, long postId, String type) {
        if (!REACTIONS.contains(type)) throw ApiException.badRequest("bad_reaction", "Unknown reaction");
        var post = post(postId, userId);
        int inserted = jdbc.sql("""
                insert into reactions (user_id, target_type, target_id, reaction_type) values (?, 'POST', ?, ?)
                on conflict (user_id, target_type, target_id) do update set reaction_type = excluded.reaction_type
                returning (xmax = 0)::int""").params(userId, postId, type).query(Integer.class).single();
        recountReactions(postId);
        if (inserted == 1 && post.author().id() != userId) {
            events.publishEvent(new Reacted(postId, post.author().id(), userId, type));
        }
        return post(postId, userId);
    }

    @Transactional
    public PostView unreact(long userId, long postId) {
        jdbc.sql("delete from reactions where user_id = ? and target_type = 'POST' and target_id = ?").params(userId, postId).update();
        recountReactions(postId);
        return post(postId, userId);
    }

    private void recountReactions(long postId) {
        jdbc.sql("update posts set reaction_count = (select count(*) from reactions where target_type = 'POST' and target_id = ?) where id = ?")
                .params(postId, postId).update();
    }

    // ---- follows --------------------------------------------------------------------------

    @Transactional
    public void follow(long userId, String username) {
        var target = identity.findByUsername(username).orElseThrow(() -> ApiException.notFound("User"));
        if (target.id() == userId) throw ApiException.badRequest("self_follow", "You cannot follow yourself");
        if (identity.isBlockedEitherWay(userId, target.id())) throw ApiException.notFound("User");
        int n = jdbc.sql("insert into follows (follower_id, followed_id) values (?, ?) on conflict do nothing")
                .params(userId, target.id()).update();
        if (n > 0) events.publishEvent(new Followed(userId, target.id()));
    }

    @Transactional
    public void unfollow(long userId, String username) {
        identity.findByUsername(username).ifPresent(t ->
                jdbc.sql("delete from follows where follower_id = ? and followed_id = ?").params(userId, t.id()).update());
    }

    public List<CommunityModels.AuthorView> follows(String username, boolean followers) {
        var user = identity.findByUsername(username).orElseThrow(() -> ApiException.notFound("User"));
        var ids = jdbc.sql(followers
                        ? "select follower_id from follows where followed_id = ? order by created_at desc limit 200"
                        : "select followed_id from follows where follower_id = ? order by created_at desc limit 200")
                .param(user.id()).query(Long.class).list();
        var map = authors.of(ids);
        return ids.stream().map(map::get).toList();
    }

    // ---- journals -------------------------------------------------------------------------

    @Transactional
    public JournalView createJournal(long userId, String title, String description, Long categoryId) {
        long id = jdbc.sql("insert into journals (owner_id, category_id, title, description) values (?, ?, ?, ?) returning id")
                .params(userId, categoryId, title.trim(), description == null ? "" : description.trim())
                .query(Long.class).single();
        return journals("j.id = ?", id).getFirst();
    }

    public List<JournalView> journalsOf(long ownerId) {
        return journals("j.owner_id = ?", ownerId);
    }

    public JournalView journal(long id) {
        var list = journals("j.id = ?", id);
        if (list.isEmpty()) throw ApiException.notFound("Journal");
        return list.getFirst();
    }

    @Transactional(readOnly = true)
    public CursorPage<PostView> journalPosts(long journalId, Long viewerId, Long before, int limit) {
        journal(journalId);
        var rows = visiblePosts(viewerId, "p.journal_id = :j", Map.of("j", journalId), before, limit + 1);
        return CursorPage.of(toViews(rows, viewerId), limit, PostView::id);
    }

    private List<JournalView> journals(String where, long param) {
        record Row(long id, long ownerId, Long categoryId, String title, String description, Instant createdAt, int postCount) {}
        var rows = jdbc.sql("""
                select j.id, j.owner_id, j.category_id, j.title, j.description, j.created_at,
                  (select count(*) from posts p where p.journal_id = j.id and p.status = 'VISIBLE')::int as post_count
                from journals j join users u on u.id = j.owner_id where u.status = 'ACTIVE'""" + " and " + where + " order by j.id desc")
                .param(param).query(Row.class).list();
        var authorMap = authors.of(rows.stream().map(Row::ownerId).distinct().toList());
        var cats = authors.categories();
        return rows.stream().map(r -> new JournalView(r.id(), authorMap.get(r.ownerId()), r.title(), r.description(),
                r.categoryId() == null ? null : cats.get(r.categoryId()), r.createdAt(), r.postCount())).toList();
    }

    // ---- public profile -------------------------------------------------------------------

    @Transactional(readOnly = true)
    public ProfileView profile(String username, Long viewerId) {
        var user = identity.findByUsername(username).orElseThrow(() -> ApiException.notFound("User"));
        if (viewerId != null && identity.hiddenUserIds(viewerId).contains(user.id())) {
            boolean iBlocked = jdbc.sql("select exists(select 1 from user_blocks where blocker_id = ? and blocked_id = ?)")
                    .params(viewerId, user.id()).query(Boolean.class).single();
            if (!iBlocked) throw ApiException.notFound("User");
        }
        boolean isMe = viewerId != null && viewerId == user.id();
        boolean following = viewerId != null && jdbc.sql("select exists(select 1 from follows where follower_id = ? and followed_id = ?)")
                .params(viewerId, user.id()).query(Boolean.class).single();
        boolean blockedByMe = viewerId != null && jdbc.sql("select exists(select 1 from user_blocks where blocker_id = ? and blocked_id = ?)")
                .params(viewerId, user.id()).query(Boolean.class).single();
        // Private profiles show their name and character but keep progress for followers only.
        boolean restricted = "PRIVATE".equals(user.profileVisibility()) && !isMe && !following;
        String bio = jdbc.sql("select bio from user_profiles where user_id = ?").param(user.id()).query(String.class).optional().orElse(null);
        int followers = count("select count(*) from follows where followed_id = ?", user.id());
        int followingCount = count("select count(*) from follows where follower_id = ?", user.id());
        int posts = count("select count(*) from posts where author_id = ? and status = 'VISIBLE' and visibility = 'PUBLIC'", user.id());
        return new ProfileView(authors.of(List.of(user.id())).get(user.id()), restricted ? null : bio, restricted,
                restricted ? null : progression.view(user.id()), progression.showcase(user.id()),
                followers, followingCount, posts, following, blockedByMe, isMe);
    }

    private int count(String sql, long id) {
        return jdbc.sql(sql).param(id).query(Integer.class).single();
    }

    // ---- moderation hooks -----------------------------------------------------------------

    /** Returns the author of a post or comment, or null if it does not exist. */
    public Long authorOf(String targetType, long id) {
        String table = "POST".equals(targetType) ? "posts" : "comments";
        return jdbc.sql("select author_id from " + table + " where id = ?").param(id).query(Long.class).optional().orElse(null);
    }

    @Transactional
    public void setStatus(String targetType, long id, String status) {
        if ("POST".equals(targetType)) {
            jdbc.sql("update posts set status = ? where id = ?").params(status, id).update();
            if ("REMOVED".equals(status)) {
                jdbc.sql("select media_id from post_media where post_id = ?").param(id).query(Long.class).list()
                        .forEach(media::remove);
            }
        } else {
            var postId = jdbc.sql("update comments set status = ? where id = ? returning post_id").params(status, id)
                    .query(Long.class).optional();
            postId.ifPresent(this::recountComments);
        }
    }

    /** Snippet shown to moderators next to a report. */
    public String excerpt(String targetType, long id) {
        String table = "POST".equals(targetType) ? "posts" : "comments";
        return jdbc.sql("select left(body, 280) from " + table + " where id = ?").param(id).query(String.class).optional().orElse(null);
    }

    @EventListener
    void onUserDeleted(UserDeleted e) {
        jdbc.sql("update posts set status = 'REMOVED' where author_id = ?").param(e.userId()).update();
        var postIds = new HashSet<>(jdbc.sql("update comments set status = 'REMOVED' where author_id = ? returning post_id")
                .param(e.userId()).query(Long.class).list());
        postIds.forEach(this::recountComments);
        jdbc.sql("delete from follows where follower_id = :u or followed_id = :u").param("u", e.userId()).update();
        var reacted = jdbc.sql("delete from reactions where user_id = ? returning target_id").param(e.userId()).query(Long.class).list();
        new HashSet<>(reacted).forEach(this::recountReactions);
    }
}
