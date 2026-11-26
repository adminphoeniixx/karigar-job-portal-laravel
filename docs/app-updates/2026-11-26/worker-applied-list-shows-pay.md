# Worker app: the Applied list carries the job's pay

**Date:** 2026-11-26 · **App:** worker · **Server change:** `GET /worker/applications`

Each application's `job` block had no pay, so the app showed "Not disclosed"
on every card. It now has the same pay fields as the job page:

```json
"job": {
  "id": 173, "title": "Electrician QA Test Chennai",
  "city": "Chennai", "state": "Tamil Nadu", "location_label": "Chennai, Tamil Nadu",
  "wage_min": "15000.00", "wage_max": "18000.00", "wage_type": "monthly",
  "wage_label": "₹15,000 – ₹18,000 / monthly",
  "employer": { "id": 1321, "name": "Test Employer" }
}
```

Show `wage_label` as it is. "Not disclosed" now means the job really has no pay set.

The `offer` block on a hired application has had these fields since 9 Oct: `wage_label`,
`start_date_label` ("27 Nov 2026"), `address`, `contact_name`, `contact_phone`.
Older hires have them `null`, so show only the parts that are set (never "₹0 /month").
