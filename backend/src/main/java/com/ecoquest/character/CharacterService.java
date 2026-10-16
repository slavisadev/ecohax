package com.ecoquest.character;

import com.ecoquest.character.CharacterModels.Asset;
import com.ecoquest.character.CharacterModels.CharacterView;
import com.ecoquest.character.CharacterModels.UnlockView;
import com.ecoquest.identity.IdentityEvents.UserRegistered;
import com.ecoquest.progression.ProgressionEvents.AchievementUnlocked;
import com.ecoquest.progression.ProgressionEvents.LevelReached;
import com.ecoquest.progression.ProgressionEvents.XpAwarded;
import com.ecoquest.shared.ApiException;
import java.time.Instant;
import java.util.Collection;
import java.util.HashMap;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;
import java.util.Set;
import org.springframework.context.event.EventListener;
import org.springframework.jdbc.core.simple.JdbcClient;
import org.springframework.stereotype.Service;
import org.springframework.transaction.annotation.Transactional;

/** Public API of the character module. Cosmetics only: nothing here affects progression. */
@Service
public class CharacterService {

    private final JdbcClient jdbc;

    CharacterService(JdbcClient jdbc) {
        this.jdbc = jdbc;
    }

    // ---- event handlers (synchronous: part of the transaction that caused them) --------------

    @EventListener
    void onRegistered(UserRegistered e) {
        long base = assetId("explorer");
        long characterId = jdbc.sql("insert into characters (user_id, name, base_avatar_id) values (?, ?, ?) returning id")
                .params(e.userId(), e.displayName(), base).query(Long.class).single();
        jdbc.sql("""
                insert into user_unlocks (user_id, asset_id, source_type)
                select ?, id, 'STARTER' from avatar_assets where starter""").param(e.userId()).update();
        for (var entry : Map.of("BACKGROUND", "bg_nature", "COMPANION", "dog", "TITLE", "title_beginner", "FRAME", "frame_wood").entrySet()) {
            jdbc.sql("insert into character_equipment (character_id, slot, avatar_asset_id) values (?, ?, ?)")
                    .params(characterId, entry.getKey(), assetId(entry.getValue())).update();
        }
    }

    @EventListener
    void onXp(XpAwarded e) {
        jdbc.sql("update characters set total_xp = ?, level = ?, updated_at = now() where user_id = ?")
                .params(e.totalXp(), e.level(), e.userId()).update();
    }

    @EventListener
    void onLevel(LevelReached e) {
        if (e.rewardAssetId() != null) unlock(e.userId(), e.rewardAssetId(), "LEVEL", (long) e.level());
    }

    @EventListener
    void onAchievement(AchievementUnlocked e) {
        if (e.rewardAssetId() != null) unlock(e.userId(), e.rewardAssetId(), "ACHIEVEMENT", e.achievementId());
    }

    private void unlock(long userId, long assetId, String source, Long sourceId) {
        jdbc.sql("insert into user_unlocks (user_id, asset_id, source_type, source_id) values (?, ?, ?, ?) on conflict do nothing")
                .params(userId, assetId, source, sourceId).update();
    }

    // ---- queries --------------------------------------------------------------------------

    @Transactional(readOnly = true)
    public CharacterView get(long userId) {
        var views = views(List.of(userId));
        var v = views.get(userId);
        if (v == null) throw ApiException.notFound("Character");
        return v;
    }

    @Transactional(readOnly = true)
    public Map<Long, CharacterView> views(Collection<Long> userIds) {
        Map<Long, CharacterView> out = new HashMap<>();
        if (userIds.isEmpty()) return out;
        Map<Long, Map<String, String>> equipment = new HashMap<>();
        Map<Long, String> titles = new HashMap<>();
        jdbc.sql("""
                select c.user_id, e.slot, a.asset_key, a.name from character_equipment e
                join characters c on c.id = e.character_id join avatar_assets a on a.id = e.avatar_asset_id
                where c.user_id in (:ids)""")
                .param("ids", Set.copyOf(userIds))
                .query((rs, n) -> {
                    equipment.computeIfAbsent(rs.getLong(1), k -> new LinkedHashMap<>()).put(rs.getString(2), rs.getString(3));
                    if ("TITLE".equals(rs.getString(2))) titles.put(rs.getLong(1), rs.getString(4));
                    return null;
                }).list();
        jdbc.sql("""
                select c.user_id, c.name, a.asset_key, c.level, c.total_xp, c.specialization_category_id
                from characters c join avatar_assets a on a.id = c.base_avatar_id where c.user_id in (:ids)""")
                .param("ids", Set.copyOf(userIds))
                .query((rs, n) -> {
                    long uid = rs.getLong(1);
                    Long spec = rs.getObject(6, Long.class);
                    return out.put(uid, new CharacterView(uid, rs.getString(2), rs.getString(3), rs.getInt(4),
                            rs.getLong(5), spec, equipment.getOrDefault(uid, Map.of()), titles.get(uid)));
                }).list();
        return out;
    }

    public List<Asset> assets() {
        return jdbc.sql("""
                select id, slot, asset_key, name, description, rarity, unlock_hint, starter
                from avatar_assets order by slot, sort_order""").query(Asset.class).list();
    }

    @Transactional(readOnly = true)
    public List<UnlockView> unlocks(long userId) {
        Map<Long, Instant> mine = new HashMap<>();
        jdbc.sql("select asset_id, unlocked_at from user_unlocks where user_id = ?").param(userId)
                .query((rs, n) -> mine.put(rs.getLong(1), rs.getTimestamp(2).toInstant())).list();
        return assets().stream().map(a -> new UnlockView(a, mine.containsKey(a.id()), mine.get(a.id()))).toList();
    }

    public List<Asset> assetsById(Collection<Long> ids) {
        if (ids.isEmpty()) return List.of();
        return assets().stream().filter(a -> ids.contains(a.id())).toList();
    }

    // ---- commands -------------------------------------------------------------------------

    @Transactional
    public CharacterView update(long userId, String name, String archetype, Long specializationCategoryId) {
        if (name != null) {
            jdbc.sql("update characters set name = ?, updated_at = now() where user_id = ?").params(name.trim(), userId).update();
        }
        if (archetype != null) {
            var asset = assets().stream().filter(a -> a.slot().equals("BASE") && a.assetKey().equals(archetype)).findFirst()
                    .orElseThrow(() -> ApiException.badRequest("bad_archetype", "Unknown archetype"));
            requireUnlocked(userId, asset.id());
            jdbc.sql("update characters set base_avatar_id = ?, updated_at = now() where user_id = ?").params(asset.id(), userId).update();
        }
        if (specializationCategoryId != null) {
            jdbc.sql("update characters set specialization_category_id = ?, updated_at = now() where user_id = ?")
                    .params(specializationCategoryId, userId).update();
        }
        return get(userId);
    }

    @Transactional
    public CharacterView equip(long userId, String slot, String assetKey) {
        if (!CharacterModels.EQUIP_SLOTS.contains(slot)) {
            throw ApiException.badRequest("bad_slot", "Unknown equipment slot");
        }
        long characterId = jdbc.sql("select id from characters where user_id = ?").param(userId).query(Long.class).single();
        if (assetKey == null || assetKey.isBlank()) {
            if ("TITLE".equals(slot) || "FRAME".equals(slot) || "BACKGROUND".equals(slot)) {
                throw ApiException.badRequest("slot_required", "This slot cannot be empty");
            }
            jdbc.sql("delete from character_equipment where character_id = ? and slot = ?").params(characterId, slot).update();
            return get(userId);
        }
        var asset = assets().stream().filter(a -> a.assetKey().equals(assetKey)).findFirst()
                .orElseThrow(() -> ApiException.notFound("Item"));
        if (!asset.slot().equals(slot)) {
            throw ApiException.badRequest("wrong_slot", "That item does not fit this slot");
        }
        requireUnlocked(userId, asset.id());
        jdbc.sql("""
                insert into character_equipment (character_id, slot, avatar_asset_id) values (?, ?, ?)
                on conflict (character_id, slot) do update set avatar_asset_id = excluded.avatar_asset_id""")
                .params(characterId, slot, asset.id()).update();
        return get(userId);
    }

    private void requireUnlocked(long userId, long assetId) {
        boolean ok = jdbc.sql("select exists(select 1 from user_unlocks where user_id = ? and asset_id = ?)")
                .params(userId, assetId).query(Boolean.class).single();
        if (!ok) throw ApiException.forbidden("You have not unlocked that item yet");
    }

    private long assetId(String key) {
        return jdbc.sql("select id from avatar_assets where asset_key = ?").param(key).query(Long.class).single();
    }
}
