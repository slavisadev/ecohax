<?php

namespace App\Catalog;

use App\Catalog\Input\ChallengeInput;
use App\Shared\ApiException;
use App\Shared\AuditLog;
use App\Shared\Json;
use App\Shared\Security\AuthUser;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Content management. Every edit bumps the version and stores a snapshot, so past rewards stay intact. */
#[Route('/api/v1/admin/challenges')]
final class AdminCatalogController
{
    public function __construct(private readonly Connection $db, private readonly CatalogService $catalog, private readonly AuditLog $audit)
    {
    }

    #[Route('', methods: ['GET'])]
    public function list(#[MapQueryParameter] ?string $category = null, #[MapQueryParameter] ?string $q = null): Response
    {
        return Json::ok($this->catalog->search($category, null, null, null, $q, true));
    }

    #[Route('/{id<\d+>}', methods: ['GET'])]
    public function get(int $id): Response
    {
        return Json::ok($this->catalog->get($id));
    }

    #[Route('', methods: ['POST'])]
    public function create(#[CurrentUser] AuthUser $me, #[MapRequestPayload] ChallengeInput $in): Response
    {
        self::validate($in);
        $id = (int) $this->db->fetchOne(
            'insert into challenges (slug, category_id, branch_id, title, summary, description, type, difficulty,
               xp_reward, verification_policy, status, min_level, target_count, unit, quiz, local_note, starter)
             values (:slug, :cat, :branch, :title, :summary, :description, :type, :difficulty, :xp, :policy, :status,
               :minLevel, :target, :unit, :quiz, :note, :starter) returning id',
            $this->params($in), ['starter' => 'boolean']);
        $this->writeSteps($id, $in->steps);
        $this->writePrereqs($id, $in->prerequisiteIds);
        $this->snapshot($id, 1);
        $this->audit->record($me->id, 'challenge.create', 'CHALLENGE', $id, $in->slug);

        return Json::ok($this->catalog->get($id), 201);
    }

    #[Route('/{id<\d+>}', methods: ['PUT'])]
    public function update(#[CurrentUser] AuthUser $me, int $id, #[MapRequestPayload] ChallengeInput $in): Response
    {
        self::validate($in);
        $current = $this->catalog->get($id);
        if (\in_array($id, $in->prerequisiteIds ?? [], true)) {
            throw ApiException::badRequest('bad_prerequisite', 'A challenge cannot require itself');
        }
        $version = (int) $this->db->fetchOne(
            'update challenges set slug = :slug, category_id = :cat, branch_id = :branch, title = :title,
               summary = :summary, description = :description, type = :type, difficulty = :difficulty, xp_reward = :xp,
               verification_policy = :policy, status = :status, min_level = :minLevel, target_count = :target,
               unit = :unit, quiz = :quiz, local_note = :note, starter = :starter, version = version + 1, updated_at = now()
             where id = :id returning version',
            $this->params($in) + ['id' => $id], ['starter' => 'boolean']);
        $this->db->executeStatement('delete from challenge_prerequisites where challenge_id = ?', [$id]);
        // Steps are replaced only when they changed, so step progress survives other edits.
        if (null !== $in->steps && $in->steps !== array_column($current['steps'], 'title')) {
            $this->db->executeStatement('delete from challenge_steps where challenge_id = ?', [$id]);
            $this->writeSteps($id, $in->steps);
        }
        $this->writePrereqs($id, $in->prerequisiteIds);
        $this->snapshot($id, $version);
        $this->audit->record($me->id, 'challenge.update', 'CHALLENGE', $id, 'v'.$version);

        return Json::ok($this->catalog->get($id));
    }

    private static function validate(ChallengeInput $in): void
    {
        if (!\in_array($in->type, CatalogService::TYPES, true)) {
            throw ApiException::badRequest('bad_type', 'Unknown challenge type');
        }
        if (!\in_array($in->difficulty, CatalogService::DIFFICULTIES, true)) {
            throw ApiException::badRequest('bad_difficulty', 'Unknown difficulty');
        }
        if (!\in_array($in->verificationPolicy, CatalogService::POLICIES, true)) {
            throw ApiException::badRequest('bad_policy', 'Unknown verification policy');
        }
        if ('LEARNING' === $in->type && [] === ($in->quiz ?? [])) {
            throw ApiException::badRequest('quiz_required', 'Learning challenges need at least one quiz question');
        }
        foreach ($in->quiz ?? [] as $q) {
            $options = $q['options'] ?? null;
            $answer = $q['answer'] ?? -1;
            if (!\is_array($q) || !\is_string($q['q'] ?? null) || !\is_array($options) || \count($options) < 2
                || !\is_int($answer) || $answer < 0 || $answer >= \count($options)) {
                throw ApiException::badRequest('bad_quiz', 'Each question needs 2+ options and a valid answer');
            }
        }
        if ('PROJECT' === $in->type && [] === ($in->steps ?? [])) {
            throw ApiException::badRequest('steps_required', 'Project challenges need steps');
        }
    }

    private function params(ChallengeInput $in): array
    {
        $categoryId = $this->db->fetchOne('select category_id from skill_branches where id = ?', [$in->branchId]);
        if (false === $categoryId) {
            throw ApiException::badRequest('bad_branch', 'Unknown skill branch');
        }

        return [
            'slug' => $in->slug,
            'cat' => (int) $categoryId,
            'branch' => $in->branchId,
            'title' => trim($in->title),
            'summary' => trim($in->summary),
            'description' => trim($in->description),
            'type' => $in->type,
            'difficulty' => $in->difficulty,
            'xp' => $in->xpReward,
            'policy' => $in->verificationPolicy,
            'status' => $in->status,
            'minLevel' => $in->minLevel,
            'target' => $in->targetCount,
            'unit' => null === $in->unit || '' === trim($in->unit) ? null : $in->unit,
            'quiz' => [] === ($in->quiz ?? []) ? null : Json::encode(array_map(
                fn ($q) => ['q' => $q['q'], 'options' => array_values($q['options']), 'answer' => $q['answer']], $in->quiz)),
            'note' => null === $in->localNote || '' === trim($in->localNote) ? null : $in->localNote,
            'starter' => $in->starter,
        ];
    }

    private function writeSteps(int $id, ?array $steps): void
    {
        foreach (array_values($steps ?? []) as $i => $title) {
            $this->db->executeStatement('insert into challenge_steps (challenge_id, title, position) values (?, ?, ?)', [$id, trim($title), $i + 1]);
        }
    }

    private function writePrereqs(int $id, ?array $prereqs): void
    {
        foreach ($prereqs ?? [] as $p) {
            $this->catalog->get($p);
            $this->db->executeStatement('insert into challenge_prerequisites values (?, ?) on conflict do nothing', [$id, $p]);
        }
    }

    private function snapshot(int $id, int $version): void
    {
        $this->db->executeStatement('insert into challenge_versions (challenge_id, version, snapshot) values (?, ?, ?)',
            [$id, $version, Json::encode($this->catalog->get($id))]);
    }
}
