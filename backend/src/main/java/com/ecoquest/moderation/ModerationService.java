package com.ecoquest.moderation;

import com.ecoquest.community.Authors;
import com.ecoquest.community.CommunityModels.AuthorView;
import com.ecoquest.community.CommunityService;
import com.ecoquest.discussions.DiscussionService;
import com.ecoquest.identity.IdentityService;
import com.ecoquest.progression.ProgressionModels.AwardResult;
import com.ecoquest.quests.QuestModels.PendingReview;
import com.ecoquest.quests.QuestService;
import com.ecoquest.shared.ApiException;
import com.ecoquest.shared.AuditLog;
import java.time.Instant;
import java.util.List;
import java.util.Map;
import org.springframework.context.ApplicationEventPublisher;
import org.springframework.jdbc.core.simple.JdbcClient;
import org.springframework.stereotype.Service;
import org.springframework.transaction.annotation.Transactional;

/** Public API of the moderation module: reports, content actions, evidence review and suspensions. */
@Service
public class ModerationService {

    public static final List<String> TARGETS = List.of("POST", "COMMENT", "TOPIC", "REPLY", "USER");
    public static final List<String> REASONS = List.of("SPAM", "HARASSMENT", "INAPPROPRIATE", "MISINFORMATION", "PRIVACY", "CHEATING", "OTHER");
    static final int AUTO_HIDE_THRESHOLD = 3;

    /** Tells the author their content was hidden or removed (or restored). */
    public record ContentModerated(long authorId, String targetType, long targetId, String action, String reason) {}

    public record ReportGroup(String targetType, long targetId, String excerpt, AuthorView author, int reportCount,
                              Map<String, Integer> reasons, List<String> details, Instant firstReportedAt) {}

    public record ActionView(long id, AuthorView moderator, String targetType, long targetId, String action,
                             String reason, Instant createdAt) {}

    private final JdbcClient jdbc;
    private final CommunityService community;
    private final DiscussionService discussions;
    private final QuestService quests;
    private final IdentityService identity;
    private final Authors authors;
    private final AuditLog audit;
    private final ApplicationEventPublisher events;

    ModerationService(JdbcClient jdbc, CommunityService community, DiscussionService discussions, QuestService quests,
                      IdentityService identity, Authors authors, AuditLog audit, ApplicationEventPublisher events) {
        this.jdbc = jdbc;
        this.community = community;
        this.discussions = discussions;
        this.quests = quests;
        this.identity = identity;
        this.authors = authors;
        this.audit = audit;
        this.events = events;
    }

    private Long authorOf(String type, long id) {
        return switch (type) {
            case "POST", "COMMENT" -> community.authorOf(type, id);
            case "TOPIC", "REPLY" -> discussions.authorOf(type, id);
            case "USER" -> identity.summary(id).map(u -> u.id()).orElse(null);
            default -> null;
        };
    }

    private String excerpt(String type, long id) {
        return switch (type) {
            case "POST", "COMMENT" -> community.excerpt(type, id);
            case "TOPIC", "REPLY" -> discussions.excerpt(type, id);
            case "USER" -> identity.summary(id).map(u -> "@" + u.username() + " (" + u.displayName() + ")").orElse(null);
            default -> null;
        };
    }

    private void setStatus(String type, long id, String status) {
        switch (type) {
            case "POST", "COMMENT" -> community.setStatus(type, id, status);
            case "TOPIC", "REPLY" -> discussions.setStatus(type, id, status);
            default -> throw ApiException.badRequest("bad_target", "Users are suspended, not hidden");
        }
    }

    @Transactional
    public void report(long reporterId, String targetType, long targetId, String reason, String details) {
        if (!TARGETS.contains(targetType)) throw ApiException.badRequest("bad_target", "Unknown report target");
        if (!REASONS.contains(reason)) throw ApiException.badRequest("bad_reason", "Unknown reason");
        Long author = authorOf(targetType, targetId);
        if (author == null) throw ApiException.notFound("Content");
        if (author == reporterId) throw ApiException.badRequest("self_report", "You cannot report yourself");
        int n = jdbc.sql("""
                insert into reports (reporter_id, target_type, target_id, reason, details) values (?, ?, ?, ?, ?)
                on conflict (reporter_id, target_type, target_id) do nothing""")
                .params(reporterId, targetType, targetId, reason, details == null || details.isBlank() ? null : details.trim())
                .update();
        if (n == 0 || "USER".equals(targetType)) return;
        int open = jdbc.sql("select count(*) from reports where target_type = ? and target_id = ? and status = 'OPEN'")
                .params(targetType, targetId).query(Integer.class).single();
        if (open == AUTO_HIDE_THRESHOLD) {
            // Hide pending review once several people independently flag something.
            setStatus(targetType, targetId, "HIDDEN");
            recordAction(null, targetType, targetId, "AUTO_HIDE", open + " reports");
        }
    }

    @Transactional(readOnly = true)
    public List<ReportGroup> openReports() {
        record Row(String targetType, long targetId, int reportCount, String reasons, String details, Instant firstReportedAt) {}
        var rows = jdbc.sql("""
                select target_type, target_id, count(*)::int as report_count,
                       string_agg(reason, ',') as reasons,
                       string_agg(details, ' | ') filter (where details is not null) as details,
                       min(created_at) as first_reported_at
                from reports where status = 'OPEN' group by target_type, target_id
                order by count(*) desc, min(created_at) limit 100""")
                .query(Row.class).list();
        var authorIds = rows.stream().map(r -> authorOf(r.targetType(), r.targetId())).filter(java.util.Objects::nonNull).distinct().toList();
        var authorMap = authors.of(authorIds);
        return rows.stream().map(r -> {
            Map<String, Integer> reasons = new java.util.TreeMap<>();
            for (String s : r.reasons().split(",")) reasons.merge(s, 1, Integer::sum);
            Long author = authorOf(r.targetType(), r.targetId());
            return new ReportGroup(r.targetType(), r.targetId(), excerpt(r.targetType(), r.targetId()),
                    author == null ? null : authorMap.get(author), r.reportCount(), reasons,
                    r.details() == null ? List.of() : List.of(r.details().split(" \\| ")), r.firstReportedAt());
        }).toList();
    }

    /** Applies a moderator decision to reported (or any) content and closes its open reports. */
    @Transactional
    public void resolve(long moderatorId, String targetType, long targetId, String action, String reason) {
        Long author = authorOf(targetType, targetId);
        if (author == null) throw ApiException.notFound("Content");
        String reportStatus = "RESOLVED";
        switch (action) {
            case "DISMISS" -> {
                reportStatus = "DISMISSED";
                if (!"USER".equals(targetType)) setStatus(targetType, targetId, "VISIBLE");
            }
            case "HIDE" -> setStatus(targetType, targetId, "HIDDEN");
            case "REMOVE" -> setStatus(targetType, targetId, "REMOVED");
            case "RESTORE" -> setStatus(targetType, targetId, "VISIBLE");
            case "SUSPEND_USER" -> identity.setStatus(author, "SUSPENDED", moderatorId, reason);
            default -> throw ApiException.badRequest("bad_action", "Unknown action");
        }
        jdbc.sql("update reports set status = ?, resolved_at = now() where target_type = ? and target_id = ? and status = 'OPEN'")
                .params(reportStatus, targetType, targetId).update();
        recordAction(moderatorId, targetType, targetId, action, reason);
        if (List.of("HIDE", "REMOVE", "RESTORE").contains(action)) {
            events.publishEvent(new ContentModerated(author, targetType, targetId, action, reason));
        }
    }

    @Transactional
    public void setUserStatus(long moderatorId, long userId, boolean suspend, String reason) {
        identity.setStatus(userId, suspend ? "SUSPENDED" : "ACTIVE", moderatorId, reason);
        recordAction(moderatorId, "USER", userId, suspend ? "SUSPEND" : "UNSUSPEND", reason);
    }

    public List<PendingReview> pendingReviews() {
        return quests.pendingReviews();
    }

    @Transactional
    public AwardResult review(long moderatorId, long completionId, String decision, String notes) {
        AwardResult result = null;
        switch (decision) {
            case "APPROVE" -> result = quests.approve(completionId);
            case "REJECT" -> quests.reject(completionId, notes);
            case "REVERSE" -> quests.reverse(completionId, moderatorId, notes);
            default -> throw ApiException.badRequest("bad_decision", "Decision must be APPROVE, REJECT or REVERSE");
        }
        jdbc.sql("insert into challenge_reviews (completion_id, reviewer_id, decision, notes) values (?, ?, ?, ?)")
                .params(completionId, moderatorId, decision, notes).update();
        recordAction(moderatorId, "COMPLETION", completionId, decision, notes);
        return result;
    }

    @Transactional(readOnly = true)
    public List<ActionView> recentActions() {
        record Row(long id, Long moderatorId, String targetType, long targetId, String action, String reason, Instant createdAt) {}
        var rows = jdbc.sql("select id, moderator_id, target_type, target_id, action, reason, created_at from moderation_actions order by id desc limit 100")
                .query(Row.class).list();
        var mods = authors.of(rows.stream().map(Row::moderatorId).filter(java.util.Objects::nonNull).distinct().toList());
        return rows.stream().map(r -> new ActionView(r.id(), r.moderatorId() == null ? null : mods.get(r.moderatorId()),
                r.targetType(), r.targetId(), r.action(), r.reason(), r.createdAt())).toList();
    }

    private void recordAction(Long moderatorId, String targetType, long targetId, String action, String reason) {
        jdbc.sql("insert into moderation_actions (moderator_id, target_type, target_id, action, reason) values (?, ?, ?, ?, ?)")
                .params(moderatorId, targetType, targetId, action, reason).update();
        audit.record(moderatorId, "moderation." + action.toLowerCase(), targetType, targetId, reason);
    }
}
