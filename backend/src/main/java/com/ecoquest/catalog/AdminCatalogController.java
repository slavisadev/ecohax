package com.ecoquest.catalog;

import com.ecoquest.catalog.CatalogModels.ChallengeDef;
import com.ecoquest.catalog.CatalogModels.QuizQuestion;
import com.ecoquest.shared.ApiException;
import com.ecoquest.shared.AuditLog;
import com.ecoquest.shared.security.AuthUser;
import jakarta.validation.Valid;
import jakarta.validation.constraints.Max;
import jakarta.validation.constraints.Min;
import jakarta.validation.constraints.NotBlank;
import jakarta.validation.constraints.NotNull;
import jakarta.validation.constraints.Pattern;
import jakarta.validation.constraints.Size;
import java.util.List;
import java.util.Map;
import org.springframework.http.HttpStatus;
import org.springframework.jdbc.core.simple.JdbcClient;
import org.springframework.jdbc.support.GeneratedKeyHolder;
import org.springframework.security.core.annotation.AuthenticationPrincipal;
import org.springframework.transaction.annotation.Transactional;
import org.springframework.web.bind.annotation.GetMapping;
import org.springframework.web.bind.annotation.PathVariable;
import org.springframework.web.bind.annotation.PostMapping;
import org.springframework.web.bind.annotation.PutMapping;
import org.springframework.web.bind.annotation.RequestBody;
import org.springframework.web.bind.annotation.RequestMapping;
import org.springframework.web.bind.annotation.RequestParam;
import org.springframework.web.bind.annotation.ResponseStatus;
import org.springframework.web.bind.annotation.RestController;
import tools.jackson.databind.json.JsonMapper;

/** Content management. Every edit bumps the version and stores a snapshot so past rewards stay intact. */
@RestController
@RequestMapping("/api/v1/admin/challenges")
class AdminCatalogController {

    record ChallengeInput(
            @NotBlank @Pattern(regexp = "^[a-z0-9-]{3,60}$") String slug,
            @NotNull Long branchId,
            @NotBlank @Size(max = 80) String title,
            @NotBlank @Size(max = 200) String summary,
            @NotBlank @Size(max = 2000) String description,
            @NotBlank String type,
            @NotBlank String difficulty,
            @Min(1) @Max(1000) int xpReward,
            @NotBlank String verificationPolicy,
            @NotBlank @Pattern(regexp = "^(DRAFT|PUBLISHED|ARCHIVED)$") String status,
            @Min(1) @Max(100) int minLevel,
            @Min(1) @Max(1000) int targetCount,
            @Size(max = 20) String unit,
            List<QuizQuestion> quiz,
            @Size(max = 500) String localNote,
            boolean starter,
            List<@NotBlank String> steps,
            List<Long> prerequisiteIds) {}

    private final JdbcClient jdbc;
    private final CatalogService catalog;
    private final JsonMapper json;
    private final AuditLog audit;

    AdminCatalogController(JdbcClient jdbc, CatalogService catalog, JsonMapper json, AuditLog audit) {
        this.jdbc = jdbc;
        this.catalog = catalog;
        this.json = json;
        this.audit = audit;
    }

    @GetMapping
    List<ChallengeDef> list(@RequestParam(required = false) String category, @RequestParam(required = false) String q) {
        return catalog.search(category, null, null, null, q, true);
    }

    @GetMapping("/{id}")
    ChallengeDef get(@PathVariable long id) {
        return catalog.get(id);
    }

    @PostMapping
    @ResponseStatus(HttpStatus.CREATED)
    @Transactional
    ChallengeDef create(@AuthenticationPrincipal AuthUser me, @Valid @RequestBody ChallengeInput in) {
        validate(in);
        long categoryId = categoryOf(in.branchId());
        var keys = new GeneratedKeyHolder();
        jdbc.sql("""
                insert into challenges (slug, category_id, branch_id, title, summary, description, type, difficulty,
                  xp_reward, verification_policy, status, min_level, target_count, unit, quiz, local_note, starter)
                values (:slug, :cat, :branch, :title, :summary, :description, :type, :difficulty, :xp, :policy, :status,
                  :minLevel, :target, :unit, :quiz, :note, :starter)""")
                .params(params(in, categoryId))
                .update(keys, "id");
        long id = keys.getKey().longValue();
        writeChildren(id, in);
        snapshot(id, 1);
        audit.record(me.id(), "challenge.create", "CHALLENGE", id, in.slug());
        return catalog.get(id);
    }

    @PutMapping("/{id}")
    @Transactional
    ChallengeDef update(@AuthenticationPrincipal AuthUser me, @PathVariable long id, @Valid @RequestBody ChallengeInput in) {
        validate(in);
        catalog.get(id);
        if (in.prerequisiteIds() != null && in.prerequisiteIds().contains(id)) {
            throw ApiException.badRequest("bad_prerequisite", "A challenge cannot require itself");
        }
        long categoryId = categoryOf(in.branchId());
        var p = params(in, categoryId);
        p.put("id", id);
        int version = jdbc.sql("""
                update challenges set slug = :slug, category_id = :cat, branch_id = :branch, title = :title,
                  summary = :summary, description = :description, type = :type, difficulty = :difficulty, xp_reward = :xp,
                  verification_policy = :policy, status = :status, min_level = :minLevel, target_count = :target,
                  unit = :unit, quiz = :quiz, local_note = :note, starter = :starter, version = version + 1,
                  updated_at = now()
                where id = :id returning version""").params(p).query(Integer.class).single();
        jdbc.sql("delete from challenge_prerequisites where challenge_id = ?").param(id).update();
        // Steps are replaced only when they actually changed, so existing step progress survives title-only edits.
        var current = catalog.get(id).steps().stream().map(CatalogModels.Step::title).toList();
        if (in.steps() != null && !in.steps().equals(current)) {
            jdbc.sql("delete from challenge_steps where challenge_id = ?").param(id).update();
            writeSteps(id, in.steps());
        }
        writePrereqs(id, in.prerequisiteIds());
        snapshot(id, version);
        audit.record(me.id(), "challenge.update", "CHALLENGE", id, "v" + version);
        return catalog.get(id);
    }

    private void validate(ChallengeInput in) {
        if (!CatalogModels.TYPES.contains(in.type())) throw ApiException.badRequest("bad_type", "Unknown challenge type");
        if (!CatalogModels.DIFFICULTIES.contains(in.difficulty())) throw ApiException.badRequest("bad_difficulty", "Unknown difficulty");
        if (!CatalogModels.POLICIES.contains(in.verificationPolicy())) throw ApiException.badRequest("bad_policy", "Unknown verification policy");
        if ("LEARNING".equals(in.type()) && (in.quiz() == null || in.quiz().isEmpty())) {
            throw ApiException.badRequest("quiz_required", "Learning challenges need at least one quiz question");
        }
        if (in.quiz() != null) {
            for (var q : in.quiz()) {
                if (q.options() == null || q.options().size() < 2 || q.answer() < 0 || q.answer() >= q.options().size()) {
                    throw ApiException.badRequest("bad_quiz", "Each question needs 2+ options and a valid answer");
                }
            }
        }
        if ("PROJECT".equals(in.type()) && (in.steps() == null || in.steps().isEmpty())) {
            throw ApiException.badRequest("steps_required", "Project challenges need steps");
        }
    }

    private long categoryOf(long branchId) {
        return jdbc.sql("select category_id from skill_branches where id = ?").param(branchId).query(Long.class)
                .optional().orElseThrow(() -> ApiException.badRequest("bad_branch", "Unknown skill branch"));
    }

    private Map<String, Object> params(ChallengeInput in, long categoryId) {
        var p = new java.util.HashMap<String, Object>();
        p.put("slug", in.slug());
        p.put("cat", categoryId);
        p.put("branch", in.branchId());
        p.put("title", in.title().trim());
        p.put("summary", in.summary().trim());
        p.put("description", in.description().trim());
        p.put("type", in.type());
        p.put("difficulty", in.difficulty());
        p.put("xp", in.xpReward());
        p.put("policy", in.verificationPolicy());
        p.put("status", in.status());
        p.put("minLevel", in.minLevel());
        p.put("target", in.targetCount());
        p.put("unit", in.unit() == null || in.unit().isBlank() ? null : in.unit());
        p.put("quiz", in.quiz() == null || in.quiz().isEmpty() ? null : json.writeValueAsString(in.quiz()));
        p.put("note", in.localNote() == null || in.localNote().isBlank() ? null : in.localNote());
        p.put("starter", in.starter());
        return p;
    }

    private void writeChildren(long id, ChallengeInput in) {
        writeSteps(id, in.steps());
        writePrereqs(id, in.prerequisiteIds());
    }

    private void writeSteps(long id, List<String> steps) {
        if (steps == null) return;
        for (int i = 0; i < steps.size(); i++) {
            jdbc.sql("insert into challenge_steps (challenge_id, title, position) values (?, ?, ?)")
                    .params(id, steps.get(i).trim(), i + 1).update();
        }
    }

    private void writePrereqs(long id, List<Long> prereqs) {
        if (prereqs == null) return;
        for (Long p : prereqs) {
            catalog.get(p);
            jdbc.sql("insert into challenge_prerequisites values (?, ?) on conflict do nothing").params(id, p).update();
        }
    }

    private void snapshot(long id, int version) {
        jdbc.sql("insert into challenge_versions (challenge_id, version, snapshot) values (?, ?, ?)")
                .params(id, version, json.writeValueAsString(catalog.get(id)))
                .update();
    }
}
