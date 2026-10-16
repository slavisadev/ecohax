create table users (
    id            bigint generated always as identity primary key,
    email         text        not null,
    username      text        not null,
    password_hash text        not null,
    role          text        not null default 'USER' check (role in ('USER', 'MODERATOR', 'ADMIN')),
    status        text        not null default 'ACTIVE' check (status in ('ACTIVE', 'SUSPENDED', 'DELETED')),
    adult_confirmed_at timestamptz not null,
    created_at    timestamptz not null default now(),
    deleted_at    timestamptz
);
create unique index users_email_uq on users (lower(email));
create unique index users_username_uq on users (lower(username));

create table user_profiles (
    user_id        bigint primary key references users (id),
    display_name   text        not null,
    bio            text,
    country        text,
    locale         text        not null default 'en',
    timezone       text        not null default 'UTC',
    visibility     text        not null default 'PUBLIC' check (visibility in ('PUBLIC', 'PRIVATE')),
    lifestyle      text        not null default '{}' check (lifestyle::jsonb is not null),
    starter_categories text    not null default '',
    onboarded_at   timestamptz,
    updated_at     timestamptz not null default now()
);

create table user_blocks (
    blocker_id bigint not null references users (id),
    blocked_id bigint not null references users (id),
    created_at timestamptz not null default now(),
    primary key (blocker_id, blocked_id),
    check (blocker_id <> blocked_id)
);
create index user_blocks_blocked_idx on user_blocks (blocked_id);

-- Shared audit trail (written by several modules).
create table audit_events (
    id          bigint generated always as identity primary key,
    actor_id    bigint references users (id),
    action      text        not null,
    target_type text,
    target_id   bigint,
    details     text,
    created_at  timestamptz not null default now()
);
create index audit_events_target_idx on audit_events (target_type, target_id);
