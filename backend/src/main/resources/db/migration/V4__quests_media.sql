create table media (
    id          bigint generated always as identity primary key,
    owner_id    bigint      not null references users (id),
    purpose     text        not null check (purpose in ('EVIDENCE', 'POST')),
    visibility  text        not null check (visibility in ('PUBLIC', 'PRIVATE')),
    status      text        not null default 'PENDING' check (status in ('PENDING', 'UPLOADED', 'READY', 'REJECTED', 'DELETED')),
    storage_key text,
    thumb_key   text,
    mime_type   text,
    width       int,
    height      int,
    size_bytes  bigint,
    created_at  timestamptz not null default now()
);
create index media_owner_idx on media (owner_id);

create table user_challenges (
    id           bigint generated always as identity primary key,
    user_id      bigint      not null references users (id),
    challenge_id bigint      not null references challenges (id),
    status       text        not null default 'ACTIVE' check (status in ('ACTIVE', 'COMPLETED', 'ABANDONED')),
    started_at   timestamptz not null default now(),
    unique (user_id, challenge_id)
);

create table user_habit_logs (
    id                bigint generated always as identity primary key,
    user_challenge_id bigint      not null references user_challenges (id) on delete cascade,
    activity_date     date        not null,
    value             int         not null default 1 check (value > 0),
    created_at        timestamptz not null default now(),
    unique (user_challenge_id, activity_date)
);

create table user_step_progress (
    user_challenge_id bigint      not null references user_challenges (id) on delete cascade,
    step_id           bigint      not null references challenge_steps (id) on delete cascade,
    completed_at      timestamptz not null default now(),
    primary key (user_challenge_id, step_id)
);

create table challenge_completions (
    id                bigint generated always as identity primary key,
    user_challenge_id bigint      not null references user_challenges (id),
    user_id           bigint      not null references users (id),
    challenge_id      bigint      not null references challenges (id),
    challenge_version int         not null,
    period_key        text        not null,
    status            text        not null check (status in ('PENDING_REVIEW', 'APPROVED', 'REJECTED', 'REVERSED')),
    xp_reward         int         not null,
    note              text,
    idempotency_key   text,
    streak            int         not null default 1,
    submitted_at      timestamptz not null default now(),
    approved_at       timestamptz,
    unique (user_challenge_id, period_key)
);
create unique index challenge_completions_idem_uq on challenge_completions (user_id, idempotency_key)
    where idempotency_key is not null;
create index challenge_completions_status_idx on challenge_completions (status, submitted_at);

alter table xp_transactions
    add constraint xp_transactions_completion_fk foreign key (completion_id) references challenge_completions (id);

create table completion_evidence (
    id            bigint generated always as identity primary key,
    completion_id bigint not null references challenge_completions (id) on delete cascade,
    media_id      bigint not null references media (id),
    evidence_type text   not null default 'PHOTO'
);
