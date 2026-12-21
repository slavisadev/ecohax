<?php

namespace App\Tests\Character;

use App\Character\CharacterService;
use App\Identity\IdentityService;
use App\Quests\QuestService;
use App\Shared\ApiException;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The heroes and companions added with the new crew.
 * Runs against the test database, inside a transaction that is rolled back after each test.
 */
final class NewCrewTest extends KernelTestCase
{
    private const array HEROES = ['explorer', 'guardian', 'innovator', 'nurturer', 'pathfinder', 'riverkeeper', 'apiarist', 'mender', 'seed_courier'];
    private const array COMPANIONS = ['dog', 'otter', 'cat', 'hedgehog', 'bird', 'owl', 'squirrel', 'rabbit', 'turtle'];

    private Connection $db;
    private CharacterService $characters;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->db = self::getContainer()->get(Connection::class);
        self::assertStringEndsWith('_test', (string) $this->db->fetchOne('select current_database()'), 'These tests write rows: they need the test database');
        $this->db->beginTransaction();
        $this->characters = self::getContainer()->get(CharacterService::class);
    }

    protected function tearDown(): void
    {
        $this->db->rollBack();
        parent::tearDown();
    }

    public function testCatalogListsNineHeroesAndNineCompanionsInUnlockOrder(): void
    {
        $bySlot = [];
        foreach ($this->characters->assets() as $a) {
            $bySlot[$a['slot']][] = $a['assetKey'];
        }

        self::assertSame(self::HEROES, $bySlot['BASE']);
        self::assertSame(self::COMPANIONS, $bySlot['COMPANION']);
        self::assertSame(
            [2 => 'otter', 3 => 'cat', 4 => 'hedgehog', 6 => 'bird', 7 => 'owl', 9 => 'squirrel', 11 => 'rabbit', 16 => 'turtle'],
            $this->db->fetchAllKeyValue("select l.level, a.asset_key from level_definitions l join avatar_assets a on a.id = l.reward_asset_id where a.slot = 'COMPANION' order by l.level"),
        );
    }

    public function testNewPlayerCanPickAnyOfTheNineHeroes(): void
    {
        $player = $this->player();

        foreach (self::HEROES as $hero) {
            self::assertSame($hero, $this->characters->update($player, null, $hero, null)['archetype']);
        }
    }

    public function testNewCompanionIsLockedUntilItsLevel(): void
    {
        $player = $this->player();

        try {
            $this->characters->equip($player, 'COMPANION', 'otter');
            self::fail('The otter is a level 2 reward');
        } catch (ApiException $e) {
            self::assertSame(403, $e->status);
        }

        $rewards = $this->playToLevelTwo($player);

        self::assertSame(['otter'], $rewards);
        self::assertSame('otter', $this->characters->equip($player, 'COMPANION', 'otter')['equipment']['COMPANION']);
        self::assertSame(['LEVEL', 2], $this->db->fetchNumeric(
            "select u.source_type, u.source_id from user_unlocks u join avatar_assets a on a.id = u.asset_id where u.user_id = ? and a.asset_key = 'otter'", [$player]));
    }

    private function player(): int
    {
        $name = 'crew'.bin2hex(random_bytes(6));

        return self::getContainer()->get(IdentityService::class)->register($name.'@example.invalid', $name, 'not-a-real-password', null, 'UTC')->id;
    }

    /** Completes daily quests through the real rules until the player reaches level 2. Returns the keys of the level rewards. */
    private function playToLevelTwo(int $player): array
    {
        $quests = self::getContainer()->get(QuestService::class);
        $rewards = [];
        foreach ($this->db->fetchFirstColumn(
            "select id from challenges where status = 'PUBLISHED' and type = 'DAILY' and verification_policy = 'SELF' and min_level <= 1 and quiz is null order by xp_reward desc, id") as $id) {
            $quests->start($player, (int) $id);
            $award = $quests->submit($player, (int) $id, null, null, null, null)['award'];
            foreach ($award['rewardAssetIds'] as $assetId) {
                $rewards[] = $this->db->fetchOne('select asset_key from avatar_assets where id = ?', [$assetId]);
            }
            if ($award['level'] >= 2) {
                return $rewards;
            }
        }
        self::fail('The daily quests did not reach level 2');
    }
}
