<?php

namespace App\Character;

use App\Events\AchievementUnlocked;
use App\Events\LevelReached;
use App\Events\UserRegistered;
use App\Events\XpAwarded;
use App\Shared\ApiException;
use App\Shared\Json;
use App\Shared\Time;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/** Cosmetics only: nothing here affects progression. */
final class CharacterService
{
    public const array EQUIP_SLOTS = ['BACKGROUND', 'COMPANION', 'TITLE', 'FRAME'];
    public const array STARTER_EQUIPMENT = ['BACKGROUND' => 'bg_nature', 'COMPANION' => 'dog', 'TITLE' => 'title_beginner', 'FRAME' => 'frame_wood'];

    private ?array $assetCache = null;

    public function __construct(private readonly Connection $db)
    {
    }

    // ---- event listeners (synchronous: part of the transaction that caused them) ---------------

    #[AsEventListener]
    public function onRegistered(UserRegistered $e): void
    {
        $characterId = (int) $this->db->fetchOne('insert into characters (user_id, name, base_avatar_id) values (?, ?, ?) returning id',
            [$e->userId, $e->displayName, $this->assetId('explorer')]);
        $this->db->executeStatement("insert into user_unlocks (user_id, asset_id, source_type) select ?, id, 'STARTER' from avatar_assets where starter", [$e->userId]);
        foreach (self::STARTER_EQUIPMENT as $slot => $key) {
            $this->db->executeStatement('insert into character_equipment (character_id, slot, avatar_asset_id) values (?, ?, ?)',
                [$characterId, $slot, $this->assetId($key)]);
        }
    }

    #[AsEventListener]
    public function onXp(XpAwarded $e): void
    {
        $this->db->executeStatement('update characters set total_xp = ?, level = ?, updated_at = now() where user_id = ?', [$e->totalXp, $e->level, $e->userId]);
    }

    #[AsEventListener]
    public function onLevel(LevelReached $e): void
    {
        if (null !== $e->rewardAssetId) {
            $this->unlock($e->userId, $e->rewardAssetId, 'LEVEL', $e->level);
        }
    }

    #[AsEventListener]
    public function onAchievement(AchievementUnlocked $e): void
    {
        if (null !== $e->rewardAssetId) {
            $this->unlock($e->userId, $e->rewardAssetId, 'ACHIEVEMENT', $e->achievementId);
        }
    }

    private function unlock(int $userId, int $assetId, string $source, ?int $sourceId): void
    {
        $this->db->executeStatement('insert into user_unlocks (user_id, asset_id, source_type, source_id) values (?, ?, ?, ?) on conflict do nothing',
            [$userId, $assetId, $source, $sourceId]);
    }

    // ---- queries ------------------------------------------------------------------------------

    public function get(int $userId): array
    {
        return $this->views([$userId])[$userId] ?? throw ApiException::notFound('Character');
    }

    /** Everything needed to draw character cards. Equipment maps slot to asset key; title is the display text. */
    public function views(array $userIds): array
    {
        if ([] === $userIds) {
            return [];
        }
        $ids = [array_values(array_unique($userIds))];
        $types = [ArrayParameterType::INTEGER];
        $equipment = [];
        $titles = [];
        foreach ($this->db->fetchAllAssociative(
            'select c.user_id, e.slot, a.asset_key, a.name from character_equipment e
             join characters c on c.id = e.character_id join avatar_assets a on a.id = e.avatar_asset_id
             where c.user_id in (?)', $ids, $types) as $r) {
            $equipment[(int) $r['user_id']][$r['slot']] = $r['asset_key'];
            if ('TITLE' === $r['slot']) {
                $titles[(int) $r['user_id']] = $r['name'];
            }
        }
        $out = [];
        foreach ($this->db->fetchAllAssociative(
            'select c.user_id, c.name, a.asset_key, c.level, c.total_xp, c.specialization_category_id
             from characters c join avatar_assets a on a.id = c.base_avatar_id where c.user_id in (?)', $ids, $types) as $r) {
            $uid = (int) $r['user_id'];
            $out[$uid] = [
                'userId' => $uid,
                'name' => $r['name'],
                'archetype' => $r['asset_key'],
                'level' => (int) $r['level'],
                'totalXp' => (int) $r['total_xp'],
                'specializationCategoryId' => null === $r['specialization_category_id'] ? null : (int) $r['specialization_category_id'],
                'equipment' => Json::map($equipment[$uid] ?? []),
                'title' => $titles[$uid] ?? null,
            ];
        }

        return $out;
    }

    public function assets(): array
    {
        return $this->assetCache ??= array_map(fn ($r) => [
            'id' => (int) $r['id'],
            'slot' => $r['slot'],
            'assetKey' => $r['asset_key'],
            'name' => $r['name'],
            'description' => $r['description'],
            'rarity' => $r['rarity'],
            'unlockHint' => $r['unlock_hint'],
            'starter' => (bool) $r['starter'],
        ], $this->db->fetchAllAssociative(
            'select id, slot, asset_key, name, description, rarity, unlock_hint, starter from avatar_assets order by slot, sort_order'));
    }

    public function unlocks(int $userId): array
    {
        $mine = [];
        foreach ($this->db->fetchAllAssociative('select asset_id, unlocked_at from user_unlocks where user_id = ?', [$userId]) as $r) {
            $mine[(int) $r['asset_id']] = Time::iso($r['unlocked_at']);
        }

        return array_map(fn ($a) => ['asset' => $a, 'unlocked' => isset($mine[$a['id']]), 'unlockedAt' => $mine[$a['id']] ?? null], $this->assets());
    }

    // ---- commands -----------------------------------------------------------------------------

    public function update(int $userId, ?string $name, ?string $archetype, ?int $specializationCategoryId): array
    {
        if (null !== $name) {
            $this->db->executeStatement('update characters set name = ?, updated_at = now() where user_id = ?', [trim($name), $userId]);
        }
        if (null !== $archetype) {
            $asset = $this->findAsset(fn ($a) => 'BASE' === $a['slot'] && $a['assetKey'] === $archetype)
                ?? throw ApiException::badRequest('bad_archetype', 'Unknown archetype');
            $this->requireUnlocked($userId, $asset['id']);
            $this->db->executeStatement('update characters set base_avatar_id = ?, updated_at = now() where user_id = ?', [$asset['id'], $userId]);
        }
        if (null !== $specializationCategoryId) {
            $this->db->executeStatement('update characters set specialization_category_id = ?, updated_at = now() where user_id = ?',
                [$specializationCategoryId, $userId]);
        }

        return $this->get($userId);
    }

    public function equip(int $userId, string $slot, ?string $assetKey): array
    {
        if (!\in_array($slot, self::EQUIP_SLOTS, true)) {
            throw ApiException::badRequest('bad_slot', 'Unknown equipment slot');
        }
        $characterId = (int) $this->db->fetchOne('select id from characters where user_id = ?', [$userId]);
        if (null === $assetKey || '' === trim($assetKey)) {
            if ('COMPANION' !== $slot) {
                throw ApiException::badRequest('slot_required', 'This slot cannot be empty');
            }
            $this->db->executeStatement('delete from character_equipment where character_id = ? and slot = ?', [$characterId, $slot]);

            return $this->get($userId);
        }
        $asset = $this->findAsset(fn ($a) => $a['assetKey'] === $assetKey) ?? throw ApiException::notFound('Item');
        if ($asset['slot'] !== $slot) {
            throw ApiException::badRequest('wrong_slot', 'That item does not fit this slot');
        }
        $this->requireUnlocked($userId, $asset['id']);
        $this->db->executeStatement(
            'insert into character_equipment (character_id, slot, avatar_asset_id) values (?, ?, ?)
             on conflict (character_id, slot) do update set avatar_asset_id = excluded.avatar_asset_id', [$characterId, $slot, $asset['id']]);

        return $this->get($userId);
    }

    private function findAsset(callable $predicate): ?array
    {
        foreach ($this->assets() as $a) {
            if ($predicate($a)) {
                return $a;
            }
        }

        return null;
    }

    private function requireUnlocked(int $userId, int $assetId): void
    {
        if (!$this->db->fetchOne('select exists(select 1 from user_unlocks where user_id = ? and asset_id = ?)', [$userId, $assetId])) {
            throw ApiException::forbidden('You have not unlocked that item yet');
        }
    }

    private function assetId(string $key): int
    {
        return (int) $this->db->fetchOne('select id from avatar_assets where asset_key = ?', [$key]);
    }
}
