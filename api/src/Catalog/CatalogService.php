<?php

namespace App\Catalog;

use App\Shared\ApiException;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Categories, skill branches and challenge definitions. A definition ("def") is the full challenge, quiz answers
 * included; toPublic() gives what players see.
 */
final class CatalogService
{
    public const array TYPES = ['ONE_TIME', 'DAILY', 'WEEKLY', 'MILESTONE', 'LEARNING', 'PROJECT'];
    public const array DIFFICULTIES = ['TRIVIAL', 'EASY', 'MEDIUM', 'HARD', 'EPIC'];
    public const array POLICIES = ['SELF', 'PHOTO_OPTIONAL', 'EVIDENCE_REQUIRED'];

    private const string CHALLENGE_SELECT = 'select ch.*, c.slug as category_slug from challenges ch join categories c on c.id = ch.category_id';

    /** @var list<array>|null */
    private ?array $allCategories = null;

    public function __construct(private readonly Connection $db)
    {
    }

    /** @return list<array> */
    public function categories(bool $includeInactive): array
    {
        if (null === $this->allCategories) {
            $branches = [];
            foreach ($this->db->fetchAllAssociative('select * from skill_branches order by sort_order') as $b) {
                $branches[(int) $b['category_id']][] = [
                    'id' => (int) $b['id'],
                    'slug' => $b['slug'],
                    'name' => $b['name'],
                    'description' => $b['description'],
                    'sortOrder' => (int) $b['sort_order'],
                ];
            }
            $this->allCategories = array_map(fn ($c) => [
                'id' => (int) $c['id'],
                'slug' => $c['slug'],
                'name' => $c['name'],
                'description' => $c['description'],
                'icon' => $c['icon'],
                'color' => $c['color'],
                'active' => (bool) $c['active'],
                'branches' => $branches[(int) $c['id']] ?? [],
            ], $this->db->fetchAllAssociative('select * from categories order by sort_order'));
        }

        return $includeInactive ? $this->allCategories : array_values(array_filter($this->allCategories, fn ($c) => $c['active']));
    }

    public function categoryBySlug(string $slug): ?array
    {
        foreach ($this->categories(true) as $c) {
            if ($c['slug'] === $slug) {
                return $c;
            }
        }

        return null;
    }

    /** @return array<int, array> */
    public function categoriesById(): array
    {
        return array_column($this->categories(true), null, 'id');
    }

    public function get(int $id): array
    {
        return $this->find($id) ?? throw ApiException::notFound('Challenge');
    }

    public function find(int $id): ?array
    {
        return $this->load(self::CHALLENGE_SELECT.' where ch.id = :id', ['id' => $id])[0] ?? null;
    }

    /** @return list<array> */
    public function search(?string $categorySlug, ?int $branchId, ?string $type, ?bool $starter, ?string $q, bool $includeUnpublished): array
    {
        $sql = self::CHALLENGE_SELECT.' where c.active';
        $params = [];
        if (!$includeUnpublished) {
            $sql .= " and ch.status = 'PUBLISHED'";
        }
        if (null !== $categorySlug && '' !== trim($categorySlug)) {
            $sql .= ' and c.slug = :cat';
            $params['cat'] = $categorySlug;
        }
        if (null !== $branchId) {
            $sql .= ' and ch.branch_id = :branch';
            $params['branch'] = $branchId;
        }
        if (null !== $type && '' !== trim($type)) {
            $sql .= ' and ch.type = :type';
            $params['type'] = $type;
        }
        if (true === $starter) {
            $sql .= ' and ch.starter';
        }
        if (null !== $q && '' !== trim($q)) {
            $sql .= ' and (ch.title ilike :q or ch.summary ilike :q)';
            $params['q'] = '%'.trim($q).'%';
        }

        return $this->load($sql.' order by c.sort_order, ch.min_level, ch.id', $params);
    }

    /** Compact references used in feeds and lists. @return array<int, array> */
    public function briefs(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }
        $out = [];
        foreach ($this->db->fetchAllAssociative(
            'select ch.id, ch.slug, ch.title, ch.category_id, c.slug as category_slug, ch.type, ch.difficulty, ch.xp_reward
             from challenges ch join categories c on c.id = ch.category_id where ch.id in (?)',
            [array_values(array_unique($ids))], [ArrayParameterType::INTEGER]) as $r) {
            $out[(int) $r['id']] = [
                'id' => (int) $r['id'],
                'slug' => $r['slug'],
                'title' => $r['title'],
                'categoryId' => (int) $r['category_id'],
                'categorySlug' => $r['category_slug'],
                'type' => $r['type'],
                'difficulty' => $r['difficulty'],
                'xpReward' => (int) $r['xp_reward'],
            ];
        }

        return $out;
    }

    public static function isRepeatable(array $def): bool
    {
        return 'DAILY' === $def['type'] || 'WEEKLY' === $def['type'];
    }

    /** What players see: no status, and quiz questions without their answers. */
    public static function toPublic(array $def): array
    {
        $view = $def;
        unset($view['status']);
        if (null !== $def['quiz']) {
            $view['quiz'] = array_map(fn ($x) => ['q' => $x['q'], 'options' => $x['options']], $def['quiz']);
        }

        return $view;
    }

    /** @return list<array> */
    private function load(string $sql, array $params): array
    {
        $rows = $this->db->fetchAllAssociative($sql, $params);
        if ([] === $rows) {
            return [];
        }
        $ids = array_map(fn ($r) => (int) $r['id'], $rows);
        $steps = [];
        foreach ($this->db->fetchAllAssociative(
            'select id, challenge_id, title, position from challenge_steps where challenge_id in (?) order by position',
            [$ids], [ArrayParameterType::INTEGER]) as $s) {
            $steps[(int) $s['challenge_id']][] = ['id' => (int) $s['id'], 'title' => $s['title'], 'position' => (int) $s['position']];
        }
        $prereqs = [];
        foreach ($this->db->fetchAllAssociative(
            'select challenge_id, prerequisite_challenge_id from challenge_prerequisites where challenge_id in (?)',
            [$ids], [ArrayParameterType::INTEGER]) as $p) {
            $prereqs[(int) $p['challenge_id']][] = (int) $p['prerequisite_challenge_id'];
        }

        return array_map(fn ($r) => [
            'id' => (int) $r['id'],
            'slug' => $r['slug'],
            'categoryId' => (int) $r['category_id'],
            'categorySlug' => $r['category_slug'],
            'branchId' => (int) $r['branch_id'],
            'title' => $r['title'],
            'summary' => $r['summary'],
            'description' => $r['description'],
            'type' => $r['type'],
            'difficulty' => $r['difficulty'],
            'xpReward' => (int) $r['xp_reward'],
            'verificationPolicy' => $r['verification_policy'],
            'status' => $r['status'],
            'minLevel' => (int) $r['min_level'],
            'targetCount' => (int) $r['target_count'],
            'unit' => $r['unit'],
            'quiz' => null === $r['quiz'] ? null : array_map(fn ($q) => [
                'q' => $q['q'], 'options' => $q['options'], 'answer' => (int) $q['answer'],
            ], json_decode($r['quiz'], true)),
            'localNote' => $r['local_note'],
            'starter' => (bool) $r['starter'],
            'version' => (int) $r['version'],
            'steps' => $steps[(int) $r['id']] ?? [],
            'prerequisiteIds' => $prereqs[(int) $r['id']] ?? [],
        ], $rows);
    }
}
