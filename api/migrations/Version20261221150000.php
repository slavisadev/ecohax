<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Business pages: pilot requests from /business and the funnel counts behind them.
 * Funnel rows hold no account, address or contact detail: one row per event, visitor hash and day.
 */
final class Version20261221150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Business: pilot requests and funnel events';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            create table business_pilot_requests (
                id              bigint generated always as identity primary key,
                request_key     text    not null,
                name            text    not null,
                email           text    not null,
                company         text    not null,
                team_size       integer not null check (team_size > 0),
                preferred_start date,
                created_at      timestamptz not null default now()
            )
            SQL);
        $this->addSql('create unique index business_pilot_requests_key_uq on business_pilot_requests (request_key)');
        $this->addSql(<<<'SQL'
            create table business_funnel_events (
                id         bigint generated always as identity primary key,
                event      text not null check (event in ('business_view', 'demo_start', 'demo_forest_change', 'demo_report_preview', 'pilot_cta', 'pilot_request')),
                visitor    text not null,
                day        date not null default current_date,
                created_at timestamptz not null default now()
            )
            SQL);
        $this->addSql('create unique index business_funnel_events_uq on business_funnel_events (day, event, visitor)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('drop table business_funnel_events');
        $this->addSql('drop table business_pilot_requests');
    }
}
