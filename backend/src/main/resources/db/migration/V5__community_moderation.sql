create table journals (
    id          bigint generated always as identity primary key,
    owner_id    bigint      not null references users (id),
    category_id bigint references categories (id),
    title       text        not null,
    description text        not null default '',
    created_at  timestamptz not null default now()
);

create table posts (
    id             bigint generated always as identity primary key,
    author_id      bigint      not null references users (id),
    completion_id  bigint unique references challenge_completions (id),
    challenge_id   bigint references challenges (id),
    category_id    bigint references categories (id),
    journal_id     bigint references journals (id),
    xp_earned      int,
    body           text        not null,
    visibility     text        not null default 'PUBLIC' check (visibility in ('PUBLIC', 'FOLLOWERS')),
    status         text        not null default 'VISIBLE' check (status in ('VISIBLE', 'HIDDEN', 'REMOVED')),
    comment_count  int         not null default 0,
    reaction_count int         not null default 0,
    created_at     timestamptz not null default now()
);
create index posts_feed_idx on posts (status, id desc);
create index posts_author_idx on posts (author_id, id desc);

create table post_media (
    post_id  bigint not null references posts (id) on delete cascade,
    media_id bigint not null references media (id),
    position int    not null,
    primary key (post_id, media_id)
);

create table comments (
    id         bigint generated always as identity primary key,
    post_id    bigint      not null references posts (id),
    parent_id  bigint references comments (id),
    author_id  bigint      not null references users (id),
    body       text        not null,
    status     text        not null default 'VISIBLE' check (status in ('VISIBLE', 'HIDDEN', 'REMOVED')),
    created_at timestamptz not null default now()
);
create index comments_post_idx on comments (post_id, id);

create table reactions (
    id            bigint generated always as identity primary key,
    user_id       bigint      not null references users (id),
    target_type   text        not null check (target_type in ('POST')),
    target_id     bigint      not null,
    reaction_type text        not null check (reaction_type in ('LIKE', 'INSPIRED', 'CHEER')),
    created_at    timestamptz not null default now(),
    unique (user_id, target_type, target_id)
);

create table follows (
    follower_id bigint      not null references users (id),
    followed_id bigint      not null references users (id),
    created_at  timestamptz not null default now(),
    primary key (follower_id, followed_id),
    check (follower_id <> followed_id)
);
create index follows_followed_idx on follows (followed_id);

create table discussion_topics (
    id               bigint generated always as identity primary key,
    category_id      bigint      not null references categories (id),
    author_id        bigint      not null references users (id),
    kind             text        not null check (kind in ('QUESTION', 'GUIDE', 'EXPERIENCE', 'LOCAL')),
    title            text        not null,
    body             text        not null,
    challenge_id     bigint references challenges (id),
    status           text        not null default 'VISIBLE' check (status in ('VISIBLE', 'HIDDEN', 'REMOVED')),
    reply_count      int         not null default 0,
    last_activity_at timestamptz not null default now(),
    created_at       timestamptz not null default now()
);
create index discussion_topics_category_idx on discussion_topics (category_id, last_activity_at desc);

create table discussion_replies (
    id         bigint generated always as identity primary key,
    topic_id   bigint      not null references discussion_topics (id),
    parent_id  bigint references discussion_replies (id),
    author_id  bigint      not null references users (id),
    body       text        not null,
    status     text        not null default 'VISIBLE' check (status in ('VISIBLE', 'HIDDEN', 'REMOVED')),
    created_at timestamptz not null default now()
);
create index discussion_replies_topic_idx on discussion_replies (topic_id, id);

create table reports (
    id          bigint generated always as identity primary key,
    reporter_id bigint      not null references users (id),
    target_type text        not null check (target_type in ('POST', 'COMMENT', 'TOPIC', 'REPLY', 'USER')),
    target_id   bigint      not null,
    reason      text        not null check (reason in ('SPAM', 'HARASSMENT', 'INAPPROPRIATE', 'MISINFORMATION', 'PRIVACY', 'CHEATING', 'OTHER')),
    details     text,
    status      text        not null default 'OPEN' check (status in ('OPEN', 'RESOLVED', 'DISMISSED')),
    created_at  timestamptz not null default now(),
    resolved_at timestamptz,
    unique (reporter_id, target_type, target_id)
);
create index reports_status_idx on reports (status, created_at);

create table moderation_actions (
    id           bigint generated always as identity primary key,
    moderator_id bigint      references users (id),
    target_type  text        not null,
    target_id    bigint      not null,
    action       text        not null,
    reason       text,
    created_at   timestamptz not null default now()
);

create table challenge_reviews (
    id            bigint generated always as identity primary key,
    completion_id bigint      not null references challenge_completions (id),
    reviewer_id   bigint      not null references users (id),
    decision      text        not null check (decision in ('APPROVE', 'REJECT', 'REVERSE')),
    notes         text,
    created_at    timestamptz not null default now()
);

create table notifications (
    id         bigint generated always as identity primary key,
    user_id    bigint      not null references users (id),
    type       text        not null,
    payload    text        not null check (payload::jsonb is not null),
    read_at    timestamptz,
    created_at timestamptz not null default now()
);
create index notifications_user_idx on notifications (user_id, id desc);
