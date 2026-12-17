<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Baseline: the schema and content seed created by the Flyway migrations V1–V6 of the Spring backend.
 * On a database that already has them (the live one), this migration only records itself as applied.
 */
final class Version20261016000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Baseline schema and content (former Flyway V1–V6)';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('users')) {
            $this->write('Schema already present (migrated from Flyway); nothing to do.');
            $this->addSql('select 1');

            return;
        }
        // Each file holds many statements (and a plpgsql body), which prepared statements cannot run.
        $pdo = $this->connection->getNativeConnection();
        foreach (glob(__DIR__.'/sql/V*.sql') as $file) {
            $pdo->exec((string) file_get_contents($file));
        }
        $this->addSql('select 1');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
