<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221130000 extends AbstractMigration
{
    /** New heroes: key, name, description. Free to pick, like the first five. */
    private const array HEROES = [
        ['riverkeeper', 'The Riverkeeper', 'Keeps every drop where it belongs.'],
        ['apiarist', 'The Apiarist', 'Grows food and looks after the pollinators.'],
        ['mender', 'The Mender', 'Repairs first, replaces last.'],
        ['seed_courier', 'The Seed Courier', 'Travels light and leaves green behind.'],
    ];

    /** New companions: key, name, rarity, level that unlocks it. These levels had no reward before. */
    private const array COMPANIONS = [
        ['otter', 'Ripple the Otter', 'COMMON', 2],
        ['hedgehog', 'Bramble the Hedgehog', 'COMMON', 4],
        ['owl', 'Pollen the Owl', 'RARE', 7],
        ['squirrel', 'Hazel the Squirrel', 'RARE', 9],
    ];

    /** Companions in the order they unlock. The first five are the old order. */
    private const array ORDER = ['dog', 'otter', 'cat', 'hedgehog', 'bird', 'owl', 'squirrel', 'rabbit', 'turtle'];
    private const array OLD_ORDER = ['dog' => 17, 'cat' => 18, 'bird' => 19, 'rabbit' => 20, 'turtle' => 21];

    public function getDescription(): string
    {
        return 'New crew: four heroes (free for everyone) and four companions (rewards of levels 2, 4, 7 and 9)';
    }

    public function up(Schema $schema): void
    {
        foreach (self::HEROES as $i => [$key, $name, $description]) {
            $this->addSql("insert into avatar_assets (slot, asset_key, name, description, rarity, starter, sort_order) values ('BASE', ?, ?, ?, 'COMMON', true, ?)",
                [$key, $name, $description, 36 + $i]);
        }
        // Players who signed up before today get the new heroes too.
        $this->addSql("insert into user_unlocks (user_id, asset_id, source_type)
            select u.id, a.id, 'STARTER' from users u cross join avatar_assets a where a.asset_key in (?, ?, ?, ?) on conflict do nothing",
            array_column(self::HEROES, 0));

        foreach (self::COMPANIONS as [$key, $name, $rarity, $level]) {
            $this->addSql("insert into avatar_assets (slot, asset_key, name, description, rarity, unlock_hint, starter, sort_order) values ('COMPANION', ?, ?, ?, ?, ?, false, 0)",
                [$key, $name, 'Unlocked at level '.$level.'.', $rarity, 'Reach level '.$level]);
            $this->addSql('update level_definitions set reward_asset_id = (select id from avatar_assets where asset_key = ?) where level = ? and reward_asset_id is null', [$key, $level]);
            // Players already at that level get the companion they would have earned on the way.
            $this->addSql("insert into user_unlocks (user_id, asset_id, source_type, source_id)
                select c.user_id, a.id, 'LEVEL', ? from characters c cross join avatar_assets a where a.asset_key = ? and c.level >= ? on conflict do nothing",
                [$level, $key, $level]);
        }
        foreach (self::ORDER as $i => $key) {
            $this->addSql("update avatar_assets set sort_order = ? where slot = 'COMPANION' and asset_key = ?", [100 + $i, $key]);
        }
    }

    public function down(Schema $schema): void
    {
        $new = [...array_column(self::HEROES, 0), ...array_column(self::COMPANIONS, 0)];
        $in = "(select id from avatar_assets where asset_key in ('".implode("', '", $new)."'))";
        $this->addSql("update characters set base_avatar_id = (select id from avatar_assets where asset_key = 'explorer') where base_avatar_id in $in");
        $this->addSql("delete from character_equipment where avatar_asset_id in $in");
        $this->addSql("update level_definitions set reward_asset_id = null where reward_asset_id in $in");
        $this->addSql("delete from user_unlocks where asset_id in $in");
        $this->addSql("delete from avatar_assets where id in $in");
        foreach (self::OLD_ORDER as $key => $order) {
            $this->addSql('update avatar_assets set sort_order = ? where asset_key = ?', [$order, $key]);
        }
    }
}
