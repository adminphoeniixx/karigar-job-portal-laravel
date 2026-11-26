# Employer app: Home applicant count matches the Applicants list; "plan ended" flag on the dashboard

**Date:** 2026-11-26 · **App:** employer · **Server change:** `GET /employer/dashboard`

## 1. `stats.total_applicants` is now the count the employer can open

Before, Home said "27 applicants" while the Applicants list showed 15, because
the dashboard counted every application, including the ones waiting for a job
plan (applicants come in batches, see the plan rules).

Now:

```json
"stats": {
  "total_applicants": 15,   // what the Applicants list shows (visible ones)
  "all_applicants": 27,     // every application, visible or not
  ...
}
```

Show `total_applicants` on the Home tile. `all_applicants` is there if you want
a line like "12 more after you renew".

## 2. `hiring_paused` on the dashboard

```json
{ "hiring_paused": true, "stats": { ... }, ... }
```

`true` when the job plan ran out. The employer's live jobs are hidden from
karigars and closed to applications until the plan is renewed. They still come
back with `status: "active"`, so without this flag the app shows them as
Active.

When `true`:
- Home: a "Your plan has ended, your jobs are paused" card with a Renew
  button (Plans screen).
- My Jobs: show live jobs as **Paused** with a short note. `GET /employer/jobs`
  already carries the same `hiring_paused` flag.
