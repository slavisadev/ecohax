# Business funnel

The app had no analytics and no consent setting before this work, so there was no existing approach to reuse.
The funnel is a small first-party counter that needs no cookie and stores nothing about a person.

## What is counted

| Step | Event | When |
|---|---|---|
| Saw the business page | `business_view` | `/business` opens |
| Opened the team demo | `demo_start` | `/business/demo` opens |
| Grew the demo forest | `demo_forest_change` | the first demo quest that moves the forest to a new stage |
| Opened the demo report | `demo_report_preview` | the Report view opens for the first time |
| Clicked "Request a pilot" | `pilot_cta` | any "Request a pilot" button |
| Sent a request | `pilot_request` | the server saved a pilot request |

A "demo completion" is `demo_report_preview`: the visitor went through the demo far enough to open the report.

These events live in their own table, `business_funnel_events`. Player activity is in other tables (`challenge_completions`, `xp_transactions` and so on) and the two never mix. A simulated demo quest is not sent to the server at all.

## Privacy

- No cookie, no local storage, no user id, no IP address, no user agent is stored.
- A visitor is a hash of the date, the address, the browser name and the app secret, cut to 32 characters. It changes every day, so a visitor can be followed through the steps of one day and not across days.
- One row per visitor, step and day. Repeating a step adds nothing.
- Browsers that send Do Not Track or Global Privacy Control are not counted. Known crawlers are not counted.
- Name, email, company and team size exist only in `business_pilot_requests`. They are not copied into the funnel table and not written to logs.

## Reading it

In the app: Admin > Business shows the six steps and the requests of the last 30 days.

With SQL (read only; use `ecoquest_test` on a preview, `ecoquest` in production):

```sql
-- Visitors, demo completions and pilot requests, last 30 days
select
  count(*) filter (where event = 'business_view')        as visitors,
  count(*) filter (where event = 'demo_start')           as demo_starts,
  count(*) filter (where event = 'demo_forest_change')   as grew_the_forest,
  count(*) filter (where event = 'demo_report_preview')  as demo_completions,
  count(*) filter (where event = 'pilot_cta')            as pilot_clicks,
  (select count(*) from business_pilot_requests
    where created_at > now() - interval '30 days')       as pilot_requests
from business_funnel_events
where day > current_date - 30;
```

```sql
-- The same per day
select day,
  count(*) filter (where event = 'business_view')       as visitors,
  count(*) filter (where event = 'demo_report_preview') as demo_completions,
  count(*) filter (where event = 'pilot_request')       as request_visitors
from business_funnel_events
where day > current_date - 30
group by day order by day;
```

```
sudo -u postgres psql -d ecoquest -c "<query>"
```

## Limits

- "Visitors" means visitors per day. Someone who returns on another day counts again.
- Two people behind one office address with the same browser version count as one.
- People who block tracking are missing from every step except the saved requests, so `pilot_requests` (real rows) can be higher than the `pilot_request` step.
- Internal visits count too. Do not open the live page from your own browser more than needed, or turn on Do Not Track.
- With these volumes the numbers show direction only. Ten visitors and one request is not a conversion rate.
