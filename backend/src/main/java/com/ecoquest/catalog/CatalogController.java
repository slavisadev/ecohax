package com.ecoquest.catalog;

import com.ecoquest.catalog.CatalogModels.Category;
import com.ecoquest.catalog.CatalogModels.ChallengeDef;
import com.ecoquest.catalog.CatalogModels.ChallengeView;
import com.ecoquest.shared.ApiException;
import com.ecoquest.shared.security.AuthUser;
import java.util.List;
import org.springframework.security.core.annotation.AuthenticationPrincipal;
import org.springframework.web.bind.annotation.GetMapping;
import org.springframework.web.bind.annotation.PathVariable;
import org.springframework.web.bind.annotation.RequestParam;
import org.springframework.web.bind.annotation.RestController;

@RestController
class CatalogController {

    private final CatalogService catalog;

    CatalogController(CatalogService catalog) {
        this.catalog = catalog;
    }

    @GetMapping("/api/v1/categories")
    List<Category> categories() {
        return catalog.categories(false);
    }

    @GetMapping("/api/v1/challenges")
    List<ChallengeView> challenges(@RequestParam(required = false) String category,
                                   @RequestParam(required = false) Long branch,
                                   @RequestParam(required = false) String type,
                                   @RequestParam(required = false) Boolean starter,
                                   @RequestParam(required = false) String q) {
        return catalog.search(category, branch, type, starter, q, false).stream().map(ChallengeDef::toPublic).toList();
    }

    @GetMapping("/api/v1/challenges/{id}")
    ChallengeView challenge(@PathVariable long id, @AuthenticationPrincipal AuthUser me) {
        var def = catalog.get(id);
        boolean admin = me != null && "ADMIN".equals(me.role());
        if (!"PUBLISHED".equals(def.status()) && !admin) {
            throw ApiException.notFound("Challenge");
        }
        return def.toPublic();
    }
}
