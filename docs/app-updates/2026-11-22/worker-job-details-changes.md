# Worker app: job details changed (bonus with the pay, no job type or education, English levels, "Karigars from")

The employer's job post was redone on 2026-11-22 (see
`2026-11-22/employer-job-post-redo.md`). What karigars see changes with it.
No new endpoint: the job card (`JobResource`) and the job page
(`GET /jobs/{job}` → `data`) carry the fields.

## Removed

| Key | Was | Now |
|---|---|---|
| `job_type`, `job_type_label` (card and job page) | "Part time" chip on the card and the job page, "Job type" row | **Gone.** Remove the chip and the row. |
| `education`, `education_label` (job page) | "Education" row in Requirements | **Gone.** Remove the row. |

## Changed

### English

`english` is `basic` / `good` / `fluent`; `english_label` is "Basic", "Good"
or "Fluent" (it was "Thoda English", "Good English", "Fluent English", and
"No English needed" for `none`). An old job saved with `none` comes back as
`basic`. Keep the row title "English" (हिंदी: अंग्रेज़ी): "English · Basic".

| Value | English | हिंदी | Hinglish |
|---|---|---|---|
| `basic` | Basic | बेसिक | Basic |
| `good` | Good | अच्छी | Achhi |
| `fluent` | Fluent | फ़्लुएंट | Fluent |

### Bonus goes with the pay

Show the bonus **under the pay**, not in the Requirements block:

- **Job card**: `JobResource` now has `incentive_label` too ("Up to ₹2,000 a
  month · Per-piece rate", `null` when there is no bonus). Show it as a small
  line under the wage: "+ Bonus up to ₹2,000 a month · Per-piece rate".
- **Job page**: under the wage box, the same line, from `incentive_label` (or
  `incentive_max` + `incentive_type`). Remove the "Bonus / incentive" row from
  Requirements.

| | English | हिंदी | Hinglish |
|---|---|---|---|
| Line under the pay | + Bonus up to {amount} a month · {type} | + महीने में {amount} तक बोनस · {type} | + Mahine mein {amount} tak bonus · {type} |

### "Karigars from" (reach)

The employer now sets how far (`reach_km`, 1–50 km) or which city
(`reach_city`, `reach_state`):

| `reach` | New keys | `reach_label` | The website's row (हिंदी: कारीगर कहाँ से) |
|---|---|---|---|
| `nearby` | `reach_km`: 15 | Karigars within 15 km | Within 15 km · 15 किमी के अंदर |
| `city` | `reach_city`: "Kanpur", `reach_state`: "Uttar Pradesh" | Karigars from anywhere in Kanpur | Anywhere in Kanpur · Kanpur में कहीं से भी |

`reach_km` is `null` for a city job, `reach_city` / `reach_state` are `null`
for a nearby job. Build the Hindi from the numbers and the city, or show
`reach_label` (English).

### Languages and "Must have" can be the employer's own

`languages` may hold a language that is not in `spoken_languages`
("Marwari"), and `assets` an item of the employer's own ("Sewing machine").
Show `asset_labels` (the name of a usual item, the employer's own item as
written) and `languages` as they come. In the Hindi app, translate the usual
asset keys as before and show any other value as it is.

## Unchanged

- The contact person and the number still show only on a job that takes
  calls.
- `interview_mode` (and its label) is still on the job; it now follows where
  the work is (at the workplace → in person, from home → phone / video, both
  → the karigar's choice).
- `work_mode`, working days, interview days / hours / address, age, the
  employer's note (`other_requirements`), fee and its purpose, urgency: as on
  2026-11-19.

## Which jobs a karigar's feed shows

| The job's "Get karigars from" | In the feed of |
|---|---|
| Nearby, 15 km | karigars within 15 km of the job (without a position: in the job's city); 10 km for an older nearby job |
| From a city (Kanpur) | karigars whose profile city is Kanpur; a job that names its own city also reaches karigars within 30 km of its pin |
| either, when karigars from other cities may move there (`relocation_allowed: true`) | everyone |

The new-job alert goes to the same karigars as the first two rows. Search
still finds every job. This needs nothing from the app; it explains why a
karigar may not see a job that a friend in another city sees.

## The Requirements block now

| Row | Use | Example |
|---|---|---|
| English | `english_label` | Basic |
| Age | `age_label` | 18–40 yrs |
| Languages | `languages` (join) | Hindi, Marwari |
| Must have | `asset_labels` (join) | Aadhaar card, Sewing machine |
| Karigars from | `reach_label` | Karigars within 15 km |
| Working days | `work_days_label` | Mon–Sat |
| Interview | `interview_days_label` · `interview_hours_label` · `interview_address` | Mon–Sat · 11:00 AM – 4:00 PM |
| Other requirements | `other_requirements` | Must know blouse and kurti cutting. |

(No Job type, no Education, no Bonus: the bonus moved under the pay.)

## Test it

Worker 9000000002 / OTP 1234. Open a job posted after this update with a
bonus, a 15 km range, Marwari and "Sewing machine": the card shows the bonus
line under the pay and no "Part time" chip; the job page shows "English ·
Basic", "Karigars from · Karigars within 15 km", the bonus under the pay, and
no Job type or Education rows.
