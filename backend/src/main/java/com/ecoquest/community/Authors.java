package com.ecoquest.community;

import com.ecoquest.catalog.CatalogService;
import com.ecoquest.character.CharacterService;
import com.ecoquest.community.CommunityModels.AuthorView;
import com.ecoquest.community.CommunityModels.CategoryRef;
import com.ecoquest.identity.IdentityService;
import com.ecoquest.identity.UserSummary;
import java.util.Collection;
import java.util.HashMap;
import java.util.Map;
import org.springframework.stereotype.Component;

/** Resolves author and category references for any user-generated content. */
@Component
public class Authors {

    private final IdentityService identity;
    private final CharacterService characters;
    private final CatalogService catalog;

    Authors(IdentityService identity, CharacterService characters, CatalogService catalog) {
        this.identity = identity;
        this.characters = characters;
        this.catalog = catalog;
    }

    public Map<Long, AuthorView> of(Collection<Long> userIds) {
        var summaries = identity.summaries(userIds);
        var chars = characters.views(userIds);
        Map<Long, AuthorView> out = new HashMap<>();
        for (Long id : userIds) {
            UserSummary s = summaries.getOrDefault(id, UserSummary.deleted(id));
            boolean gone = !s.active() && "deleted".equals(s.username());
            out.put(id, new AuthorView(id, s.username(), s.displayName(), gone ? null : chars.get(id)));
        }
        return out;
    }

    public Map<Long, CategoryRef> categories() {
        Map<Long, CategoryRef> out = new HashMap<>();
        catalog.categoriesById().forEach((id, c) -> out.put(id, new CategoryRef(id, c.slug(), c.name(), c.icon(), c.color())));
        return out;
    }
}
