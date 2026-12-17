create table categories (
    id          bigint generated always as identity primary key,
    slug        text    not null unique,
    name        text    not null,
    description text    not null,
    icon        text    not null,
    color       text    not null,
    active      boolean not null default true,
    sort_order  int     not null default 0
);

create table skill_branches (
    id          bigint generated always as identity primary key,
    category_id bigint not null references categories (id),
    slug        text   not null,
    name        text   not null,
    description text   not null default '',
    sort_order  int    not null default 0,
    unique (category_id, slug)
);

create table challenges (
    id                  bigint generated always as identity primary key,
    slug                text        not null unique,
    category_id         bigint      not null references categories (id),
    branch_id           bigint      not null references skill_branches (id),
    title               text        not null,
    summary             text        not null,
    description         text        not null,
    type                text        not null check (type in ('ONE_TIME', 'DAILY', 'WEEKLY', 'MILESTONE', 'LEARNING', 'PROJECT')),
    difficulty          text        not null check (difficulty in ('TRIVIAL', 'EASY', 'MEDIUM', 'HARD', 'EPIC')),
    xp_reward           int         not null check (xp_reward > 0),
    verification_policy text        not null check (verification_policy in ('SELF', 'PHOTO_OPTIONAL', 'EVIDENCE_REQUIRED')),
    status              text        not null default 'PUBLISHED' check (status in ('DRAFT', 'PUBLISHED', 'ARCHIVED')),
    min_level           int         not null default 1,
    target_count        int         not null default 1 check (target_count > 0),
    unit                text,
    quiz                text        check (quiz is null or quiz::jsonb is not null),
    local_note          text,
    starter             boolean     not null default false,
    version             int         not null default 1,
    created_at          timestamptz not null default now(),
    updated_at          timestamptz not null default now()
);
create index challenges_category_idx on challenges (category_id, status);

create table challenge_steps (
    id           bigint generated always as identity primary key,
    challenge_id bigint not null references challenges (id) on delete cascade,
    title        text   not null,
    position     int    not null,
    unique (challenge_id, position)
);

create table challenge_prerequisites (
    challenge_id              bigint not null references challenges (id) on delete cascade,
    prerequisite_challenge_id bigint not null references challenges (id),
    primary key (challenge_id, prerequisite_challenge_id),
    check (challenge_id <> prerequisite_challenge_id)
);

-- Immutable snapshots so edits never change historic completion rewards.
create table challenge_versions (
    challenge_id bigint      not null references challenges (id) on delete cascade,
    version      int         not null,
    snapshot     text        not null check (snapshot::jsonb is not null),
    created_at   timestamptz not null default now(),
    primary key (challenge_id, version)
);
