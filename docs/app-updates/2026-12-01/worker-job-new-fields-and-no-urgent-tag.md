# Job page: new fields, no "Urgent" tag

Needs this day's server deploy. All fields are optional; older builds keep working.

- Job cards: `urgent` is now always `false` (the tag will come only with plans that include it).
- `hiring_urgency`: `asap`, `soon`, `can_wait` (`immediate` on older jobs); show
  `hiring_urgency_label` ("As soon as possible", "Within 1–2 weeks", "No hurry, can wait").
- `GET /jobs/{job}` adds: `area`, `incentive_min` (`incentive_label` now reads
  "₹1,000 – ₹2,500 a month · Overtime"), `qualifications[]`, `certifications[]`,
  `worker_fee_receiver`, `worker_fee_receiver_label`, `worker_fee_note` (reason for an
  "other" fee), and on `call` / `both` jobs only `contact_company`, `contact_email`,
  `contact_address`.
- `location_label` now includes the area.

Show the fee reason and who receives it next to the fee amount.
