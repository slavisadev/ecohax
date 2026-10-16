package com.ecoquest.quests;

import com.ecoquest.catalog.CatalogModels.ChallengeDef;
import com.ecoquest.catalog.CatalogService;
import com.ecoquest.identity.IdentityService;
import com.ecoquest.media.MediaService;
import com.ecoquest.progression.ProgressionModels.AwardResult;
import com.ecoquest.progression.ProgressionService;
import com.ecoquest.quests.QuestEvents.ChallengeStarted;
import com.ecoquest.quests.QuestEvents.CompletionApproved;
import com.ecoquest.quests.QuestEvents.CompletionRejected;
import com.ecoquest.quests.QuestEvents.CompletionReversed;
import com.ecoquest.quests.QuestEvents.CompletionSubmitted;
import com.ecoquest.quests.QuestModels.CompletionInfo;
import com.ecoquest.quests.QuestModels.CompletionView;
import com.ecoquest.quests.QuestModels.Eligibility;
import com.ecoquest.quests.QuestModels.PendingReview;
import com.ecoquest.quests.QuestModels.QuestView;
import com.ecoquest.shared.ApiException;
import com.ecoquest.shared.CursorPage;
import java.sql.Timestamp;
import java.time.Clock;
import java.time.Instant;
import java.time.LocalDate;
import java.util.ArrayList;
import java.util.Collection;
import java.util.HashMap;
import java.util.List;
import java.util.Map;
import java.util.Objects;
import java.util.Set;
import org.springframework.context.ApplicationEventPublisher;
import org.springframework.jdbc.core.simple.JdbcClient;
import org.springframework.stereotype.Service;
import org.springframework.transaction.annotation.Transactional;

/**
 * Public API of the quests module: the challenge lifecycle from start to approved completion.
 * All eligibility rules are enforced here, server-side, before any XP is awarded.
 */
@Service
public class QuestService {

    static final int MAX_ACTIVE = 30;
    static final int LOG_WINDOW_DAYS = 6;

    record UcRow(long id, long userId, long challengeId, String status, Instant startedAt) {}

    record CompletionRow(long id, long userChallengeId, long userId, long challengeId, int challengeVersion,
                         String periodKey, String status, int xpReward, String note, int streak, Instant submittedAt,
                         Instant approvedAt) {}

    private final JdbcClient jdbc;
    private final CatalogService catalog;
    private final ProgressionService progression;
    private final MediaService media;
    private final IdentityService identity;
    private final ApplicationEventPublisher events;
    private final Clock clock;

    QuestService(JdbcClient jdbc, CatalogService catalog, ProgressionService progression, MediaService media,
                 IdentityService identity, ApplicationEventPublisher events, Clock clock) {
        this.jdbc = jdbc;
        this.catalog = catalog;
        this.progression = progression;
        this.media = media;
        this.identity = identity;
        this.events = events;
        this.clock = clock;
    }

    LocalDate today(long userId) {
        return LocalDate.now(clock.withZone(identity.zoneOf(userId)));
    }

    // ---- starting -------------------------------------------------------------------------

    public Eligibility eligibility(long userId, ChallengeDef def) {
        if (!"PUBLISHED".equals(def.status())) {
            return new Eligibility(false, "This challenge is not available");
        }
        int level = progression.overallLevel(userId);
        if (level < def.minLevel()) {
            return new Eligibility(false, "Reach level " + def.minLevel() + " to unlock this quest");
        }
        for (Long prereq : def.prerequisiteIds()) {
            boolean done = jdbc.sql("""
                    select exists(select 1 from challenge_completions where user_id = ? and challenge_id = ? and status = 'APPROVED')""")
                    .params(userId, prereq).query(Boolean.class).single();
            if (!done) {
                return new Eligibility(false, "Complete \"" + catalog.get(prereq).title() + "\" first");
            }
        }
        return new Eligibility(true, null);
    }

    @Transactional
    public QuestView start(long userId, long challengeId) {
        var def = catalog.get(challengeId);
        var existing = uc(userId, challengeId);
        if (existing != null && "ACTIVE".equals(existing.status())) {
            return view(existing, def);
        }
        if (existing != null && "COMPLETED".equals(existing.status())) {
            throw ApiException.conflict("already_completed", "You already completed this quest");
        }
        var eligibility = eligibility(userId, def);
        if (!eligibility.eligible()) {
            throw ApiException.unprocessable("not_eligible", eligibility.reason());
        }
        long active = jdbc.sql("select count(*) from user_challenges where user_id = ? and status = 'ACTIVE'")
                .param(userId).query(Long.class).single();
        if (active >= MAX_ACTIVE) {
            throw ApiException.unprocessable("too_many_active", "You can track up to " + MAX_ACTIVE + " quests at once");
        }
        if (existing != null) {
            jdbc.sql("update user_challenges set status = 'ACTIVE' where id = ?").param(existing.id()).update();
        } else {
            jdbc.sql("insert into user_challenges (user_id, challenge_id) values (?, ?)").params(userId, challengeId).update();
        }
        events.publishEvent(new ChallengeStarted(userId, challengeId));
        return view(uc(userId, challengeId), def);
    }

    @Transactional
    public void abandon(long userId, long challengeId) {
        var uc = requireUc(userId, challengeId);
        if ("ACTIVE".equals(uc.status())) {
            jdbc.sql("update user_challenges set status = 'ABANDONED' where id = ?").param(uc.id()).update();
        }
    }

    // ---- tracking -------------------------------------------------------------------------

    @Transactional
    public QuestView log(long userId, long challengeId, LocalDate date, int value) {
        var uc = requireActive(userId, challengeId);
        var def = catalog.get(challengeId);
        if (!"WEEKLY".equals(def.type()) && !"MILESTONE".equals(def.type())) {
            throw ApiException.badRequest("not_trackable", "This quest is completed directly, not logged by day");
        }
        LocalDate today = today(userId);
        LocalDate day = date == null ? today : date;
        if (day.isAfter(today) || day.isBefore(today.minusDays(LOG_WINDOW_DAYS))) {
            throw ApiException.unprocessable("bad_date", "You can log today or up to " + LOG_WINDOW_DAYS + " days back");
        }
        if (value < 1 || value > 50) {
            throw ApiException.badRequest("bad_value", "Value must be between 1 and 50");
        }
        jdbc.sql("""
                insert into user_habit_logs (user_challenge_id, activity_date, value) values (?, ?, ?)
                on conflict (user_challenge_id, activity_date) do update set value = excluded.value""")
                .params(uc.id(), day, value).update();
        return view(uc, def);
    }

    @Transactional
    public QuestView unlog(long userId, long challengeId, LocalDate date) {
        var uc = requireActive(userId, challengeId);
        jdbc.sql("delete from user_habit_logs where user_challenge_id = ? and activity_date = ?").params(uc.id(), date).update();
        return view(uc, catalog.get(challengeId));
    }

    @Transactional
    public QuestView setStep(long userId, long challengeId, long stepId, boolean done) {
        var uc = requireActive(userId, challengeId);
        var def = catalog.get(challengeId);
        if (def.steps().stream().noneMatch(s -> s.id() == stepId)) {
            throw ApiException.notFound("Step");
        }
        if (done) {
            jdbc.sql("insert into user_step_progress (user_challenge_id, step_id) values (?, ?) on conflict do nothing")
                    .params(uc.id(), stepId).update();
        } else {
            jdbc.sql("delete from user_step_progress where user_challenge_id = ? and step_id = ?").params(uc.id(), stepId).update();
        }
        return view(uc, def);
    }

    // ---- completing -----------------------------------------------------------------------

    @Transactional
    public CompletionView submit(long userId, long challengeId, String note, List<Long> mediaIds,
                                 List<Integer> quizAnswers, String idempotencyKey) {
        if (idempotencyKey != null && !idempotencyKey.isBlank()) {
            var replay = jdbc.sql("select id from challenge_completions where user_id = ? and idempotency_key = ?")
                    .params(userId, idempotencyKey).query(Long.class).optional();
            if (replay.isPresent()) {
                return completionView(replay.get(), null);
            }
        }
        // Lock the quest row so concurrent submissions for the same quest are serialised.
        var uc = jdbc.sql("select id, user_id, challenge_id, status, started_at from user_challenges where user_id = ? and challenge_id = ? for update")
                .params(userId, challengeId).query(UcRow.class).optional()
                .orElseThrow(() -> ApiException.conflict("not_started", "Start this quest first"));
        if (!"ACTIVE".equals(uc.status())) {
            throw ApiException.conflict("not_active", "This quest is not active");
        }
        var def = catalog.get(challengeId);
        if (!"PUBLISHED".equals(def.status())) {
            throw ApiException.unprocessable("unavailable", "This challenge is no longer available");
        }
        LocalDate today = today(userId);
        String periodKey = Periods.key(def.type(), today);
        var existing = completionFor(uc.id(), periodKey);
        if (existing != null && !"REJECTED".equals(existing.status())) {
            throw ApiException.conflict("already_submitted", def.isRepeatable()
                    ? "Already completed for this period. Come back " + ("DAILY".equals(def.type()) ? "tomorrow" : "next week") + "!"
                    : "You already submitted this quest");
        }
        checkRequirements(uc, def, today, quizAnswers);

        var photos = media.requireReadyOwned(userId, mediaIds);
        boolean needsReview = "EVIDENCE_REQUIRED".equals(def.verificationPolicy());
        if (needsReview && photos.isEmpty()) {
            throw ApiException.unprocessable("evidence_required", "This milestone needs a photo as evidence");
        }
        int streak = streakFor(uc.id(), def.type(), today);
        String status = needsReview ? "PENDING_REVIEW" : "APPROVED";
        String cleanNote = note == null || note.isBlank() ? null : note.trim();
        String key = idempotencyKey == null || idempotencyKey.isBlank() ? null : idempotencyKey;

        long completionId;
        if (existing != null) {
            // Resubmission after a rejection reuses the period's row.
            jdbc.sql("""
                    update challenge_completions set status = ?, xp_reward = ?, challenge_version = ?, note = ?,
                      idempotency_key = ?, streak = ?, submitted_at = now(), approved_at = null where id = ?""")
                    .params(status, def.xpReward(), def.version(), cleanNote, key, streak, existing.id()).update();
            jdbc.sql("delete from completion_evidence where completion_id = ?").param(existing.id()).update();
            completionId = existing.id();
        } else {
            completionId = jdbc.sql("""
                    insert into challenge_completions (user_challenge_id, user_id, challenge_id, challenge_version,
                      period_key, status, xp_reward, note, idempotency_key, streak)
                    values (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) returning id""")
                    .params(uc.id(), userId, challengeId, def.version(), periodKey, status, def.xpReward(), cleanNote,
                            key, streak)
                    .query(Long.class).single();
        }
        for (Long m : photos) {
            jdbc.sql("insert into completion_evidence (completion_id, media_id) values (?, ?)").params(completionId, m).update();
        }
        events.publishEvent(new CompletionSubmitted(completionId, userId, challengeId, needsReview));
        AwardResult award = needsReview ? null : approveLocked(completionId, false);
        return completionView(completionId, award);
    }

    private void checkRequirements(UcRow uc, ChallengeDef def, LocalDate today, List<Integer> quizAnswers) {
        switch (def.type()) {
            case "WEEKLY" -> {
                int done = sumLogs(uc.id(), Periods.weekStart(today), today);
                if (done < def.targetCount()) {
                    throw ApiException.unprocessable("threshold_not_met",
                            "Log " + def.targetCount() + " " + unit(def) + " this week first (" + done + " so far)");
                }
            }
            case "MILESTONE" -> {
                int done = sumLogs(uc.id(), LocalDate.of(2000, 1, 1), today);
                if (done < def.targetCount()) {
                    throw ApiException.unprocessable("threshold_not_met",
                            "Reach " + def.targetCount() + " " + unit(def) + " first (" + done + " so far)");
                }
            }
            case "PROJECT" -> {
                var done = stepsDone(uc.id());
                if (!done.containsAll(def.steps().stream().map(s -> s.id()).toList())) {
                    throw ApiException.unprocessable("steps_incomplete", "Finish every step of the project first");
                }
            }
            case "LEARNING" -> {
                var quiz = def.quiz() == null ? List.<com.ecoquest.catalog.CatalogModels.QuizQuestion>of() : def.quiz();
                if (quizAnswers == null || quizAnswers.size() != quiz.size()) {
                    throw ApiException.unprocessable("quiz_incomplete", "Answer every question");
                }
                for (int i = 0; i < quiz.size(); i++) {
                    if (!Objects.equals(quizAnswers.get(i), quiz.get(i).answer())) {
                        throw ApiException.unprocessable("quiz_wrong", "Not quite. Review the lesson and try again");
                    }
                }
            }
            default -> { }
        }
    }

    private static String unit(ChallengeDef def) {
        return def.unit() == null ? "times" : def.unit();
    }

    /** Consecutive approved periods ending with the one being submitted. */
    private int streakFor(long ucId, String type, LocalDate today) {
        String prev = Periods.previousKey(type, today);
        if (prev == null) return 0;
        var previous = completionFor(ucId, prev);
        return previous != null && "APPROVED".equals(previous.status()) ? previous.streak() + 1 : 1;
    }

    /** Approval transition shared by self-approval and moderator review. Caller holds the transaction. */
    private AwardResult approveLocked(long completionId, boolean reviewed) {
        var c = lockCompletion(completionId);
        var def = catalog.get(c.challengeId());
        jdbc.sql("update challenge_completions set status = 'APPROVED', approved_at = now() where id = ?").param(completionId).update();
        if (!def.isRepeatable()) {
            jdbc.sql("update user_challenges set status = 'COMPLETED' where id = ?").param(c.userChallengeId()).update();
        }
        boolean withPhoto = jdbc.sql("select exists(select 1 from completion_evidence where completion_id = ?)")
                .param(completionId).query(Boolean.class).single();
        var award = progression.award(c.userId(), def.categoryId(), completionId, c.xpReward(), withPhoto,
                c.streak(), def.isRepeatable() ? def.type() : null);
        events.publishEvent(new CompletionApproved(completionId, c.userId(), c.challengeId(), def.categoryId(),
                c.xpReward(), reviewed));
        return award;
    }

    // ---- review (called by moderation) -------------------------------------------------------

    @Transactional
    public AwardResult approve(long completionId) {
        var c = lockCompletion(completionId);
        if (!"PENDING_REVIEW".equals(c.status())) {
            throw ApiException.conflict("not_pending", "This completion is not waiting for review");
        }
        return approveLocked(completionId, true);
    }

    @Transactional
    public void reject(long completionId, String reason) {
        var c = lockCompletion(completionId);
        if (!"PENDING_REVIEW".equals(c.status())) {
            throw ApiException.conflict("not_pending", "This completion is not waiting for review");
        }
        jdbc.sql("update challenge_completions set status = 'REJECTED' where id = ?").param(completionId).update();
        events.publishEvent(new CompletionRejected(completionId, c.userId(), c.challengeId(), reason));
    }

    /** Takes back an approved completion (e.g. confirmed cheating) with a compensating XP transaction. */
    @Transactional
    public void reverse(long completionId, Long actorId, String reason) {
        var c = lockCompletion(completionId);
        if (!"APPROVED".equals(c.status())) {
            throw ApiException.conflict("not_approved", "Only approved completions can be reversed");
        }
        jdbc.sql("update challenge_completions set status = 'REVERSED' where id = ?").param(completionId).update();
        jdbc.sql("update user_challenges set status = 'ACTIVE' where id = ? and status = 'COMPLETED'")
                .param(c.userChallengeId()).update();
        progression.reverse(completionId, actorId, reason);
        events.publishEvent(new CompletionReversed(completionId, c.userId(), c.challengeId(), reason));
    }

    @Transactional(readOnly = true)
    public List<PendingReview> pendingReviews() {
        var rows = jdbc.sql("""
                select c.id, c.user_id, c.challenge_id, c.submitted_at, c.note from challenge_completions c
                where c.status = 'PENDING_REVIEW' order by c.submitted_at limit 100""")
                .query((rs, n) -> new Object[] {rs.getLong(1), rs.getLong(2), rs.getLong(3),
                        rs.getTimestamp(4).toInstant(), rs.getString(5)})
                .list();
        var briefs = catalog.briefs(rows.stream().map(r -> (Long) r[2]).toList());
        var evidence = evidenceFor(rows.stream().map(r -> (Long) r[0]).toList());
        var mediaViews = media.views(evidence.values().stream().flatMap(List::stream).toList());
        return rows.stream().map(r -> new PendingReview((Long) r[0], (Long) r[1], briefs.get((Long) r[2]),
                catalog.get((Long) r[2]).verificationPolicy(), (Instant) r[3], (String) r[4],
                evidence.getOrDefault((Long) r[0], List.of()).stream().map(mediaViews::get).filter(Objects::nonNull).toList()))
                .toList();
    }

    // ---- reads ----------------------------------------------------------------------------

    @Transactional(readOnly = true)
    public List<QuestView> myQuests(long userId, String status) {
        var rows = jdbc.sql("""
                select id, user_id, challenge_id, status, started_at from user_challenges
                where user_id = ? and (? = 'ALL' or status = ?) order by started_at desc""")
                .params(userId, status, status).query(UcRow.class).list();
        List<QuestView> out = new ArrayList<>();
        for (var uc : rows) {
            catalog.find(uc.challengeId()).ifPresent(def -> out.add(view(uc, def)));
        }
        return out;
    }

    @Transactional(readOnly = true)
    public QuestView myQuest(long userId, long challengeId) {
        return view(requireUc(userId, challengeId), catalog.get(challengeId));
    }

    /** Suggestions for Home: eligible, not yet started, favouring the player's starter categories. */
    @Transactional(readOnly = true)
    public List<com.ecoquest.catalog.CatalogModels.ChallengeView> recommendations(long userId, int limit) {
        var preferred = identity.starterCategories(userId);
        var started = Set.copyOf(jdbc.sql("select challenge_id from user_challenges where user_id = ?")
                .param(userId).query(Long.class).list());
        int level = progression.overallLevel(userId);
        var all = catalog.search(null, null, null, null, null, false).stream()
                .filter(d -> !started.contains(d.id()) && d.minLevel() <= level)
                .filter(d -> eligibility(userId, d).eligible())
                .sorted((a, b) -> {
                    int pa = preferred.contains(a.categorySlug()) ? 0 : 1;
                    int pb = preferred.contains(b.categorySlug()) ? 0 : 1;
                    if (pa != pb) return pa - pb;
                    return Integer.compare(b.minLevel(), a.minLevel());
                })
                .toList();
        // Spread suggestions across categories rather than listing one category's quests.
        List<ChallengeDef> picked = new ArrayList<>();
        Set<Long> usedCats = new java.util.HashSet<>();
        for (var d : all) if (picked.size() < limit && usedCats.add(d.categoryId())) picked.add(d);
        for (var d : all) if (picked.size() < limit && !picked.contains(d)) picked.add(d);
        return picked.stream().map(ChallengeDef::toPublic).toList();
    }

    @Transactional(readOnly = true)
    public CursorPage<CompletionView> history(long userId, Long before, int limit) {
        var ids = jdbc.sql("""
                select id from challenge_completions where user_id = ? and id < ? order by id desc limit ?""")
                .params(userId, before == null ? Long.MAX_VALUE : before, limit + 1).query(Long.class).list();
        return CursorPage.of(ids.stream().map(id -> completionView(id, null)).toList(), limit, CompletionView::id);
    }

    public CompletionInfo completionInfo(long completionId) {
        var c = completion(completionId);
        if (c == null) throw ApiException.notFound("Completion");
        var def = catalog.get(c.challengeId());
        return new CompletionInfo(c.id(), c.userId(), c.challengeId(), def.categoryId(), c.status(), c.xpReward(),
                evidenceFor(List.of(completionId)).getOrDefault(completionId, List.of()));
    }

    // ---- view assembly --------------------------------------------------------------------

    QuestView view(UcRow uc, ChallengeDef def) {
        LocalDate today = today(uc.userId());
        String periodKey = Periods.key(def.type(), today);
        var current = completionFor(uc.id(), periodKey);
        List<LocalDate> logged = List.of();
        int progress;
        int target = def.targetCount();
        switch (def.type()) {
            case "WEEKLY" -> {
                logged = loggedDates(uc.id(), Periods.weekStart(today), today);
                progress = sumLogs(uc.id(), Periods.weekStart(today), today);
            }
            case "MILESTONE" -> {
                logged = loggedDates(uc.id(), today.minusDays(LOG_WINDOW_DAYS), today);
                progress = sumLogs(uc.id(), LocalDate.of(2000, 1, 1), today);
            }
            case "PROJECT" -> {
                progress = stepsDone(uc.id()).size();
                target = def.steps().size();
            }
            default -> progress = current != null && "APPROVED".equals(current.status()) ? 1 : 0;
        }
        var steps = "PROJECT".equals(def.type()) ? List.copyOf(stepsDone(uc.id())) : List.<Long>of();
        String blocked = null;
        if (!"ACTIVE".equals(uc.status())) blocked = "This quest is " + uc.status().toLowerCase();
        else if (current != null && !"REJECTED".equals(current.status())) blocked = "Done for this period";
        else if (("WEEKLY".equals(def.type()) || "MILESTONE".equals(def.type()) || "PROJECT".equals(def.type())) && progress < target)
            blocked = "Keep going: " + progress + " / " + target;
        int streak = 0;
        if (def.isRepeatable()) {
            if (current != null && "APPROVED".equals(current.status())) {
                streak = current.streak();
            } else {
                var prev = completionFor(uc.id(), Periods.previousKey(def.type(), today));
                streak = prev != null && "APPROVED".equals(prev.status()) ? prev.streak() : 0;
            }
        }
        return new QuestView(uc.id(), def.toPublic(), uc.status(), uc.startedAt(), periodKey,
                Math.min(progress, Math.max(target, progress)), target, logged, steps,
                current == null ? null : current.status(), current == null ? null : current.id(),
                streak, blocked == null, blocked);
    }

    CompletionView completionView(long id, AwardResult award) {
        var c = completion(id);
        var def = catalog.get(c.challengeId());
        var mediaIds = evidenceFor(List.of(id)).getOrDefault(id, List.of());
        var views = media.views(mediaIds);
        return new CompletionView(c.id(), c.challengeId(), def.title(), c.periodKey(), c.status(), c.xpReward(),
                c.note(), c.submittedAt(), c.approvedAt(),
                mediaIds.stream().map(views::get).filter(Objects::nonNull).toList(), award);
    }

    // ---- data access ----------------------------------------------------------------------

    private UcRow uc(long userId, long challengeId) {
        return jdbc.sql("select id, user_id, challenge_id, status, started_at from user_challenges where user_id = ? and challenge_id = ?")
                .params(userId, challengeId).query(UcRow.class).optional().orElse(null);
    }

    private UcRow requireUc(long userId, long challengeId) {
        var uc = uc(userId, challengeId);
        if (uc == null) throw ApiException.notFound("Quest");
        return uc;
    }

    private UcRow requireActive(long userId, long challengeId) {
        var uc = requireUc(userId, challengeId);
        if (!"ACTIVE".equals(uc.status())) throw ApiException.conflict("not_active", "This quest is not active");
        return uc;
    }

    private static final String COMPLETION_COLS = """
            id, user_challenge_id, user_id, challenge_id, challenge_version, period_key, status, xp_reward, note, streak,
            submitted_at, approved_at""";

    private CompletionRow completionFor(long ucId, String periodKey) {
        if (periodKey == null) return null;
        return jdbc.sql("select " + COMPLETION_COLS + " from challenge_completions where user_challenge_id = ? and period_key = ?")
                .params(ucId, periodKey).query(QuestService::completionRow).optional().orElse(null);
    }

    private CompletionRow completion(long id) {
        return jdbc.sql("select " + COMPLETION_COLS + " from challenge_completions where id = ?")
                .param(id).query(QuestService::completionRow).optional().orElse(null);
    }

    private CompletionRow lockCompletion(long id) {
        return jdbc.sql("select " + COMPLETION_COLS + " from challenge_completions where id = ? for update")
                .param(id).query(QuestService::completionRow).optional()
                .orElseThrow(() -> ApiException.notFound("Completion"));
    }

    private static CompletionRow completionRow(java.sql.ResultSet rs, int n) throws java.sql.SQLException {
        Timestamp approved = rs.getTimestamp("approved_at");
        return new CompletionRow(rs.getLong("id"), rs.getLong("user_challenge_id"), rs.getLong("user_id"),
                rs.getLong("challenge_id"), rs.getInt("challenge_version"), rs.getString("period_key"),
                rs.getString("status"), rs.getInt("xp_reward"), rs.getString("note"), rs.getInt("streak"),
                rs.getTimestamp("submitted_at").toInstant(), approved == null ? null : approved.toInstant());
    }

    private int sumLogs(long ucId, LocalDate from, LocalDate to) {
        return jdbc.sql("select coalesce(sum(value), 0) from user_habit_logs where user_challenge_id = ? and activity_date between ? and ?")
                .params(ucId, from, to).query(Integer.class).single();
    }

    private List<LocalDate> loggedDates(long ucId, LocalDate from, LocalDate to) {
        return jdbc.sql("select activity_date from user_habit_logs where user_challenge_id = ? and activity_date between ? and ? order by activity_date")
                .params(ucId, from, to).query((rs, n) -> rs.getDate(1).toLocalDate()).list();
    }

    private Set<Long> stepsDone(long ucId) {
        return Set.copyOf(jdbc.sql("select step_id from user_step_progress where user_challenge_id = ?")
                .param(ucId).query(Long.class).list());
    }

    private Map<Long, List<Long>> evidenceFor(Collection<Long> completionIds) {
        Map<Long, List<Long>> out = new HashMap<>();
        if (completionIds.isEmpty()) return out;
        jdbc.sql("select completion_id, media_id from completion_evidence where completion_id in (:ids) order by id")
                .param("ids", Set.copyOf(completionIds))
                .query((rs, n) -> out.computeIfAbsent(rs.getLong(1), k -> new ArrayList<>()).add(rs.getLong(2)))
                .list();
        return out;
    }
}
