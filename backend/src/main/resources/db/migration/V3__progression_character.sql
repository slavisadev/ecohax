create table avatar_assets (
    id          bigint generated always as identity primary key,
    slot        text    not null check (slot in ('BASE', 'BACKGROUND', 'COMPANION', 'TITLE', 'FRAME')),
    asset_key   text    not null unique,
    name        text    not null,
    description text    not null default '',
    rarity      text    not null default 'COMMON' check (rarity in ('COMMON', 'RARE', 'EPIC', 'LEGENDARY')),
    unlock_hint text    not null default '',
    starter     boolean not null default false,
    sort_order  int     not null default 0
);

create table characters (
    id                bigint generated always as identity primary key,
    user_id           bigint      not null unique references users (id),
    name              text        not null,
    base_avatar_id    bigint      not null references avatar_assets (id),
    specialization_category_id bigint references categories (id),
    level             int         not null default 1,
    total_xp          bigint      not null default 0,
    created_at        timestamptz not null default now(),
    updated_at        timestamptz not null default now()
);

create table character_equipment (
    character_id    bigint not null references characters (id) on delete cascade,
    slot            text   not null check (slot in ('BACKGROUND', 'COMPANION', 'TITLE', 'FRAME')),
    avatar_asset_id bigint not null references avatar_assets (id),
    primary key (character_id, slot)
);

create table user_unlocks (
    user_id     bigint      not null references users (id),
    asset_id    bigint      not null references avatar_assets (id),
    unlocked_at timestamptz not null default now(),
    source_type text        not null,
    source_id   bigint,
    primary key (user_id, asset_id)
);

create table level_definitions (
    level             int primary key,
    required_total_xp bigint not null,
    tier              text   not null,
    reward_asset_id   bigint references avatar_assets (id)
);

-- Append-only XP ledger. Every row counts toward overall XP and its category.
create table xp_transactions (
    id            bigint generated always as identity primary key,
    user_id       bigint      not null references users (id),
    category_id   bigint      not null references categories (id),
    completion_id bigint,
    amount        int         not null,
    reason        text        not null check (reason in ('COMPLETION', 'REVERSAL', 'ADJUSTMENT')),
    reverses_id   bigint unique references xp_transactions (id),
    created_at    timestamptz not null default now()
);
create unique index xp_transactions_award_uq on xp_transactions (completion_id) where reason = 'COMPLETION';
create index xp_transactions_user_idx on xp_transactions (user_id, category_id);

create function xp_transactions_immutable() returns trigger language plpgsql as $$
begin
    raise exception 'xp_transactions is append-only';
end $$;
create trigger xp_transactions_no_update before update or delete on xp_transactions
    for each row execute function xp_transactions_immutable();

create table user_category_progress (
    user_id     bigint not null references users (id),
    category_id bigint not null references categories (id),
    level       int    not null default 1,
    total_xp    bigint not null default 0,
    completions int    not null default 0,
    primary key (user_id, category_id)
);

create table user_stats (
    user_id            bigint primary key references users (id),
    completions_total  int not null default 0,
    photo_completions  int not null default 0,
    posts_shared       int not null default 0,
    comments_written   int not null default 0,
    discussion_posts   int not null default 0,
    best_daily_streak  int not null default 0,
    best_weekly_streak int not null default 0
);

create table achievements (
    id              bigint generated always as identity primary key,
    code            text not null unique,
    name            text not null,
    description     text not null,
    family          text not null,
    icon            text not null,
    criteria        text not null check (criteria::jsonb is not null),
    reward_asset_id bigint references avatar_assets (id),
    sort_order      int  not null default 0
);

create table user_achievements (
    user_id           bigint      not null references users (id),
    achievement_id    bigint      not null references achievements (id),
    awarded_at        timestamptz not null default now(),
    showcase_position smallint check (showcase_position between 1 and 3),
    primary key (user_id, achievement_id)
);
create unique index user_achievements_showcase_uq on user_achievements (user_id, showcase_position)
    where showcase_position is not null;
