package com.ecoquest.shared;

import org.springframework.jdbc.core.simple.JdbcClient;
import org.springframework.stereotype.Component;

/** Append-only audit trail for security- and moderation-relevant actions. */
@Component
public class AuditLog {

    private final JdbcClient jdbc;

    AuditLog(JdbcClient jdbc) {
        this.jdbc = jdbc;
    }

    public void record(Long actorId, String action, String targetType, Long targetId, String details) {
        jdbc.sql("insert into audit_events (actor_id, action, target_type, target_id, details) values (?, ?, ?, ?, ?)")
                .params(actorId, action, targetType, targetId, details)
                .update();
    }
}
