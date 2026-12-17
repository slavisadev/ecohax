<?php

namespace App\Community;

use App\Catalog\CatalogService;
use App\Character\CharacterService;
use App\Identity\IdentityService;

/** Resolves author and category references for any user-generated content. */
final class Authors
{
    public function __construct(
        private readonly IdentityService $identity,
        private readonly CharacterService $characters,
        private readonly CatalogService $catalog,
    ) {
    }

    /** @return array<int, array{id: int, username: string, displayName: string, character: array|null}> */
    public function of(array $userIds): array
    {
        $userIds = array_values(array_unique($userIds));
        $summaries = $this->identity->summaries($userIds);
        $chars = $this->characters->views($userIds);
        $out = [];
        foreach ($userIds as $id) {
            $s = $summaries[$id] ?? IdentityService::deletedSummary($id);
            $gone = !$s['active'] && 'deleted' === $s['username'];
            $out[$id] = ['id' => $id, 'username' => $s['username'], 'displayName' => $s['displayName'], 'character' => $gone ? null : ($chars[$id] ?? null)];
        }

        return $out;
    }

    /** @return array<int, array> */
    public function categories(): array
    {
        return array_map(fn ($c) => ['id' => $c['id'], 'slug' => $c['slug'], 'name' => $c['name'], 'icon' => $c['icon'], 'color' => $c['color']],
            $this->catalog->categoriesById());
    }
}
