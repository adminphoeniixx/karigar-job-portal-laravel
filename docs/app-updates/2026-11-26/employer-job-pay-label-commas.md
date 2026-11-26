# Employer app: job pay label now has commas, same as the worker app

**Date:** 2026-11-26 · **App:** employer · **Server change:** `wage_label` on every employer job (`GET /employer/jobs`, `GET /employer/jobs/{id}`, dashboard `active_jobs`)

Before, the employer API built its own label without commas: `"₹23400–28600 / monthly"`.
The worker app and the website already showed `"₹23,400 – ₹28,600 / monthly"`.

Now the employer API sends the same label:

```json
"wage_label": "₹23,400 – ₹28,600 / monthly"
```

- One amount: `"₹15,000 / monthly"`.
- No pay set: `"Not disclosed"`.

Show `wage_label` as it is. Don't build the label in the app. `wage_min` / `wage_max` haven't changed (plain numbers, for the edit form).
