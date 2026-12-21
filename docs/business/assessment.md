# Repository assessment (phase 0)

Written on 2026-12-21, before the business work, from the code at commit `b287e67`.

## Stack

- `api/`: Symfony 8.2 on PHP 8.6 in Docker (FrankenPHP, host network, `127.0.0.1:8080`). Doctrine DBAL with raw SQL, PostgreSQL (`ecoquest`, and `ecoquest_test` for tests), Redis sessions, double-submit CSRF (`XSRF-TOKEN` cookie and `X-XSRF-TOKEN` header).
- `web/`: React 19, TypeScript, Vite 8, Tailwind 4, TanStack Query, React Router, PWA. nginx serves `web/dist`, so `npm run build` is a production deploy.
- Modules in `api/src`: Billing, Catalog, Character, Community, Demo, Discussions, Events, Grove, Guest, Identity, Media, Moderation, Notifications, Progression, Quests, Shared.
- Switches are plain environment variables read in services (`GUEST_ACCESS`, `GOOGLE_CLIENT_ID`, `PAYPAL_*`). There is no feature flag library. The business work follows the same pattern with `BUSINESS_PAGES`.

## 01. Current flows

| Flow | Where | Notes |
|---|---|---|
| Public homepage | `/welcome`, `web/src/pages/Landing.tsx` (`Welcome`) | Signed-in users are sent to `/` unless `?preview` is set. Primary action "Start free". |
| Player demo | `Demo` in `Landing.tsx` | Three sample quests, client only, nothing saved. |
| Guest preview | `/guest-welcome`, `web/src/pages/GuestWelcome.tsx`, `api/src/Guest` | `POST /api/v1/auth/guest` creates a throwaway `guest_<hex>` account. Switch `GUEST_ACCESS`, off in production. Guests are deleted after 14 days. |
| Registration | `/register`, `web/src/pages/Auth.tsx`, `api/src/Identity` | Email, username, password of 10 or more characters, required 18+ checkbox. Google sign-in when keys are set. Then `/onboarding`. |
| Dashboard | `/`, `web/src/pages/Home.tsx` inside `AppShell` (`web/src/components/Layout.tsx`) | Visitors are redirected to `/welcome`. Desktop sidebar, phone tab bar. |
| Quest completion | `POST` via `api/src/Quests/QuestController.php`, `QuestService::submit` | Writes a `challenge_completions` row. Idempotency key supported. |
| Progress calculation | `api/src/Progression/ProgressionService.php` | Reacts to `CompletionApproved`: append-only `xp_transactions`, levels, category progress, stats, achievements. |
| Hero unlocks | `api/src/Character`, table `user_unlocks` | Granted on level or achievement. Kept after a reversal. |
| Personal grove | `GET /api/v1/me/grove`, `api/src/Grove`, `web/src/components/Creekside.tsx` | Six habits, built on quest completions. |
| Premium | `/premium`, `web/src/pages/Premium.tsx`, `api/src/Billing` | PayPal subscriptions. Hidden without PayPal keys, which are not set. |
| Analytics | none | No analytics of any kind, no consent setting, no cookie banner. |
| Admin access | `/admin`, `web/src/pages/admin/Admin.tsx` | `/api/v1/admin/` needs `ROLE_ADMIN`, `/api/v1/moderation/` needs `ROLE_MODERATOR` (`api/config/packages/security.yaml`). Changing a user's role ends their sessions. |

### Canonical source of a valid quest completion

A row in `challenge_completions` with `status = 'APPROVED'`. Statuses are `PENDING_REVIEW`, `APPROVED`, `REJECTED` and `REVERSED`.
`QuestService::submit` creates the row. Quests with the SELF policy are approved at once, the others wait for a moderator (`QuestService::approve`).
Approval dispatches `CompletionApproved`, and everything else (XP, levels, achievements, unlocks) follows from that event.

For phase 2 this means: a campaign contribution should reference `challenge_completions.id` and count only while the status is `APPROVED`.

### Can completions be reversed

Yes, by a moderator only: `ModerationService::review(..., 'REVERSE', ...)` calls `QuestService::reverse`, which calls `ProgressionService::reverse`.
The reversal adds a negative `xp_transactions` row with `reason = 'REVERSAL'`, reduces category progress and stats, keeps achievements and unlocks, writes the audit entry `xp.reversal` and dispatches `CompletionReversed`.
Players cannot undo their own completions.

For phase 2 this means: campaign totals must listen to `CompletionReversed` (or be computed from the status) so a reversed completion leaves the forest.

## 02. Baseline

Checks run before any change:

| Check | Result |
|---|---|
| PHPUnit against `ecoquest_test` | OK, 83 tests, 713 assertions |
| Vitest | 41 passed |
| `tsc -b` | exit 0 |
| oxlint | 3 warnings: `src/components/ui.tsx:128` (only-export-components), `src/pages/ChallengeDetail.tsx:192` and `:197` (react purity, `Date`) |

No check failed before the work. The three lint warnings existed before and are unchanged.

### Organization or group models

None exist. There is no company, team, group or membership table, and no invitation flow. Phase 2 has to add them. Phase 1 does not need them, because the demo is a fixture in the browser.

### Contact workflow and mail

None exist. There is no contact form, no lead table and no mailer (the app sends no email at all). Phase 1 adds a minimal request table and an admin list. A notification email is left out.

### Forest artwork

Reusable, all in `web/public`:

- `landing/creek.webp` (1672 x 941) and `creek-960.webp`: the valley with the creek and the cottage. Used as the forest scene.
- `landing/`: sprites `seed`, `sapling`, `fruit`, `plant`, `map`, `scout`, `joy`, `bag`, `bike`, `food`, `light`, `water`, medals `bronze`, `silver`, `gold`.
- `landing/guest/`: fox poses `wave`, `map`, `hourglass`, `trophy`.
- `brand/companions/*.webp`: otter, hedgehog, rabbit, squirrel, owl and others.
- `brand/areas/*.webp`: twelve area scenes.
- `brand/icons/`: the six skill path icons.
- `grove/audio/*.wav`: sounds (not used by the demo).

Missing: art drawn for the six forest stages (clearing, saplings, creek, wildlife, cottage, thriving forest). The demo composes the stages in code from the pieces above: the scene gains color, mist lifts from the creek at 25% and from the cottage at 75%, saplings and animals appear, the saplings become fruit trees at 100%. A designer could replace this with six drawn scenes later without changing the logic (`web/src/components/TeamForest.tsx`).

### Files and tests expected to change, and what changed

Expected before the work, and what was touched in the end:

| Area | Files |
|---|---|
| New API module | `api/src/Business/` (controller, service, two inputs), `api/migrations/Version20261221150000.php`, `api/tests/Business/BusinessTest.php` |
| API wiring | `api/config/packages/security.yaml` (public rule for `/api/v1/business/`), `api/src/Shared/Http/RateLimitListener.php` (two limits), `api/.env` and `deploy/api.env.example` (two switches) |
| New web code | `web/src/pages/Business.tsx`, `web/src/pages/BusinessDemo.tsx`, `web/src/components/TeamForest.tsx`, `web/src/lib/teamDemo.ts`, `web/src/lib/business.ts`, tests `web/src/pages/Business.test.tsx` and `web/src/lib/teamDemo.test.ts` |
| Web wiring | `web/src/App.tsx` (three routes), `web/src/pages/Landing.tsx` (links, `Section` exported), `web/src/components/Layout.tsx` (sidebar link), `web/src/pages/Profile.tsx` (menu row), `web/src/pages/admin/Admin.tsx` (Business tab) |
| Preview | `deploy/preview-business.sh`, `web/vite.config.ts` (the dev proxy target can be set with `VITE_API_PROXY`) |

Player code paths (quests, XP, badges, grove, community, registration, the 18+ rule, privacy settings, the guest preview) were not changed.
