package com.ecoquest;

import static org.springframework.security.test.web.servlet.request.SecurityMockMvcRequestPostProcessors.csrf;
import static org.springframework.security.test.web.servlet.request.SecurityMockMvcRequestPostProcessors.user;
import static org.springframework.test.web.servlet.request.MockMvcRequestBuilders.post;
import static org.springframework.test.web.servlet.result.MockMvcResultMatchers.status;

import com.ecoquest.identity.IdentityService;
import com.ecoquest.shared.security.AuthUser;
import java.time.Clock;
import java.time.Instant;
import java.time.ZoneOffset;
import java.util.concurrent.atomic.AtomicInteger;
import org.springframework.beans.factory.annotation.Autowired;
import org.springframework.boot.flyway.autoconfigure.FlywayMigrationStrategy;
import org.springframework.boot.test.context.SpringBootTest;
import org.springframework.boot.test.context.TestConfiguration;
import org.springframework.boot.webmvc.test.autoconfigure.AutoConfigureMockMvc;
import org.springframework.context.annotation.Bean;
import org.springframework.context.annotation.Primary;
import org.springframework.http.MediaType;
import org.springframework.jdbc.core.simple.JdbcClient;
import org.springframework.test.context.ActiveProfiles;
import org.springframework.test.web.servlet.MockMvc;
import org.springframework.test.web.servlet.request.MockHttpServletRequestBuilder;
import tools.jackson.databind.JsonNode;
import tools.jackson.databind.json.JsonMapper;

/** Boots the full application against the ecoquest_test database, rebuilt from migrations once per run. */
@SpringBootTest
@org.springframework.context.annotation.Import(IntegrationTestBase.Config.class)
@AutoConfigureMockMvc
@ActiveProfiles("test")
abstract class IntegrationTestBase {

    /** Sunday 2026-10-18, noon UTC: the ISO week then spans Mon 12th to Sun 18th. */
    static final Instant NOW = Instant.parse("2026-10-18T12:00:00Z");

    private static final AtomicInteger SEQ = new AtomicInteger();

    @TestConfiguration
    static class Config {
        @Bean
        @Primary
        Clock fixedClock() {
            return Clock.fixed(NOW, ZoneOffset.UTC);
        }

        @Bean
        FlywayMigrationStrategy cleanMigrate() {
            return flyway -> {
                flyway.clean();
                flyway.migrate();
            };
        }
    }

    @Autowired
    protected MockMvc mvc;

    @Autowired
    protected JdbcClient jdbc;

    @Autowired
    protected JsonMapper json;

    @Autowired
    protected IdentityService identity;

    /** Registers a fresh player through the public API and returns their principal. */
    protected AuthUser register() throws Exception {
        String name = "p" + System.nanoTime() % 100000 + "_" + SEQ.incrementAndGet();
        mvc.perform(post("/api/v1/auth/register").with(csrf()).contentType(MediaType.APPLICATION_JSON)
                        .content("""
                                {"email":"%s@example.com","username":"%s","password":"correct-horse-battery","adult":true,"timezone":"UTC"}"""
                                .formatted(name, name)))
                .andExpect(status().isCreated());
        return identity.loadUserByUsername(name);
    }

    protected AuthUser registerWithRole(String role) throws Exception {
        var u = register();
        jdbc.sql("update users set role = ? where id = ?").params(role, u.id()).update();
        return identity.loadUserByUsername(u.username());
    }

    protected MockHttpServletRequestBuilder as(AuthUser u, MockHttpServletRequestBuilder b) {
        return b.with(user(u)).with(csrf()).contentType(MediaType.APPLICATION_JSON);
    }

    protected JsonNode body(org.springframework.test.web.servlet.ResultActions r) throws Exception {
        return json.readTree(r.andReturn().getResponse().getContentAsString());
    }

    protected long challengeId(String slug) {
        return jdbc.sql("select id from challenges where slug = ?").param(slug).query(Long.class).single();
    }

    protected long totalXp(long userId) {
        return jdbc.sql("select coalesce(sum(amount), 0) from xp_transactions where user_id = ?").param(userId)
                .query(Long.class).single();
    }
}
