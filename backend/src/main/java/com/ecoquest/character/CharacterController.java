package com.ecoquest.character;

import com.ecoquest.character.CharacterModels.Asset;
import com.ecoquest.character.CharacterModels.CharacterView;
import com.ecoquest.character.CharacterModels.UnlockView;
import com.ecoquest.shared.security.AuthUser;
import jakarta.validation.Valid;
import jakarta.validation.constraints.Size;
import java.util.List;
import org.springframework.security.core.annotation.AuthenticationPrincipal;
import org.springframework.web.bind.annotation.GetMapping;
import org.springframework.web.bind.annotation.PatchMapping;
import org.springframework.web.bind.annotation.PathVariable;
import org.springframework.web.bind.annotation.PutMapping;
import org.springframework.web.bind.annotation.RequestBody;
import org.springframework.web.bind.annotation.RestController;

@RestController
class CharacterController {

    record CharacterUpdate(@Size(min = 1, max = 30) String name, String archetype, Long specializationCategoryId) {}

    record EquipRequest(String assetKey) {}

    private final CharacterService characters;

    CharacterController(CharacterService characters) {
        this.characters = characters;
    }

    @GetMapping("/api/v1/me/character")
    CharacterView get(@AuthenticationPrincipal AuthUser me) {
        return characters.get(me.id());
    }

    @PatchMapping("/api/v1/me/character")
    CharacterView update(@AuthenticationPrincipal AuthUser me, @Valid @RequestBody CharacterUpdate u) {
        return characters.update(me.id(), u.name(), u.archetype(), u.specializationCategoryId());
    }

    @GetMapping("/api/v1/me/unlocks")
    List<UnlockView> unlocks(@AuthenticationPrincipal AuthUser me) {
        return characters.unlocks(me.id());
    }

    @PutMapping("/api/v1/me/character/equipment/{slot}")
    CharacterView equip(@AuthenticationPrincipal AuthUser me, @PathVariable String slot, @RequestBody EquipRequest r) {
        return characters.equip(me.id(), slot.toUpperCase(), r.assetKey());
    }

    @GetMapping("/api/v1/avatar-assets")
    List<Asset> assets() {
        return characters.assets();
    }
}
