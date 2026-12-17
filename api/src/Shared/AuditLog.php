<?php

namespace App\Shared;

use Doctrine\DBAL\Connection;

/** Append-only audit trail for security- and moderation-relevant actions. */
final class AuditLog
{
    public function __construct(private readonly Connection $db)
    {
    }

    public function record(?int $actorId, string $action, ?string $targetType, ?int $targetId, ?string $details): void
    {
        $this->db->executeStatement(
            'insert into audit_events (actor_id, action, target_type, target_id, details) values (?, ?, ?, ?, ?)',
            [$actorId, $action, $targetType, $targetId, $details],
        );
    }
}
