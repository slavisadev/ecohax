<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Google sign-in: users.google_sub, and users.auth_epoch to end the open sessions of an account';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('alter table users add column google_sub text');
        $this->addSql('create unique index users_google_sub_uq on users (google_sub)');
        $this->addSql('alter table users add column auth_epoch integer not null default 0');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('alter table users drop column auth_epoch');
        $this->addSql('drop index users_google_sub_uq');
        $this->addSql('alter table users drop column google_sub');
    }
}
