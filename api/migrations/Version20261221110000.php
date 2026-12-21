<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Premium subscriptions paid through PayPal. The plans are seeded here. Their PayPal ids are stored per
 * PayPal environment by `app:billing:paypal-setup`, so sandbox ids are never used with live keys.
 */
final class Version20261221110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Billing: plans, PayPal subscriptions, payments and webhook events';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            create table billing_plans (
                slug             text primary key,
                name             text    not null,
                price_cents      integer not null check (price_cents > 0),
                currency         text    not null default 'USD',
                billing_interval text    not null default 'MONTH' check (billing_interval in ('MONTH')),
                active           boolean not null default true
            )
            SQL);
        $this->addSql(<<<'SQL'
            create table billing_paypal_plans (
                plan_slug         text not null references billing_plans (slug),
                paypal_env        text not null check (paypal_env in ('sandbox', 'live')),
                paypal_product_id text not null,
                paypal_plan_id    text not null,
                created_at        timestamptz not null default now(),
                primary key (plan_slug, paypal_env)
            )
            SQL);
        $this->addSql('create unique index billing_paypal_plans_plan_uq on billing_paypal_plans (paypal_env, paypal_plan_id)');
        $this->addSql(<<<'SQL'
            create table billing_subscriptions (
                id                     bigint generated always as identity primary key,
                user_id                bigint not null references users (id),
                plan_slug              text   not null references billing_plans (slug),
                paypal_env             text   not null check (paypal_env in ('sandbox', 'live')),
                paypal_subscription_id text   not null,
                status                 text   not null check (status in ('APPROVAL_PENDING', 'ACTIVE', 'SUSPENDED', 'CANCELLED', 'EXPIRED')),
                started_at             timestamptz,
                current_period_end     timestamptz,
                cancelled_at           timestamptz,
                created_at             timestamptz not null default now(),
                updated_at             timestamptz not null default now()
            )
            SQL);
        $this->addSql('create unique index billing_subscriptions_paypal_uq on billing_subscriptions (paypal_subscription_id)');
        $this->addSql('create index billing_subscriptions_user_idx on billing_subscriptions (user_id)');
        $this->addSql("create unique index billing_subscriptions_one_active_uq on billing_subscriptions (user_id, paypal_env) where status = 'ACTIVE'");
        $this->addSql(<<<'SQL'
            create table billing_payments (
                id              bigint generated always as identity primary key,
                subscription_id bigint  not null references billing_subscriptions (id),
                paypal_sale_id  text    not null,
                amount_cents    integer not null,
                currency        text    not null,
                paid_at         timestamptz not null,
                created_at      timestamptz not null default now()
            )
            SQL);
        $this->addSql('create unique index billing_payments_sale_uq on billing_payments (paypal_sale_id)');
        $this->addSql('create index billing_payments_subscription_idx on billing_payments (subscription_id)');
        $this->addSql(<<<'SQL'
            create table billing_webhook_events (
                paypal_event_id text primary key,
                event_type      text not null,
                received_at     timestamptz not null default now()
            )
            SQL);
        $this->addSql("insert into billing_plans (slug, name, price_cents) values ('sprout', 'Sprout', 300), ('grove', 'Grove', 500), ('canopy', 'Canopy', 1000)");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('drop table billing_webhook_events');
        $this->addSql('drop table billing_payments');
        $this->addSql('drop table billing_subscriptions');
        $this->addSql('drop table billing_paypal_plans');
        $this->addSql('drop table billing_plans');
    }
}
