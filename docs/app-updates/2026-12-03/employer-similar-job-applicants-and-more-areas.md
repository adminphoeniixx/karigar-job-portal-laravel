# Employer app: "Applied to N similar jobs" and more areas (2026-12-03)

## Karigar Database: karigars who applied to similar jobs

`GET /api/v1/employer/workers` now:

- With `skill=<craft>`: also returns karigars who applied to **another
  employer's** job of that craft, even when their own profile lists other
  skills. They are interested in that work.
- On every row: `applied_similar_count` (int). It counts the other employers'
  jobs of the craft that the karigar applied to: the `skill` filter, or else
  the crafts this employer hires for (their jobs + profile
  `hiring_categories`). The employer's own jobs don't count.

```json
{ "id": 812, "name": "Ramesh", "skills": ["Weaving"], "applied_similar_count": 2, ... }
```

Show it on the card when it's above 0: "Applied to 2 similar jobs" (singular
"1 similar job"). The employer app on branch `app-fixes-2026-11-28` does this
in `workers_screen.dart`, with Hindi and Hinglish text.

## Areas: mohallas and villages

`GET /api/v1/reference/areas` now also lists OpenStreetMap localities
(suburb, neighbourhood, quarter) and villages that have no post office of
their own. Same shape (`name`, `pincode`, `latitude`, `longitude`). The PIN
code comes from the nearest post office. The app needs no change. Lists are
longer, so keep the search box.
