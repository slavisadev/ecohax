<?php

namespace App\Grove;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * The Creekside grove on the home screen: a keepsake of six everyday habits.
 * A habit is done once the player has an approved completion, on any date, of a quest mapped to it.
 * The grove is cosmetic. It reads completions and awards nothing.
 */
final class GroveService
{
    /**
     * Habit key (as in the web app's grove quest list) => slugs of the quests that count for it.
     * The web app links a habit to the first published quest of its list.
     */
    public const array HABITS = [
        'grove-water' => ['no-disposable-bottle', 'reusable-bottle'],
        'grove-bike' => ['walk-short-trip', 'transit-day'],
        'grove-food' => ['leftovers'],
        'grove-bag' => ['reusable-bags'],
        'grove-light' => ['lights-off'],
        'grove-plant' => ['water-plants-evening'],
    ];

    public function __construct(private readonly Connection $db)
    {
    }

    /** @return array{count: int, habits: list<array{key: string, challengeId: ?int, done: bool}>} */
    public function view(int $userId): array
    {
        $bySlug = [];
        foreach ($this->db->fetchAllAssociative(
            "select ch.id, ch.slug, ch.status = 'PUBLISHED' as published,
                    exists(select 1 from user_challenges uc
                           join challenge_completions c on c.user_challenge_id = uc.id
                           where uc.user_id = ? and uc.challenge_id = ch.id and c.status = 'APPROVED') as done
             from challenges ch where ch.slug in (?)",
            [$userId, array_merge(...array_values(self::HABITS))],
            [1 => ArrayParameterType::STRING]) as $r) {
            $bySlug[$r['slug']] = $r;
        }

        $habits = [];
        $count = 0;
        foreach (self::HABITS as $key => $slugs) {
            $challengeId = null;
            $done = false;
            foreach ($slugs as $slug) {
                $r = $bySlug[$slug] ?? null;
                if (null === $r) {
                    continue;
                }
                $done = $done || $r['done'];
                if (null === $challengeId && $r['published']) {
                    $challengeId = (int) $r['id'];
                }
            }
            $count += $done ? 1 : 0;
            $habits[] = ['key' => $key, 'challengeId' => $challengeId, 'done' => $done];
        }

        return ['count' => $count, 'habits' => $habits];
    }
}
