package com.ecoquest;

import static org.assertj.core.api.Assertions.assertThat;
import static org.springframework.test.web.servlet.request.MockMvcRequestBuilders.delete;
import static org.springframework.test.web.servlet.request.MockMvcRequestBuilders.get;
import static org.springframework.test.web.servlet.result.MockMvcResultMatchers.status;

import org.junit.jupiter.api.Test;

class AdminUserTests extends IntegrationTestBase {

    @Test
    void adminDeletesAnAccountByAnonymisingIt() throws Exception {
        var admin = registerWithRole("ADMIN");
        var moderator = registerWithRole("MODERATOR");
        var victim = register();

        mvc.perform(as(moderator, delete("/api/v1/admin/users/{id}", victim.id()))).andExpect(status().isForbidden());
        mvc.perform(as(admin, delete("/api/v1/admin/users/{id}", admin.id()))).andExpect(status().isBadRequest());

        mvc.perform(as(admin, delete("/api/v1/admin/users/{id}", victim.id()))).andExpect(status().isNoContent());

        var row = jdbc.sql("select status, username, email from users where id = ?").param(victim.id())
                .query((rs, i) -> new String[] {rs.getString(1), rs.getString(2), rs.getString(3)}).single();
        assertThat(row[0]).isEqualTo("DELETED");
        assertThat(row[1]).startsWith("deleted_");
        assertThat(row[2]).endsWith("@invalid");
        mvc.perform(get("/api/v1/users/{u}", victim.username())).andExpect(status().isNotFound());
        mvc.perform(as(admin, delete("/api/v1/admin/users/{id}", victim.id()))).andExpect(status().isNotFound());
    }
}
