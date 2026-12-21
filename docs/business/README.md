# ecohax for business: checklist and hand-over

The work follows the brief "Ecohax | Coding agent brief and implementation checklist".
Goal of this run: give the founder something to sell, a 30-day team challenge for one employer at a founding pilot price of €490.

Status on 2026-12-21: phases 0 and 1 are done and checked on a local preview. The code was deployed to production the same day with `BUSINESS_PAGES=0`, so the pages, links and form are closed there.
The run stops at the sales checkpoint. Phases 2 to 4 start only when the founder asks for the pilot build.

## Checklist

An item is ticked only after it was checked. How each one was checked is in "Checks" below.

### Phase 0: inspect the existing product

- [x] **01. Map the current flows.** See [assessment.md](assessment.md).
- [x] **02. Establish a baseline.** See [assessment.md](assessment.md). No check failed before the work started.

### Phase 1: give the founder something to sell

- [x] **03. Business entry point.** "For business" link on the landing page (top bar from 640 px, a strip under the top bar on phones, footer), in the desktop sidebar of signed-in players and on the Profile screen of signed-in phone users. The player headline and "Start free" are unchanged.
- [x] **04. `/business`.** One page: headline "Grow a forest together in 30 days.", the challenge, what the organizer receives, pricing, privacy, questions, request form. "Try the team demo" and "Request a pilot" are in the hero.
- [x] **05. One founding pilot offer.** €490, 30 days, up to 50 employees, labeled "Pilot offer". Price from `BUSINESS_PILOT_PRICE_EUR`. Request form and manual follow-up. No payment, no testimonials, no customer names, no savings claims.
- [x] **06. `/business/demo`.** Fictional company "Mossgate Works": 40 invited, four departments, 30 days, labeled as sample data. Employee, organizer and report views, a demo quest, a forest milestone, a jump to the final day, a reset. Runs in the browser only.
- [x] **07. Pilot requests.** Server-side form: name, work email, company, team size, optional preferred start. Validated, rate-limited, safe against double clicks, listed for admins under Admin > Business.
- [x] **08. Funnel.** Six steps counted without cookies and without contact details. See [funnel.md](funnel.md).
- [x] **09. Sales materials.** Drafts in [sales/](sales/). Nothing was sent to anyone.
- [x] **10. Verification.** See "Checks" below.

### Sales checkpoint (now)

- [ ] The founder reviews the page, the demo and the drafts.
- [ ] The founder decides whether to switch the pages on in production (steps below).
- [ ] Prospect interviews. None has taken place.
- [ ] First paid pilot. None has been sold.

### Phase 2 to 4 and the later backlog: not started

Items 11 to 21 (organizations and roles, campaign setup, invitations, counting real completions, the real shared forest, organizer dashboard, report and CSV, end-to-end tests, runbook) and backlog items 22 to 25 are untouched.
Nothing of them exists in the code.

## How to preview

One command on the server. It starts a second API container on `127.0.0.1:8081` against the test database (`ecoquest_test`) with `BUSINESS_PAGES=1`, and the Vite dev server on `127.0.0.1:5199`. The live site, its container and its database are not touched. Ctrl+C stops both.

```
cd /var/www/html/ecodiscipline
deploy/preview-business.sh
```

From your own computer, open a tunnel first, then use the addresses below:

```
ssh -L 5199:127.0.0.1:5199 <user>@<server>
```

| What | Address |
|---|---|
| Landing page with the "For business" link | http://127.0.0.1:5199/welcome |
| Business page | http://127.0.0.1:5199/business |
| Team demo | http://127.0.0.1:5199/business/demo |
| Request form | http://127.0.0.1:5199/business#pilot |
| Staff list of requests and the funnel | http://127.0.0.1:5199/admin/business (needs an admin account of the test database) |

Requests sent in the preview are saved in `ecoquest_test`. Remove them afterwards:

```
sudo -u postgres psql -d ecoquest_test -c "delete from business_pilot_requests; delete from business_funnel_events"
```

Leave those two tables empty before running PHPUnit: the business tests count rows.

## Switching it on in production (not done)

1. Done on 2026-12-21: deployed with `deploy/deploy.sh`. Migration `Version20261221150000` ran and added two empty tables. `BUSINESS_PAGES` is not set in `/etc/ecoquest/api.env`, so the default 0 applies and the pages, the links and the form are closed.
2. Add `BUSINESS_PAGES=1` (and `BUSINESS_PILOT_PRICE_EUR=490`) to `/etc/ecoquest/api.env`, then `cd api && docker compose up -d`.
3. New requests appear under Admin > Business. Nothing sends an email, so look there.
4. To close it again: `BUSINESS_PAGES=0`, `docker compose up -d`. Saved requests stay in the table.

## What is real and what is simulated

| Part | State |
|---|---|
| "For business" links, `/business`, pricing from configuration | Functional |
| Pilot request form: validation, rate limit, duplicate protection, storage, admin list | Functional (checked against the test database only) |
| Funnel counting and the admin funnel tiles | Functional (checked against the test database only) |
| Team demo: company, people, actions, forest, organizer view, report | Simulated. A fixed list of events in `web/src/lib/teamDemo.ts`, computed in the browser. Nothing is sent to the server except the three funnel steps. |
| Forest picture in six stages | Composed in code from existing art (the creek scene, plant and animal sprites, the fox). No new art was drawn. |
| Private company challenge, invitations, real shared forest, organizer dashboard, real report | Not built (phases 2 to 4) |
| Payment | Not built on purpose. Invoicing is manual. |
| Email notification about a new request | Not built. The app has no mailer. |

Untested assumptions:

- That an employer will pay €490 for this. No prospect has seen it.
- That two minutes of demo are enough to explain it. Timed only by me.
- The target of 240 actions for 40 people in 30 days is a demo number, not a tested default.
- VAT, invoice wording and terms for a paid pilot are not decided.
- Production behavior behind nginx with the switch on (the visitor hash uses the client address the API sees) was not checked, because the switch is off in production.

## Checks (2026-12-21)

Automated:

| Check | Before the work | After |
|---|---|---|
| PHPUnit (`ecoquest_test`) | OK, 83 tests, 713 assertions | OK, 91 tests, 804 assertions |
| Vitest | 41 passed | 56 passed |
| `tsc -b` | clean | clean |
| oxlint | 3 warnings (`ui.tsx:128`, `ChallengeDetail.tsx:192` and `:197`) | the same 3 warnings, none new |

In headless Chromium on the local preview, at 1440, 768 and 390 px:

- Navigation: landing link to `/business`, "Try the team demo" to the demo, both logos back, "Request a pilot" from the demo lands on the form, browser back works. No horizontal scroll on any page at the three widths. No console errors.
- Demo: starts at day 12 with 119 of 240 actions (49.6%, one action from the milestone). One quest gives 120, 50% and the "Wildlife returns" milestone. Organizer view shows 40 invited, 32 joined (80%), 24 active (60%), 18 repeat (75%). The final day shows 261 of 240 actions (108.8%) with the bar capped at 100%. Finance (4 people) is never shown alone. Reset returns to day 12, and a reload does the same. Nothing is kept in browser storage.
- Keyboard: every control is reachable with Tab and shows the focus ring. Space and Enter work on quests, view buttons, the final-day button, reset and the questions list.
- Reduced motion: no animation or transition runs in the forest or on the business page.
- Form: empty and invalid input is refused in the browser with the focus on the first wrong field and nothing saved. A double click on Send saved exactly one row. With the connection cut, the page showed an error and "Try again", saved nothing, and the retry saved one row. "Request saved." appears only after the server answered.
- Rate limit: 8 requests an hour per address, the ninth got 429. A post without the CSRF header got 403.
- Staff only: the two admin endpoints answer 401 to a visitor, 403 to a player and 200 to an admin. The admin page lists the requests with mail links and the six funnel counts.
- Funnel: each step was stored once per visitor per day, as a 32-character hash and nothing else. A browser sending Do Not Track was not counted. The API container log and the web server log held no name, email or company.
- A signed-in player's game: a guest player (played-in account) ran the whole demo while signed in. Their rows in the 12 player tables and their posts were identical before and after, and the totals of completions, XP rows, posts, notifications and accounts did not change.
- Switch off: with `BUSINESS_PAGES=0` both pages redirect to the player front page, no "For business" link is shown anywhere, and the form and event endpoints answer 404 and save nothing.
- `/guest-welcome` still opens and still creates a guest when its own switch is on.

Screenshots from the run were sent to the founder. They are not stored in the repository.

After the run the preview container was stopped and the test rows, the throwaway accounts and their sessions were removed from `ecoquest_test` and Redis db 14.

## Deploy with the switch off (2026-12-21)

Checked on https://ecohax.com after `deploy/deploy.sh`:

- `GET /api/v1/business/config` answers `{"enabled":false}`. Posting a pilot request or a funnel event answers 404. Both business tables exist and are empty.
- `/business` and `/business/demo` redirect to `/welcome` at 1440 and 390 px. The landing page shows no "For business" link, keeps "Hack your habits" and "Start free", has no horizontal scroll and no console errors.
- The admin list answers 401 to a visitor. `/guest-welcome` shows "The guest preview is closed." as before.
- Accounts (3,013) and quest completions (130,390) are the same as before the deploy.
- Not checked on production: the pages with the switch on, and the signed-in screens (no live account was created for this run).

Database dump from just before: `/var/backups/ecoquest/ecoquest-pre-business-20261221.dump`.
