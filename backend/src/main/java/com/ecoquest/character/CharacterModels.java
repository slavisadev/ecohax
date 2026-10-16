package com.ecoquest.character;

import java.time.Instant;
import java.util.Map;

public final class CharacterModels {

    private CharacterModels() {}

    public static final java.util.List<String> EQUIP_SLOTS = java.util.List.of("BACKGROUND", "COMPANION", "TITLE", "FRAME");

    public record Asset(long id, String slot, String assetKey, String name, String description, String rarity,
                        String unlockHint, boolean starter) {}

    /** Everything needed to draw a character card. Equipment maps slot to asset key; title is the display text. */
    public record CharacterView(long userId, String name, String archetype, int level, long totalXp,
                                Long specializationCategoryId, Map<String, String> equipment, String title) {}

    public record UnlockView(Asset asset, boolean unlocked, Instant unlockedAt) {}
}
