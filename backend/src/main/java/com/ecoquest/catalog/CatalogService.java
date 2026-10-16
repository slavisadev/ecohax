package com.ecoquest.catalog;

import com.ecoquest.catalog.CatalogModels.Branch;
import com.ecoquest.catalog.CatalogModels.Category;
import com.ecoquest.catalog.CatalogModels.ChallengeBrief;
import com.ecoquest.catalog.CatalogModels.ChallengeDef;
import com.ecoquest.catalog.CatalogModels.QuizQuestion;
import com.ecoquest.catalog.CatalogModels.Step;
import com.ecoquest.shared.ApiException;
import java.sql.ResultSet;
import java.sql.SQLException;
import java.util.ArrayList;
import java.util.Collection;
import java.util.HashMap;
import java.util.List;
import java.util.Map;
import java.util.Optional;
import java.util.Set;
import java.util.stream.Collectors;
import org.springframework.jdbc.core.simple.JdbcClient;
import org.springframework.stereotype.Service;
import org.springframework.transaction.annotation.Transactional;
import tools.jackson.core.type.TypeReference;
import tools.jackson.databind.json.JsonMapper;

/** Public API of the catalog module: categories, branches and challenge definitions. */
@Service
@Transactional(readOnly = true)
public class CatalogService {

    static final String CHALLENGE_SELECT = """
            select ch.*, c.slug as category_slug from challenges ch join categories c on c.id = ch.category_id""";

    private final JdbcClient jdbc;
    private final JsonMapper json;

    CatalogService(JdbcClient jdbc, JsonMapper json) {
        this.jdbc = jdbc;
        this.json = json;
    }

    public List<Category> categories(boolean includeInactive) {
        var branches = jdbc.sql("select * from skill_branches order by sort_order")
                .query((rs, n) -> Map.entry(rs.getLong("category_id"),
                        new Branch(rs.getLong("id"), rs.getString("slug"), rs.getString("name"),
                                rs.getString("description"), rs.getInt("sort_order"))))
                .list().stream()
                .collect(Collectors.groupingBy(Map.Entry::getKey, Collectors.mapping(Map.Entry::getValue, Collectors.toList())));
        return jdbc.sql("select * from categories where active or :all order by sort_order")
                .param("all", includeInactive)
                .query((rs, n) -> new Category(rs.getLong("id"), rs.getString("slug"), rs.getString("name"),
                        rs.getString("description"), rs.getString("icon"), rs.getString("color"),
                        rs.getBoolean("active"), branches.getOrDefault(rs.getLong("id"), List.of())))
                .list();
    }

    public Optional<Category> categoryBySlug(String slug) {
        return categories(true).stream().filter(c -> c.slug().equals(slug)).findFirst();
    }

    public Map<Long, Category> categoriesById() {
        return categories(true).stream().collect(Collectors.toMap(Category::id, c -> c));
    }

    public ChallengeDef get(long id) {
        return find(id).orElseThrow(() -> ApiException.notFound("Challenge"));
    }

    public Optional<ChallengeDef> find(long id) {
        var list = load(CHALLENGE_SELECT + " where ch.id = :id", Map.of("id", id));
        return list.stream().findFirst();
    }

    public List<ChallengeDef> search(String categorySlug, Long branchId, String type, Boolean starter, String q,
                                     boolean includeUnpublished) {
        var sql = new StringBuilder(CHALLENGE_SELECT + " where c.active");
        Map<String, Object> params = new HashMap<>();
        if (!includeUnpublished) {
            sql.append(" and ch.status = 'PUBLISHED'");
        }
        if (categorySlug != null && !categorySlug.isBlank()) {
            sql.append(" and c.slug = :cat");
            params.put("cat", categorySlug);
        }
        if (branchId != null) {
            sql.append(" and ch.branch_id = :branch");
            params.put("branch", branchId);
        }
        if (type != null && !type.isBlank()) {
            sql.append(" and ch.type = :type");
            params.put("type", type);
        }
        if (Boolean.TRUE.equals(starter)) {
            sql.append(" and ch.starter");
        }
        if (q != null && !q.isBlank()) {
            sql.append(" and (ch.title ilike :q or ch.summary ilike :q)");
            params.put("q", "%" + q.trim() + "%");
        }
        sql.append(" order by c.sort_order, ch.min_level, ch.id");
        return load(sql.toString(), params);
    }

    public Map<Long, ChallengeBrief> briefs(Collection<Long> ids) {
        if (ids.isEmpty()) {
            return Map.of();
        }
        return jdbc.sql("""
                select ch.id, ch.slug, ch.title, ch.category_id, c.slug, ch.type, ch.difficulty, ch.xp_reward
                from challenges ch join categories c on c.id = ch.category_id where ch.id in (:ids)""")
                .param("ids", Set.copyOf(ids))
                .query((rs, n) -> new ChallengeBrief(rs.getLong(1), rs.getString(2), rs.getString(3), rs.getLong(4),
                        rs.getString(5), rs.getString(6), rs.getString(7), rs.getInt(8)))
                .list().stream().collect(Collectors.toMap(ChallengeBrief::id, b -> b));
    }

    private List<ChallengeDef> load(String sql, Map<String, Object> params) {
        List<ChallengeRow> rows = jdbc.sql(sql).params(params).query(this::row).list();
        if (rows.isEmpty()) {
            return List.of();
        }
        var ids = rows.stream().map(ChallengeRow::id).collect(Collectors.toSet());
        Map<Long, List<Step>> steps = new HashMap<>();
        jdbc.sql("select id, challenge_id, title, position from challenge_steps where challenge_id in (:ids) order by position")
                .param("ids", ids)
                .query((rs, n) -> {
                    steps.computeIfAbsent(rs.getLong(2), k -> new ArrayList<>())
                            .add(new Step(rs.getLong(1), rs.getString(3), rs.getInt(4)));
                    return null;
                }).list();
        Map<Long, List<Long>> prereqs = new HashMap<>();
        jdbc.sql("select challenge_id, prerequisite_challenge_id from challenge_prerequisites where challenge_id in (:ids)")
                .param("ids", ids)
                .query((rs, n) -> {
                    prereqs.computeIfAbsent(rs.getLong(1), k -> new ArrayList<>()).add(rs.getLong(2));
                    return null;
                }).list();
        return rows.stream().map(r -> r.toDef(steps.getOrDefault(r.id(), List.of()), prereqs.getOrDefault(r.id(), List.of()))).toList();
    }

    private record ChallengeRow(long id, String slug, long categoryId, String categorySlug, long branchId, String title,
                                String summary, String description, String type, String difficulty, int xpReward,
                                String verificationPolicy, String status, int minLevel, int targetCount, String unit,
                                List<QuizQuestion> quiz, String localNote, boolean starter, int version) {
        ChallengeDef toDef(List<Step> steps, List<Long> prereqs) {
            return new ChallengeDef(id, slug, categoryId, categorySlug, branchId, title, summary, description, type,
                    difficulty, xpReward, verificationPolicy, status, minLevel, targetCount, unit, quiz, localNote,
                    starter, version, steps, prereqs);
        }
    }

    private ChallengeRow row(ResultSet rs, int n) throws SQLException {
        String quiz = rs.getString("quiz");
        return new ChallengeRow(rs.getLong("id"), rs.getString("slug"), rs.getLong("category_id"),
                rs.getString("category_slug"), rs.getLong("branch_id"), rs.getString("title"), rs.getString("summary"),
                rs.getString("description"), rs.getString("type"), rs.getString("difficulty"), rs.getInt("xp_reward"),
                rs.getString("verification_policy"), rs.getString("status"), rs.getInt("min_level"),
                rs.getInt("target_count"), rs.getString("unit"),
                quiz == null ? null : json.readValue(quiz, new TypeReference<List<QuizQuestion>>() {}),
                rs.getString("local_note"), rs.getBoolean("starter"), rs.getInt("version"));
    }
}
