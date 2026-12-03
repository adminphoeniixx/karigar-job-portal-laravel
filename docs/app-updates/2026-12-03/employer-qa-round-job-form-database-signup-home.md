# Employer app: QA round of 3 Dec 2026 (server side)

From a phone QA pass of the employer app. The changes are additive: an older
build keeps working, it just doesn't use the new fields. The employer
Flutter app on branch `app-fixes-2026-11-28` already uses all of them
(uncommitted at the time of writing).

## Post Job

### `GET /api/v1/employer/jobs/form-options`: three new keys

```json
{
  "job_live_days": 30,
  "default_expires_at": "2027-01-02",
  "contact_defaults": {
    "name": "Suresh",
    "designation": "Manager",
    "company": "Sri Sai Textiles",
    "email": "hr@srisai.test",
    "email_verified": true,
    "address": "12 MI Road, Jaipur"
  }
}
```

- `job_live_days` / `default_expires_at`: how long the active job plan keeps a
  job live. Use it as the default "Job stays live till" date. The form used
  14 days while the Starter plan says 30. Both are `null` with no job plan.
- `contact_defaults`: the contact on the employer's newest job. With no job
  yet, it falls back to the account name, the company profile and the
  account email. `email_verified: true` means the email needs no code again:
  either it was verified for a job before, or it is the account's own email.
  Fill these on a **new** job only, never over an edited one.

### `GET /api/v1/employer/jobs/suggest-description`: new `details[]`

Send each filled field as one line (max 20 lines, 200 chars each), e.g.

```
details[]=Shift: Day shift, 9:00 AM – 6:00 PM, Mon–Sat
details[]=Monthly pay: ₹15,000 – ₹20,000
details[]=Experience: 2–5 years
details[]=Fee: ₹500 refundable deposit
```

The AI draft now uses every one. Before, it wrote "Timing can be discussed
after contact" although the timing was filled.

### Wage label

`wage_label` (and every server-formatted wage) reads `₹15,000 – ₹20,000 / month`.
It was `/ monthly`. The same goes for day, week and hour.

## Karigar Database

### `GET /api/v1/employer/workers`: distances from a job

- New optional `job_id`: distances are measured from that job's pin.
- Without `job_id` (and without `lat`/`lng`), distances are measured from the
  employer's **newest live job with a pin**, and only then from the profile
  city. A Jaipur karigar showed "~1,629 km" for a Jaipur job because the
  distance came from the Chennai office.
- New response key:

```json
"origin": { "job_id": 185, "label": "Tailor · Malviya Nagar, Jaipur" }
```

  `job_id` is `null` and `label` is the profile city when no job has a pin.
  Show it as "Distances from your job: …".
- `GET /api/v1/employer/workers/{id}` takes the same `job_id`.

## Sign-up

`GET /api/v1/reference`:

- `individual_work_types` are now groups of the platform's crafts:
  - Clothes & stitching
  - Home decor & handicrafts
  - Jewellery, bags & accessories
  - Electrical & appliance repair
  - Other

  Each group's `skills` lists its active crafts. The old types, such as Home
  Repair, offered Plumber, Driver and Cook, which are not crafts on the
  platform.
- `hiring_skills` (step 4): each business industry, "Other" and the four old
  types map to **all active crafts**. A group maps to its own crafts.
- Accounts that saved an old type still get the full craft list.

## Home

`GET /api/v1/employer/dashboard`, under `stats`:

| key | values | use |
|---|---|---|
| `kyc_status` | `not_started` / `pending` / `verified` / `rejected` | "KYC under review" instead of "Complete KYC" once the proofs are sent |
| `first_day` | bool, account younger than 24 h | "Welcome", not "Welcome back" |

## Done in the app only (no server change)

- **Post Job:**
  - the header shrinks while typing or scrolling;
  - ₹ prefix on amounts, plus the amount spelled out;
  - errors name their field and scroll to it;
  - one chip style everywhere;
  - certifications are filtered by craft;
  - the description moved to the preview;
  - a fee notice is shown before posting;
  - joining time is required;
  - a "Your job is live" dialog, then the Active tab opens.
- **My Jobs / Manage Job:**
  - the banner count matches the tab;
  - jobs under review come first and drafts show no stats;
  - a held job shows the reason with an Edit button;
  - AI shortlist, and the empty Performance tiles, are hidden until the job is live.
- **Karigars:**
  - unlock asks first and then shows how many unlocks are left;
  - reject has Undo, and rejected karigars show Restore;
  - the Rejected count refreshes;
  - the profile has Not interested and Invite to job;
  - "1 yr" and "N yrs".
- **KYC:**
  - an individual sees "Verify your identity";
  - name and address are prefilled from sign-up;
  - camera, gallery or file;
  - the picked file shows a thumbnail with Replace and Remove;
  - a draft is kept on the phone;
  - Aadhaar is grouped as 2341 2341 2346;
  - Aadhaar is not offered again as the residence proof.
- **Home:**
  - 0 credits says what AI calls do;
  - empty sections get a line of text.
