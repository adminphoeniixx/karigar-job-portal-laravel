# Employer app — Karigar Database filters + sort, multi-shift jobs (7 Dec 2026)

Done in the employer Flutter app (uncommitted) and on the web panel.

## Karigar Database: `GET /api/v1/employer/workers`

New query parameters (all optional; send arrays as `skills[]=…`):

| Param | Meaning |
|---|---|
| `skills[]` | any of these crafts (old single `skill` still works) |
| `state`, `city` | as before |
| `radius_km` | within this distance of the origin (job pin / business) |
| `experience_min`, `experience_max` | years |
| `wage_type` + `wage_min` / `wage_max` | pay in that mode (`monthly`, `daily`, `piece`). Range with no mode = a month's pay (daily × 26) |
| `languages[]` | speaks any of these |
| `english_level` | at least: `none` < `basic` < `conversational` < `fluent` |
| `gender` | `male` / `female` / `other` |
| `age_min`, `age_max` | 14–80, from the karigar's birth date |
| `education` | at least this level (`reference.education_levels`) |
| `certificate=1` | has a skill certificate |
| `resources[]` | has **every** one picked (`aadhaar`, `pan`, `bank_account`, `driving_licence`, `smartphone`, `bike`, `bicycle`, `laptop`, `own_tools`) |
| `shifts[]` | can do **any** of these shifts |
| `sort` | `best_match` (Most relevant), `recent` (Recently active), `experience` (high → low), `wage_low` (salary low → high), `nearest` |

Bad values → 422. Choices come from `GET /api/v1/reference`: `worker_wage_types`,
`worker_english_levels`, `worker_resources`, `shift_options`, `worker_sort_options`,
`worker_age` (`{min, max}`). Each list is `[{key, label}]`.

`GET /employer/workers/{id}` now also returns `gender`, `age`, `english_level`,
`skill_certificate`, `resources`, `shift_preferences`. Show pay with its mode
(`₹650 / day`, `₹12 / piece`).

## Job shifts: several per job

`POST/PUT /employer/jobs` takes `shifts[]` from `day`, `night`, `part_time`,
`overtime`, `rotational`, `flexible`. The server sorts them and sets `shift` (the
one the hours follow: rotational > day > night > flexible > part-time > overtime).
Hours: `shift_start`/`shift_end` for day/night, `shift_timings` for rotational,
work hours for flexible. An old build that sends only `shift` still works.

Job responses add `shifts` and `shift_labels` (e.g. `["Day shift", "Overtime ready"]`).

## In the app

- Karigars → Database: separate sort icon next to the filter icon; filter sheet
  with every filter above; the filter icon is highlighted while any filter is on.
- Post Job → shifts are multi-select chips; timings only for Day/Night/Rotational.
