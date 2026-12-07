# Worker app — pay mode + "More about you" (7 Dec 2026)

Done in the worker Flutter app (uncommitted) and on the web profile.

## Expected pay keeps its mode

`PUT /api/v1/worker/profile` with `wage_type`:
- `monthly`, `daily` (dihadi) and `piece` are saved as they are.
- Anything else (e.g. `hourly`) is converted to a month's amount, as before.
- No `wage_type` sent = the saved mode is kept.

Show the amount with its unit: `/month`, `/day`, `/piece`. Don't convert a daily
wage to a month in the edit form any more.

## New optional profile fields

| Field | Value |
|---|---|
| `birth_date` | `YYYY-MM-DD`, age 14–80 (`null` clears) |
| `english_level` | `none`, `basic`, `conversational`, `fluent` |
| `skill_certificate` | text, max 150 (e.g. "ITI Electrician") |
| `resources` | array from `aadhaar`, `pan`, `bank_account`, `driving_licence`, `smartphone`, `bike`, `bicycle`, `laptop`, `own_tools` |
| `shift_preferences` | array from `day`, `night`, `part_time`, `overtime`, `rotational`, `flexible` |

The profile response returns them, plus `age`. Labels: `GET /api/v1/reference`
(`worker_wage_types`, `worker_english_levels`, `worker_resources`, `shift_options`).
Employers filter the Karigar Database by these, so the app asks for them on
Edit Profile under "More about you" (all optional, translated in every language).

## Job pages

Jobs can now offer several shifts: the job detail has `shifts` and
`shift_labels`; show them all (e.g. "Day shift · Overtime ready").
