# Super Karigar — Employer App API (v1)

Token-based JSON API for the **employer** mobile app. Same stack as the worker
API — **Laravel Sanctum** personal access tokens issued after mobile-OTP
verification. Additive and independent of the web (Inertia/Fortify) app.

- **Base URL:** `https://<host>/api/v1`
- **Auth header:** `Authorization: Bearer <token>`
- **Content type:** `application/json` (file uploads use `multipart/form-data`)
- **Always send:** `Accept: application/json`

🔒 = requires a token. All `employer/*` routes additionally require the token's
user to have the **employer** role (`403` otherwise).

| Code | When |
| --- | --- |
| `401` | missing / revoked token |
| `403` | wrong role, not your job/applicant, not the account owner, suspended account |
| `404` | not found — **also** what the KYC routes return while admin has verification switched off |
| `413` | the whole request is 70 MB or more (`message`); a file over its own limit is a `422` |
| `422` | validation (`{ "message", "errors": { field: [msg] } }`) or a business rule (`unlock_limit_reached`, `no_plan`, `verification_required`, `chat_not_allowed`, plan limits) |
| `429` | OTP throttles |

Jobs, applicants, contact-unlock quota, chat and reviews are scoped to the
**employer account** (owner + team members see the same data), exactly like the web.

**Response envelope.** Endpoints that return a single resource on their own wrap
it in `data` — `GET /employer/profile`, `PUT|PATCH /employer/profile`,
`GET /employer/jobs/{job}` and `GET /employer/applicants/{application}` all come
back as `{ "data": { …resource } }`. Paginated lists use the usual
`{ "data": [...], "links": {...}, "meta": {...} }`. Everywhere else the resource
is a named key inside a plain object (`{ "message": ..., "job": {...} }`,
`dashboard.profile`, …) with **no** `data` wrapper.

---

## 1. Auth (public / shared with the worker app)

### `POST /auth/otp/send`
Route throttle `6/min`; on top of that 3 OTPs per minute per phone+IP.
```json
// body → 200
{ "phone": "9876543210" }
{ "message": "OTP sent successfully", "cooldown": 30 }
```

### `POST /auth/otp/verify`
Verify the OTP → issue a token. Registers the account (and an empty employer
profile) on first login. Route throttle `10/min`; 5 verify attempts per minute
per phone+IP.

**OTP is 4 digits** (`digits:4`), not 6.
```json
// body
{ "phone": "9876543210", "otp": "4821", "role": "employer", "device_name": "iPhone 15" }
// 200
{
  "token": "12|xxxxxxxx...",
  "is_new": true,
  "needs_registration": true,   // route new employers into the "Set up your business" wizard
  "user": { "id": 8, "name": "Employer 3210", "phone": "9876543210", "role": "employer",
            "locale": "en", "avatar_url": null, "company_name": null,
            "rating": { "average": 0, "count": 0 } }
}
```
`422` on `otp`, ready to show as it is. It comes in the language of the
`X-Locale` header (without it: English):
- wrong code, or a code older than 15 minutes (Resend sends the **same** code
  again until then, so a late first SMS still works);
- too many tries: 8 different wrong codes lock the number for a while. The same
  wrong code sent again counts once. Empty the boxes after a wrong code;
- the number has a karigar account: it is sent to its own app.

A suspended account gets `403`.

### `POST /auth/logout` 🔒 → `{ "message": "Logged out." }` (revokes only this device's token)
### `GET /auth/me` 🔒 → `{ "user": { ...UserResource }, "unread_notifications": 3 }`
`user.hiring_as` is `null` until sign-up step 5 is finished or skipped; then `business` / `contractor` / `individual`. Use it, not `company_name`, to decide whether to show the sign-up wizard.
`user.legal_name` comes for the owner only. When it (or `company_name`) is missing on a business or contractor, ask for both once before the dashboard; an individual is never asked. A team member gets the owner's `company_name` and `hiring_as`, and no `legal_name`.
### `GET /account/deletion` 🔒
What deleting the account would take with it, for the confirm sheet. Full
example and fields: `docs/app-updates/2026-11-19/employer-delete-account.md`.
```json
{ "role": "employer", "can_delete": true, "blocked_reason": null, "blocked_message": null,
  "team_member": false,
  "plans": [ { "name": "Standard", "type": "job", "ends_at": "2026-12-12T06:30:00+00:00", "auto_renew": true } ],
  "ai_credits": 196, "jobs": { "total": 9, "live": 3 }, "team_members": 2,
  "applications": null, "invoices_kept": 4,
  "warnings": [ "Your Standard plan stops now and its AutoPay is cancelled. The days left are not refunded.", "…" ] }
```
`can_delete: false` → show `blocked_message` (`blocked_reason`: `test_account`
for the shared test numbers). `team_member: true` → only this login is
deleted; the company's plan and jobs stay with the owner.

### `DELETE /account` 🔒 — body `{ "confirm": true }` (or `?confirm=1`)
Stops the account's plans at Razorpay first, then deletes the account and
revokes every token. Invoices are kept (tax law).
```json
// 200
{ "message": "Your account has been deleted." }
// 403: one of the shared test numbers
{ "code": "test_account", "message": "This is a shared test account, so it cannot be deleted. …" }
// 409: Razorpay did not stop the AutoPay, nothing was deleted; try again
{ "code": "plan_cancel_failed", "message": "The plan's AutoPay could not be stopped at Razorpay, so nothing was deleted. …" }
```
### `POST /locale` 🔒 — body `{ "locale": "hi" }` → `{ "locale", "supported": [...] }`

---

## 2. Reference data (public)

### `GET /reference`
One call the app can cache on first launch:
```json
{
  "states": [...], "skills": [...], "spoken_languages": [...],
  "education_levels": [...], "job_categories": [...],
  "wage_types": ["monthly"],                 // wages are monthly only
  "shifts": ["day", "night", "rotational", "flexible"],
  "shift_defaults": { "day": { "start": "09:00", "end": "18:00" }, "night": { "start": "21:00", "end": "06:00" } },
  "max_shift_timings": 6, "work_hours_periods": ["day", "week"],
  "genders": ["male", "female", "both"],
  "job_profiles": [ { "title": "Tailor", "category": "Tailoring" }, ... ],
  "perks": ["Food", "Accommodation", "Travel allowance", "Bonus", "Overtime pay", "Weekly off"],
  "contact_modes": ["apply", "call", "both"],
  "industries": ["Construction & Real Estate", "Interiors & Furnishing", ...],
  "company_sizes": ["1–10", "11–50", "51–200", "200+"],
  "hiring_as": ["business", "contractor", "individual"],
  // Sign-up step 2 when hiring_as is individual (in place of industry + size):
  "individual_work_types": [
    { "name": "Home Repair & Maintenance", "skills": ["Plumber", "Electrician", "Carpenter", "Painter"] },
    ..., { "name": "Other", "skills": [] }
  ],
  "hiring_frequencies": [ { "key": "one_time", "label": "One-time work" }, { "key": "occasional", "label": "Occasional" }, { "key": "regular", "label": "Regular / Monthly" } ],
  // Sign-up step 4: skills for the industry / type of work picked ("Other" = all), then "+ Other"
  "hiring_skills": { "Construction & Real Estate": ["Mason", "Tile setter", ...], "Home Repair & Maintenance": [...], ..., "Other": [...] },
  "interview_modes": ["site", "phone", "video"],
  "worker_sorts": ["best_match", "nearest", "rating", "experience", "wage_low"],
  "app_languages": [{ "code": "en", "native": "English", "english": "English" }, ...]
}
```

### `GET /reference/cities?state=Tamil%20Nadu` → `{ "cities": [...] }`
### `GET /reference/cities/search?q=kanpur` → `{ "cities": [ { "city": "Kanpur", "state": "Uttar Pradesh" }, ... ] }`
Cities of every state matching `q` (required, ≤50), up to 8, best match
first and bigger places first among equals. For the job post's "Get karigars
from → From a city" box (2026-11-22).
### `GET /reference/areas?state=Rajasthan&city=Jaipur` → `{ "areas": [ { "name", "pincode", "latitude", "longitude" } ] }`
The localities of a city (India Post). Send the pick (or a typed one) as `area` on the profile and on a job. See `app-updates/2026-12-01/`.

### `GET /reference/job-categories` → `{ "job_categories": [...] }`

---

## 3. Dashboard (home screen) 🔒

### `GET /employer/dashboard`
Everything the home screen needs in one call.
```json
{
  "greeting": "Sri Sai Constructions",
  "profile": { ...EmployerProfileResource },
  "unlocks": { ...UnlockSummary },          // unlock allowances (§13)
  "database": { ...DatabaseCard },          // home "Worker Database" card (§13)
  "stats": {
    "active_jobs": 4, "total_applicants": 15, "all_applicants": 27, "shortlisted": 9,
    "hired": 5, "interview": 2,
    "unread_notifications": 3, "unread_messages": 1,
    "verified": true, "profile_completion": 88
  },
  "features": { "verification_enabled": true },
  "hiring_paused": false,
  "active_jobs": [ { ...EmployerJobResource } ],       // up to 5 active jobs
  "recent_applicants": [ { ...ApplicantResource } ]    // up to 5 newest the employer may see (§6)
}
```
`stats.total_applicants` is the number the employer can open, the same count
the Applicants list shows; `all_applicants` also counts the ones waiting for a
job plan. `hiring_paused` is `true` when the job plan ran out: live jobs still
come back as `active` but are hidden from karigars and closed to applications,
so show them as Paused with a Renew button.

`features.verification_enabled` is the admin verification switch — when it is
`false` the app must hide every KYC screen, badge and prompt (the `kyc`
endpoints `404` in that state).

---

## 4. Business profile 🔒

### `GET /employer/profile` → `{ "data": EmployerProfileResource }`
```json
{
  "id": 3, "name": "Anil Sharma", "email": "anil@sri-sai.in", "company_name": "Sri Sai Constructions",
  "hiring_as": "business", "industry": "Construction & Real Estate",
  "industry_other": null, "hiring_frequency": null, "hiring_frequency_label": null,
  "company_size": "11–50", "hiring_categories": ["Mason", "Plumber"],
  "gstin": "22ABCDE1234F1ZA", "pan_number": "ABCDE1234F",
  "phone": "9876543210", "about": "...",
  "address": "...", "city": "Chennai", "state": "Tamil Nadu",
  "location_label": "Chennai, Tamil Nadu", "latitude": 13.08, "longitude": 80.27,
  "logo_url": "https://cdn.../logos/x.jpg", "verified": true,
  "rating": { "average": 4.6, "count": 18 }, "completion": 88
}
```
`email` is `null` for a phone-OTP account that has not added one yet.
`pan_number` is the business PAN from sign-up step 5 (stored encrypted, only in
this answer). `completion` is a 0–100 score over company_name, phone, about,
address, city, state, latitude, gstin (or pan_number), industry and
hiring_categories — the dashboard nudge.
For `hiring_as: individual` company_name and gstin don't count.
`industry` is a business's industry, or an individual's type of work;
`industry_other` is what they typed after picking "Other".

### `PUT|PATCH /employer/profile`
Create/update the business profile — also how the registration wizard finishes.
`name` and `email` are saved on the **user**; everything else on the profile.
```json
// body (all optional)
{ "name": "Anil Sharma", "email": "anil@sri-sai.in",
  "company_name": "Sri Sai Constructions",    // a name: an email, phone number or link gets a 422
  "legal_name": "Sri Sai Constructions Pvt Ltd", // 2–150, as on the GST certificate or PAN; fixed once verified
  "hiring_as": "business",                    // business | contractor | individual
  "industry": "Construction & Real Estate",   // industries, or individual_work_types[].name
  "industry_other": "Pest control",           // ≤100, kept only when industry is "Other"
  "hiring_frequency": "occasional",           // one_time | occasional | regular (individuals)
  "company_size": "11–50",                    // from reference company_sizes
  "hiring_categories": ["Mason", "Plumber"],  // skills from hiring_skills + the employer's own
  "phone": "9876543210", "about": "...", "address": "...",
  "city": "Chennai", "state": "Tamil Nadu", "latitude": 13.08, "longitude": 80.27,
  "gstin": "22ABCDE1234F1ZA",                 // optional; a given one must be a real GSTIN
  "pan_number": "ABCDE1234F",                 // business PAN; needed on finish without a GSTIN
  "finish": true }                            // only from "Finish setup" (see below)
// 200 → { "data": EmployerProfileResource }
```
**`finish: true`** (from the last sign-up step's "Finish setup" only, never
"Skip for now" or Edit profile): the profile must then have `name`,
`hiring_as`, `company_name` (not for `individual`), `industry`, at least one
`hiring_categories`, `city` and `state`, sent now or saved by an earlier step.
Otherwise you get a 422 with one error per missing field. See
[`app-updates/2026-11-18/employer-finish-setup-needs-whole-profile.md`](app-updates/2026-11-18/employer-finish-setup-needs-whole-profile.md).
For `hiring_as` business or contractor, while verification is on, it also
needs `gstin` or `pan_number` (sent now or saved), else `422` on `pan_number`:
"Enter your business PAN, or a GST number." See
[`app-updates/2026-11-20/employer-gst-number-check.md`](app-updates/2026-11-20/employer-gst-number-check.md).

`hiring_categories` loses blank and repeated entries (any case). Sign-up for
individuals:
[`app-updates/2026-11-20/employer-signup-individual-skills-residence-proof.md`](app-updates/2026-11-20/employer-signup-individual-skills-residence-proof.md).

Limits: `about` ≤2000, `address` ≤500, `hiring_categories` ≤20 items (each ≤100),
`gstin` optional, but a given one must be a real GSTIN like `22ABCDE1234F1ZA`:
15 characters, a state code and the right check character (spaces and dashes
are dropped, letters upper-cased; rule and messages in
[`app-updates/2026-11-20/employer-gst-number-check.md`](app-updates/2026-11-20/employer-gst-number-check.md)),
`pan_number` shaped `ABCDE1234F` and, with a GSTIN, equal to its characters
3–12 ("This GST number does not match the business PAN."), `email` unique
across users.
Setting a real `email` here is what makes transactional email actually reach the
employer — OTP-created accounts start with a placeholder `<phone>@phone.karigar`
address, which the mailer skips.

### `POST /employer/profile/logo`
`multipart/form-data`, field `logo` (image ≤2 MB) → `{ "logo_url": "https://cdn.../logos/x.jpg" }`
Use this rather than sending the logo on `PATCH /employer/profile` — PHP does
not parse multipart bodies on PUT/PATCH. Images go to BunnyCDN.

---

## 5. Jobs 🔒

**EmployerJobResource**
```json
{
  "id": 12, "title": "...", "description": "...", "category": "Plumbing",
  "skills": [...], "wage_min": 20000, "wage_max": 26000, "wage_type": "monthly",
  "wage_label": "₹20,000 – ₹26,000 / monthly",
  "address": "Plot 12, Sanganer", "city": "Jaipur", "state": "Rajasthan",
  "location_label": "Jaipur, Rajasthan", "latitude": 26.8, "longitude": 75.8,
  "work_mode": "both", "work_mode_label": "Both (Site & Home)",
  "interview_mode": "remote", "interview_mode_label": "Interview on phone / video",
  "vacancies": 3, "experience_min": 1, "experience_max": 5, "experience_label": "1–5 yrs",
  "shift": "day", "shift_start": "09:00", "shift_end": "18:00", "shift_hours_label": "9:00 AM – 6:00 PM",
  "shift_timings": [],                          // rotational: [{ "name": "1st shift", "start", "end", "label" }, …]
  "work_hours": null, "work_hours_period": null, // flexible: 8, "day" | "week"
  "core_start": null, "core_end": null,          // flexible: optional core window
  "gender": "both", "gender_label": "Male & female",  // male | female | both | null
  "perks": [...],
  "contact_mode": "both", "contact_phone": "9876543210",
  "contact_name": "Ramesh Kumar", "contact_designation": "Supervisor",
  "reposted_from_id": null,
  "requires_worker_fee": false, "worker_fee_amount": null,
  "status": "active", "status_label": "Active",
  "stats": { "views": 240, "applicants": 12, "shortlisted": 3, "interview": 1, "hired": 1 },
  "boost": { "active": true, "tier": "standard", "until": "2026-08-09T..." },
  "share_url": "https://.../jobs/12",
  "created_at": "...", "created_ago": "2 days ago", "expires_at": null
}
```

### `GET /employer/jobs?status=draft|active|closed&q=<search>`
Paginated (15/page), newest first — the My Jobs tabs. `q` matches the title.
The response also has `hiring_paused`: `true` when the job plan ran out, so the
live jobs are out of search and closed to applications until it renews. Show a
banner with a Renew button above the list.

### `POST /employer/contact-email/send-code` 🔒 `{ "email" }` · `POST /employer/contact-email/verify` 🔒 `{ "email", "code" }`
Proves a job's `contact_email` (mandatory, with company and address, when `contact_company` is sent on an active job). Details, and the other job fields added on 2026-12-01 (`area`, `incentive_min`, `qualifications`, `certifications`, `worker_fee_receiver`, `worker_fee_note`, `hiring_urgency` `asap` / `soon` / `can_wait`): `app-updates/2026-12-01/employer-job-post-contact-fee-bonus-joining.md`.

### `GET /employer/jobs/suggest-description`
AI drafts for the Post Job screen's description box, so the employer is not
staring at an empty textarea. Throttled to 20/min.
```
?title=Handloom weaver&category=Weaving&city=Jaipur&state=Rajasthan&skills[]=Dyeing&language=hi
```
`language`: `en` (default) or `hi` — Hindi in Devanagari.
```json
{ "suggestions": [ "We need an experienced plumber…", "Looking for a skilled plumber…" ] }
```
`title` is required (3–150 chars); everything else is optional and only sharpens
the draft. Normally two suggestions come back — show them as pickable cards and
let the employer edit after choosing. With no AI key configured (or the provider
down) you get **one** template-built draft instead, so always render whatever
length the array is. Same wording returns cached drafts for a day.

### `GET /employer/jobs/suggest-category?title=Need blouse tailor`
The category and skills a job title suggests: call it when a job profile is
picked (see `job_profiles` in form-options) or after a custom title is typed.
Instant word matching, no AI, 60/min.
```json
{ "suggestion": { "category": "Tailoring", "job_profile": "Blouse Tailor",
                  "skills": ["Blouse stitching", "Cutting", "Stitching", ...] } }
```
`suggestion` is `null` when nothing fits, or two crafts fit equally. Fill the
category only if the employer has not picked one. Pre-add the first 3 skills as
removable tags only when the skill box is empty. See
[`app-updates/2026-11-18/employer-job-profiles-suggest-category-and-skills.md`](app-updates/2026-11-18/employer-job-profiles-suggest-category-and-skills.md).

The job title is a search box over `job_profiles` with **+ Add "‹typed›"** as
its last row, and the category sits beside it with **Other (not in the list)**
as its last option (`category: null`). See
[`app-updates/2026-11-19/employer-job-title-add-your-own.md`](app-updates/2026-11-19/employer-job-title-add-your-own.md).
A title no category lists is noted on the server for the admin to add to a
category.

### `GET /employer/jobs/{job}` → `{ "data": EmployerJobResource }`

### `POST /employer/jobs`
Post a job (or save a draft with `status: "draft"`). An active job notifies
matching workers (same city or overlapping skill; everyone if nothing matches)
and emails the employer a confirmation.
```json
// body
{
  "title": "Plumber for Apartment Project",
  "description": "12-floor residential project...",
  "category": "Weaving", "skills": ["Handloom weaving", "Dyeing"],
  "wage_min": 20000, "wage_max": 26000, "wage_type": "monthly",
  "state": "Rajasthan", "city": "Jaipur", "address": "Plot 12, Sanganer",
  "latitude": 26.8, "longitude": 75.8,          // optional: placed from the address when missing
  "work_mode": "both",                          // the interview follows it (no interview_mode since 2026-11-22)
  "vacancies": 3, "experience_min": 1, "experience_max": 5,
  "shift": "day", "shift_start": "09:00", "shift_end": "18:00",
  // rotational instead: "shift_timings": [{ "start": "06:00", "end": "14:00" }, …] (1–6)
  // flexible instead:   "work_hours": 8, "work_hours_period": "day", "core_start": "12:00", "core_end": "16:00"
  "gender": "both",                             // optional: male | female | both
  "perks": ["ESI", "PF", "Diwali bonus"],       // any perk; the list is only suggestions
  "contact_mode": "both", "contact_phone": "9876543210",
  "contact_name": "Ramesh Kumar", "contact_designation": "Supervisor",
  "requires_worker_fee": false,
  // "worker_fee_purpose": "uniform",           // with a fee: uniform | tools | security_deposit | training | exam | documentation | other
  // The job details (2026-11-19, redone 2026-11-22), all optional:
  "english": "basic",                           // basic | good | fluent
  "age_min": 18, "age_max": 40,                 // 18–70
  "languages": ["Hindi", "Marwari"],            // the usual ones and the employer's own
  "assets": ["aadhaar", "Sewing machine"],      // usual items by value, the employer's own as typed
  "reach": "nearby", "reach_km": 15,            // nearby: 1–50 km (10 when left out)
  // or: "reach": "city", "reach_city": "Kanpur", "reach_state": "Uttar Pradesh",
  "relocation_allowed": false,
  "incentive_max": 2000, "incentive_type": "Per-piece rate",
  "work_days": ["mon","tue","wed","thu","fri","sat"],
  "interview_days": ["mon","tue","wed","thu","fri","sat"],
  "interview_start": "11:00", "interview_end": "16:00",
  "interview_address": null,                    // null = at the job address
  "hiring_urgency": "immediate",                // immediate | can_wait
  "other_requirements": "Must know hand embroidery on silk.",
  "ai_shortlist_enabled": true, "ai_call_enabled": true,   // optional, both default true
  "status": "active"
}
// 201 → { "message": "Job posted.", "job": { ...EmployerJobResource } }
```
Rules: `title` required ≤255 · `description` required ≤5000 ·
`category` optional ≤100, `null` = "Other (not in the list)": karigars then find
the job only by searching, since feeds and alerts follow the category ·
`vacancies` required 1–10000 · `status` required in draft/active/closed ·
`wage_type` is `monthly` (wages are per month; a `daily` or `hourly` figure sent by an older build is stored ×26 / ×208 as monthly) · `wage_max` ≥ `wage_min` ·
`experience_min` / `experience_max` 0–60, max ≥ min · `shift` in
day/night/rotational/flexible · `shift_start` / `shift_end` `"HH:MM"` 24-hour,
both or neither (a night shift may end before it starts) · rotational
`shift_timings` 1–6 rows, each `start` + `end`, never equal · flexible
`work_hours` 1–24 (`work_hours_period: day`, the default) or 1–168 (`week`),
`core_start` + `core_end` together, need `work_hours`, and the window must fit
in one day's hours (weekly ÷ 6 days) · changing the shift type drops the
previous type's fields · `gender` in male/female/both · `perks.*` any text
≤40 chars, ≤15 perks (trimmed, repeats dropped) · `skills.*` ≤30 items ·
`address` ≤255 · `work_mode` in on_site/remote/both (where the karigar works:
the employer's place, their own home, or either; left out → `on_site`, or what
the job had on an edit) · `interview_mode`: **not asked since 2026-11-22**, set
from `work_mode` (on_site → in person, remote → phone/video, both → the
karigar chooses on the AI call); an older build that sends it (on_site/remote/
both) keeps its answer, and an edit that sends neither mode keeps the job's ·
`contact_mode` in apply/call/both (defaults to `apply`;
`contact_phone` required for call/both; `contact_name` and
`contact_designation` ≤100, shown to karigars next to the number on a job that
takes calls; the designation is **required on a call / both job** going live
or saved live (`422`, app and website alike), optional for apply, see
[2026-11-22](app-updates/2026-11-22/employer-job-post-redo.md)) ·
`requires_worker_fee` boolean (defaults false;
`worker_fee_amount` required when true) · `expires_at` optional, after today ·
`ai_shortlist_enabled` / `ai_call_enabled` optional booleans (a new job gets
both `true`; an edit that leaves them out keeps what the job had). AI calls are
paid for with AI call credits (§6c): a new job that leaves `ai_call_enabled`
out while the account is short of credits gets it **switched off** rather than
refused.

The job details (2026-11-19, redone 2026-11-22: see
[`app-updates/2026-11-22/employer-job-post-redo.md`](app-updates/2026-11-22/employer-job-post-redo.md)):
`job_type` and `education` are **no longer asked** (sent anyway, ignored) ·
`english` in basic/good/fluent (`none` from an older build is stored as
`basic`) · `age_min` / `age_max` 18–70, max ≥ min · `languages.*` any text ≤30,
≤15 of them (a usual language is stored as listed) · `assets.*` the usual
values from `details.assets` or the employer's own text ≤40, ≤15 of them ("Aadhaar
card" is stored as `aadhaar`) · `reach` in nearby/city · `reach_km` 1–50 with
nearby (left out → the job's range, else 10) · `reach_city` + `reach_state`
≤100 with city (empty on a job going live → `422`; left out entirely → the
job's own city, as before) · switching reach clears the other's fields ·
`relocation_allowed` boolean · `incentive_max` 1–1 crore
(no amount clears `incentive_type`), `incentive_type` ≤100 ·
`worker_fee_purpose` from `details.worker_fee_purposes`, cleared when there is
no fee · `work_days.*` / `interview_days.*` in mon…sun · `interview_start` +
`interview_end` `"HH:MM"`, both or neither, end after start ·
`interview_address` ≤255 (dropped for a remote interview) · `hiring_urgency` in
immediate/can_wait · `other_requirements` ≤500. All optional, and an edit that
leaves them out keeps them. `other_requirements`, `incentive_type`,
`interview_address`, the fee purpose, the employer's own languages and
must-have items, and the contact person go through the job safety check with
the title and description.

**Title lock**: once a job has been live (`title_locked: true`), its title
cannot change. Sending a different title gets `422` with `errors.title`. Case
and spacing may still be fixed. A draft (never live) can change it freely.

**Posting gate** — `422` before anything is created:
- `"Subscribe to a plan to post jobs."` — no active plan and the free first post
  is used up / switched off in admin.
- `"You have reached your plan's job posting limit."` — plan limit hit.
- `code: "ai_credits_required"` — the job goes live with `ai_call_enabled: true`
  and the account has fewer credits than `ai.credits.min_for_job`. The body
  carries `ai_credits` (the §6c summary). Offer **Recharge** or switching AI
  calls off. Drafts are never refused, and a live job whose AI calls were
  already on can still be edited.

No `latitude`/`longitude` but an `address` or `city`: the server finds the map
pin from the address (or city and state), as the web form does.

### `PUT|PATCH /employer/jobs/{job}` — same body → `{ "message": "Job updated.", "job": {...} }`
A job that has been live keeps its title (`title_locked: true` on the job):
show the title read-only with "To change the title, post a new job". Someone
who may not edit the job gets `403` before any validation.

### `GET /employer/jobs/form-options`
What the Post Job form offers:
```json
{ "category_skills": { "Weaving": ["Handloom weaving", "Powerloom operation", "Dyeing", ...], ... },
  "perks": ["ESI", "PF", "Food", "Accommodation", ..., "Diwali bonus"],
  "job_profiles": [ { "title": "Tailor", "category": "Tailoring" }, { "title": "Darzi", "category": "Tailoring" }, ... ],
  "shifts": ["day", "night", "rotational", "flexible"],
  "shift_defaults": { "day": { "start": "09:00", "end": "18:00" }, "night": { "start": "21:00", "end": "06:00" } },
  "max_shift_timings": 6,
  "work_hours_periods": ["day", "week"],
  "genders": [ { "value": "male", "label": "Male" }, { "value": "female", "label": "Female" },
               { "value": "both", "label": "Male & female" } ],   // the job post shows "Men", "Women", "Men & women"
  "work_modes": [ { "value": "on_site", "label": "At workplace / Site" },  // "Work location"
                  { "value": "remote", "label": "Work from home" },
                  { "value": "both", "label": "Both (Site & Home)" } ],
  "interview_modes": [ { "value": "on_site", "label": "Interview in person" },   // for older builds only (not asked since 2026-11-22)
                       { "value": "remote", "label": "Interview on phone / video" },
                       { "value": "both", "label": "Interview in person or on phone / video" } ],
  "ai": { "shortlist_available": true, "call_available": false,
          "credits": { "enabled": true, "balance": 4, "min_for_job": 10, "can_enable": false } },
  // The choices for the job details, each { value, label }, and limits
  // (2026-11-19; job_types and education_levels removed 2026-11-22).
  "details": {
    "english_levels": [ { "value": "basic", "label": "Basic" }, { "value": "good", "label": "Good" }, { "value": "fluent", "label": "Fluent" } ],
    "reach": [ { "value": "nearby", "label": "Nearby" }, { "value": "city", "label": "From a city" } ],
    "worker_fee_purposes": [ { "value": "uniform", "label": "Uniform / T-shirt / bag" }, ... ],
    "assets": [ { "value": "aadhaar", "label": "Aadhaar card" }, ... ],
    "weekdays": [ { "value": "mon", "label": "Mon" }, ... ],
    "hiring_urgencies": [ { "value": "immediate", "label": "Hiring immediately" }, { "value": "can_wait", "label": "Can wait" } ],
    "spoken_languages": ["Hindi", "English", ...],
    "max_languages": 15, "max_assets": 15,
    "default_work_days": ["mon","tue","wed","thu","fri","sat"],
    "age_min": 18, "age_max": 70,
    "nearby_km": 10, "reach_km_min": 1, "reach_km_max": 50, "reach_km_quick": [5, 10, 20, 30] },
  // Per category, what most of its jobs ask; "" = the usual values for craft work.
  "requirement_defaults": {
    "": { "values": { "experience_level": "any", "english": "basic", "gender": "both", "reach": "city" }, "jobs": 0, "from_jobs": [] },
    "Tailoring": { "values": { ... }, "jobs": 10, "from_jobs": ["experience_level"] } } }
```
`requirement_defaults`: fill these in on a new job once its category is picked,
for whatever the employer has not chosen, and tag each chip "Popular" when
its field is in `from_jobs`, else "Usual". `experience_level` any / fresher /
experienced maps to `experience_min` / `experience_max`: any = both null,
fresher = 0 and 0, experienced = min (≥1) and an optional max.
`ai.credits.can_enable: false` → show the AI call switch off and disabled, with
"AI call credits: 4 · needs at least 10 to switch AI calls on" and a
**Recharge credits** link to the credits screen. `enabled: false` means the
admin made AI calls free: hide the credits line.
`ai` says which of the job's AI switches the admin has on platform-wide. Show a
switch that is `false` here disabled, with "Switched off by the admin". See
`docs/app-ai-switches-and-karigar-verification.md`.
Suggest `category_skills[<chosen category>]` as skill chips once a category is
picked; the employer may still type others. `perks` are the usual ones plus this
employer's own from earlier jobs.

### `GET /employer/jobs/matching-karigars`
"Karigars ready for this job" on the Preview & publish step. Query:
`category`, `skills[]`, `latitude`, `longitude`, `city`, `reach`, `reach_km`
(nearby), `reach_city` + `reach_state` (city), `gender`, `experience_level`,
`experience_min` (all optional; `education` is no longer read). 30 a minute.
```json
{ "count": 8, "radius_km": 10, "reach_city": null,
  "karigars": [ { "id": 41, "name": "Vimla Y.", "avatar_url": null, "gender": "female",
                  "experience_years": 25, "education": "Below 10th", "languages": ["Hindi"],
                  "skills": ["Tailoring"], "verified": false,
                  "distance_km": 3.2, "distance_label": "3.2 km", "location_label": "Sanganer, Jaipur" } ] }
```
A karigar counts when one of their skills is the category or a job skill, they
are available, they live where the job gets its karigars from — nearby: within
`radius_km` of the pin (`reach_km`, 10 when not sent) or in the job's city
without a pin; a city job with a city: in `reach_city` (and its state), and
then `radius_km` is `null`; no reach or no city picked yet: within 30 km of the
pin or in the job's city — and they meet the gender and experience asked
(what they never filled in does not count against them).
Karigars this employer rejected in the Worker Database are left out. At most
five come back, first name and initial only, never a phone number. No category
or no place yet → `count: 0`.

### `POST /employer/jobs/{job}/repost`
A closed or expired job copied into a new job, live today. It is a new job post:
the plan's job-post limit applies. The old job and its applicants stay as they
were; the copy has `reposted_from_id`. An expiry date runs as long as the old
one did.
```json
// 201
{ "message": "Job reposted.", "job": { ...EmployerJobResource } }
// 422 — still live, a draft, or no job posts left
{ "message": "This job is still live.", "code": "cannot_repost" }
```
A draft flipped to `active` fires the same worker notifications as a fresh post.
### `POST /employer/jobs/{job}/close` → `{ "message": "Job closed.", "job": {...} }`
### `DELETE /employer/jobs/{job}` → `{ "message": "Job deleted." }`

### `GET /employer/jobs/{job}/matches`
"✨ Matched for this job" — up to 20 **available** workers whose skills or
category, city and minimum experience fit the job and who have **not** applied
yet, best experience first.
```json
{ "workers": [ { "id", "user_id", "name", "avatar_url", "skills": [...], "city", "state",
    "experience_years", "expected_wage", "wage_type", "available", "verified",
    "rating", "invited": false } ], "total": 6 }
```
`id` is the worker **profile** id; `invited` is true once you have invited them.

### `POST /employer/jobs/{job}/invite`
Invite a matched worker to apply — in-app + push notification. Idempotent:
inviting twice returns `200` with `"invited": true` and sends nothing.
```json
// body (worker_id is the worker's USER id) → 201
{ "worker_id": 42, "message": "Site is in Guindy, start Monday." }
{ "message": "Invite sent to Ravi.", "invited": true }
// 200 on a repeat
{ "message": "This worker has already been invited.", "invited": true }
// 422 when the karigar switched "Available for work" off
{ "message": "This karigar is not available for work right now.", "code": "worker_unavailable" }
```

---

Karigars this employer rejected (§7) are left out. Each row also carries
`distance_km`, `distance_label`, `distance_approx`, `area`, `location_label`
(measured from the job's site) and `unlocked_by_count`, as in §7.

## 6. Applicants 🔒

**ApplicantResource**
```json
{
  "id": 14, "status": "pending", "status_label": "Pending", "stage": "pending",
  "shortlisted": false, "cover_note": "...", "expected_wage": 23400,
  "contact_unlocked": true,          // always true: applicants are never locked
  "offer": { "wage": 23400, "start_date": "2026-08-10", "message": "Report by 9 AM" } | null,
  "interview": { "at": "2026-08-02T10:30:00+05:30", "at_label": "02 Aug 2026, 10:30 AM",
                 "mode": "site", "note": "Gate 2" } | null,
  "resume": { "name": "suresh-plumber.pdf", "uploaded_at": "...", "download_url": "..." } | null,
  "ai": { "score": 82, "recommendation": "strong_match", "recommendation_label": "Strong match",
          "summary": "...", "matched_skills": [...], "red_flags": [...] } | null,
  "screening_call": { "id": 79, "status": "completed", "status_label": "Completed",
                      "outcome": "interested", "outcome_label": "Interested",
                      "summary": "...", "has_conversation": true,
                      "created_ago": "10 minutes ago" } | null,
  "created_at": "...", "created_ago": "3 hours ago", "tracking_steps": [...],
  "job": { "id": 12, "title": "..." },
  "worker": { "id", "profile_id", "name", "rating", "reviews_count", "avatar_url", "bio",
              "skills": [...], "spoken_languages": [...], "experience_years",
              "city", "state",
              "distance_km": 2.3, "distance_label": "2.3 km", "distance_approx": false,
              "area": "Sanganer", "location_label": "Sanganer, Jaipur",
              "unlocked_by_count": 1,
              "expected_wage", "wage_type", "available",
              "verified", "phone": "9876543210", "email": "suresh@…" | null }
}
```
`worker.id` is the karigar's **user id**; `worker.profile_id` is the id for
`GET /employer/workers/{worker}`. Do not pass `worker.id` there: it opens a
different karigar.

The distance is from the **job's site** (the employer's pin when the job has
none), labelled as in §7: `"~4 km"` while the karigar only gave a city.
`unlocked_by_count` = other employers who unlocked this karigar in the Worker
Database.
Show `ai.recommendation_label`, never `ai.recommendation`: the second is a code
(`strong_match | good_match | maybe | weak`). `screening_call` is the newest AI
screening call (§6b), `null` when none was placed: show `outcome_label` and
`summary` on the card, and a **View conversation** button when
`has_conversation` is true, which opens `GET /employer/screening-calls/{id}`.
`screening_call` is on the applicant list, the shortlisted list, a single
applicant and the dashboard's `recent_applicants`.
Worker `phone` / `email` are always sent: an applicant's contact needs **no
unlock** (changed 9 Oct 2026). `email` is `null` when the karigar has none.
Unlocks are only for the Worker Database (§7). `stage` is
one of `pending | shortlisted | interview | hired | rejected` and the stages are
**exclusive**, so the segmented tabs add up to `all`.

**Which applicants the employer sees.** Applicants arrive in **batches**,
oldest first: the first 20, then 15 more each time every applicant shown so far
has a decision (shortlisted, interview, hired or rejected). Both sizes are
admin settings. Applicants show only while the account holds an active **job
plan**; without one (never subscribed, or the plan ran out) only the count is
shown. Shortlisted, interviewed and hired applicants always stay visible. Every
`{application}` route on a hidden applicant returns `403` "This applicant is not
visible on your plan yet.

### `GET /employer/jobs/{job}/applicants?stage=all|pending|shortlisted|interview|hired|rejected&sort=best_match|recent`
Paginated (20/page). **`sort` defaults to `best_match`** (AI score descending,
unscored applicants last); `recent` is newest first.
```json
{
  "data": [ { ...ApplicantResource } ],
  "counts": { "all": 12, "pending": 8, "shortlisted": 3, "interview": 1, "hired": 1, "rejected": 0 },
  "access": { "total": 40, "visible": 20, "hidden": 20, "reason": "batch",
              "undecided": 6, "next_batch": 15 },
  "links": {...}, "meta": {...}
}
```
`data` and `counts` cover only the visible applicants; `access.total` is
everyone who applied. `access.reason` says why some are hidden:

| `reason` | Show |
|---|---|
| `null` | Nothing hidden |
| `batch` | "Showing {visible} of {total}. Shortlist, hire or reject the {undecided} still open to see the next {next_batch}." |
| `no_plan` | "{hidden} applicants are waiting. Subscribe to a plan to see them." + Plans button |
| `plan_expired` | "Your plan has ended, so {hidden} applicants are hidden. Renew to see them again; shortlisted and hired applicants stay visible." + Renew button |

### `GET /employer/shortlisted`
Everyone shortlisted across **all** of the employer's jobs — the app's own
Shortlisted screen, not scoped to one job. Paginated (20/page), most recently
shortlisted first, each row carrying its `job`.
```json
{ "data": [ { ...ApplicantResource } ], "links": {...}, "meta": {...} }
```
(The per-job tab is the applicants list with `stage=shortlisted`.)

### `GET /employer/applicants/{application}` → `{ "data": ApplicantResource }`

### `PATCH /employer/applicants/{application}/status`
Hire or reject — notifies the worker (in-app + push + email). The Hire sheet's
offer fields are stored on the application and echoed back as `applicant.offer`
(ignored on a reject). All three are optional, but the Hire sheet should ask for
them: the worker's push reads "Sri Sai Constructions hired you for "Plumber".
₹23,400 / month · Joining 12 Oct 2026", and their app shows the offer with the
note, the job address and a number to call. See
`docs/app-updates/2026-10-09/hire-offer.md`.
```json
// body → 200
{ "status": "accepted",            // or "rejected"
  "offered_wage": 23400, "start_date": "2026-08-05", "message": "Report by 9 AM" }
{ "message": "Applicant Accepted.", "applicant": { ...ApplicantResource } }
```

### `POST /employer/applicants/{application}/shortlist`
Toggle shortlist. Shortlisting notifies + emails the worker; un-shortlisting is silent.
When AI screening calls are on (admin setting + the job's `ai_call_enabled`),
shortlisting also rings the worker: right away inside calling hours, otherwise
booked for the morning (call `source: "shortlist"`). `message` says which, and
`applicant.screening_call` carries the new call. Show `message` as sent.
→ `{ "message", "applicant": { ...ApplicantResource } }`

### `POST /employer/applicants/{application}/interview`
Schedule (or reschedule) an interview — moves the applicant into the Interview
stage, auto-shortlists them and notifies the worker (in-app + push).
```json
// body → 200
{ "interview_at": "2026-08-02T10:30:00+05:30", "mode": "site", "note": "Gate 2, ask for Anil" }
{ "message": "Interview invite sent.", "applicant": { ...stage: "interview" } }
```
`mode` is one of `site | phone | video` (`interview_modes` in `/reference`),
`note` ≤1000 chars.

### `DELETE /employer/applicants/{application}/interview`
Cancel it — the applicant drops back to `shortlisted`.
→ `{ "message": "Interview cancelled.", "applicant": {...} }`

### `POST /employer/applicants/{application}/unlock` (deprecated)
Applicants are no longer unlocked; their number is in every ApplicantResource.
This route stays only for app builds that still call it: it spends nothing and
always returns `200 { "applicant": {...} }`. New builds should not call it.

### `POST /employer/jobs/{job}/rescore`
Queue AI scoring for the job's applicants — unscored ones only, or everyone with
`?force=1`.
→ `{ "message": "7 applicants queued for AI scoring.", "queued": 7 }`

### Applicant resumes
When the worker has uploaded one, `ApplicantResource.resume` carries it:
```json
"resume": { "name": "suresh-plumber.pdf",
            "uploaded_at": "2026-07-30T05:20:11+00:00",
            "download_url": "https://…/api/v1/employer/applicants/14/resume" }
```
`null` when the worker has no resume. The resume's text feeds the AI score, so
an applicant with a resume is scored on it rather than on their profile alone.

### `GET /employer/applicants/{application}/resume`
Streams the PDF (`application/pdf`, `Content-Disposition: attachment` with the
worker's original filename). **Token-authenticated** — send the same
`Authorization: Bearer` header as every other call, so the app can preview or
save the file in-place rather than kicking the user out to a browser.
`403` when the application is not on one of your jobs; `404` when the worker has
no resume on record. This is the URL `resume.download_url` already points at.

### AI scoring, shortlisting and rejection
Scoring always runs and always drives `sort=best_match` — nothing gates it. What
the **admin** controls (Admin → Settings, both off by default) is whether the
score also *acts*:

| Setting | Effect when on |
| --- | --- |
| `ai_auto_shortlist_enabled` + `ai_auto_shortlist_threshold` (default 80) | An applicant at or above the threshold is shortlisted and notified. |
| `ai_auto_reject_enabled` + `ai_auto_reject_below` (default 30) | An applicant below the floor is set to `rejected` and notified. |

Auto-reject only ever touches an untouched application — still `pending`, never
shortlisted, no interview booked — so an employer decision is never overwritten.
When both gates could fire on the same applicant, shortlisting wins.

---

## 6b. AI screening calls 🔒
The platform rings the applicant on a real phone line, asks in their language
whether they are still interested, and collects an interview time to offer. The
agent never books anything — **the employer confirms the slot**, because the
agent has no idea what the employer's week looks like.

**ScreeningCallResource**
```json
{
  "id": 7, "application_id": 14, "attempt": 1, "language": "hi",
  "status": "completed", "status_label": "Completed",
  "outcome": "interested", "outcome_label": "Interested",
  "summary": "Suresh is interested and can come Thursday morning.",
  "proposed_interview_at": "2026-08-06T10:00:00+05:30",
  "proposed_interview_label": "06 Aug 2026, 10:00 AM",
  "proposed_mode": "site", "employer_confirmed": false,
  "awaiting_confirmation": true, "duration_seconds": 74,
  "failure_reason": null, "created_at": "...", "created_ago": "20 minutes ago",
  "has_conversation": true,
  "has_recording": true,
  "recording_url": "https://superkarigar.com/api/v1/screening-calls/7/recording?expires=…&signature=…",
  "transcript": "assistant: नमस्ते…\nuser: हाँ जी…",          // with ?with_transcript=1
  "conversation": [                                         // with ?with_transcript=1
    { "speaker": "agent",   "text": "नमस्ते। क्या आप अभी भी interested हैं?" },
    { "speaker": "karigar", "text": "हाँ जी।" }
  ]
}
```
`status` ∈ `queued | dialing | in_progress | completed | no_answer | busy |
failed | cancelled`; `outcome` ∈ `interested | not_interested | callback_later |
already_placed | unclear` (`null` until the call completes). `transcript` is
only included when you pass `?with_transcript=1` — it is long, so ask for it on
the call-detail screen only. **Show `conversation`, not `transcript`**: it is the
same text already split into chat turns, `speaker` ∈ `agent | karigar` (agent on
the left, karigar on the right). `has_conversation` is always sent and says
whether there is anything to show.

**Call recording.** `recording_url` is the call's audio, one mono MP3 with both
voices (`null` while `has_recording` is false: the agent uploads it a few
seconds after the result, and calls that were not picked up have none). It is a
**signed link that needs no token**: hand it straight to the audio player
(just_audio / ExoPlayer / AVPlayer), no `Authorization` header. It works for
**2 hours**; after that it answers 403, so re-fetch the call for a fresh link
rather than caching it. The server answers byte-range requests, so seeking works
and iOS plays it. Show a play bar with a seek slider at the top of the **View
conversation** screen, above the summary.

The worker's phone number is deliberately **not**
in this payload; take it from the applicant (ApplicantResource).

### `GET /employer/applicants/{application}/screening-calls`
```json
{ "calls": [ { ...ScreeningCallResource } ],
  "can_call": false, "blocked_because": "already_screened" }
```
Drive the "Call & schedule" button off `can_call`. When it is `false`,
`blocked_because` says why — show it as the disabled reason:

| code | meaning |
| --- | --- |
| `provider_not_configured` | Calling is not switched on yet. |
| `no_caller_id` | No calling number is configured yet. |
| `application_closed` | The application is rejected or withdrawn. |
| `interview_already_scheduled` | An interview is already booked. |
| `no_phone_number` | This worker has no phone number on file. |
| `worker_opted_out` | The worker opted out of automated calls (TRAI). |
| `call_in_progress` | A call is already on its way. |
| `already_screened` | This worker has already been screened. |
| `no_credits` | Not enough AI call credits for one more call. Link to the credits screen (§6c). |

### `GET /employer/screening-calls/{call}`
One call, **always with** `transcript` and `conversation`. For the **View
conversation** screen, opened from the applicant card (`screening_call.id`) or
the AI Interviews list (`GET /employer/ai-interviews`: `id`, where each row has
`has_conversation` and `duration_seconds` too; `duration_seconds` is `null` when
the call never connected).
```json
{ "call": { ...ScreeningCallResource, "conversation": [ ... ] } }
```
`403` for a call on another employer's job.

### `POST /employer/applicants/{application}/screening-calls`
No body. → `202`
```json
{ "message": "Call queued for 06 Aug, 9:00 AM.", "calling_at": "2026-08-06T09:00:00+05:30" }
```
Calls are only placed inside the permitted daytime window — one queued at night
is held until morning, and `calling_at` is that time (compare it to now to
decide between "Calling now…" and "Queued for …"). `422 { "code": <blocker> }`
with one of the codes above when the applicant cannot be called.

The call runs in the background; the app learns the result from the push
notification and by re-fetching this list. There is no websocket.

### `POST /employer/screening-calls/{call}/confirm`
Books the interview the worker offered and notifies them.
```json
// body — both optional; omit to accept the slot exactly as proposed
{ "interview_at": "2026-08-06T11:00:00+05:30", "mode": "site" }
{ "message": "Interview confirmed — the worker has been notified.",
  "applicant": { ...ApplicantResource }, "call": { ...ScreeningCallResource } }
```
Send `interview_at` only to **move** the slot (must be in the future); `mode` is
one of the interview modes from `GET /reference`. `422 { "code":
"no_proposed_slot" }` when the call produced no time to confirm — e.g. the
worker said no, or never answered.

### `GET /employer/ai-call-settings` · `PUT /employer/ai-call-settings`

The account's own rules for when applicants are rung automatically: trigger
(on shortlist, or as soon as they apply), delay, own calling hours and days
inside the platform's, who qualifies (everyone / AI score ≥ N / only a manual
shortlist), a daily cap per job, and the interview-day reminder call. Shapes,
fields and rules: `docs/app-updates/2026-11-13/employer-ai-call-settings-and-interview-slots.md`.
Also there: the interview-day pushes (`application.interview_reminder`,
`interview.reminder_call`) and the applicant's `interview_reminder_call`.

---

## 6c. AI call credits 🔒

AI screening calls are paid for from a prepaid balance of **AI call credits**.
The admin sets the rate (default **1 credit = 1 minute**), the packs and their
prices. Rules, also sent as `rules` for the app to show:

- Charged **per started minute**: a 2 min 10 s call is 3 minutes.
- Only a call the worker **picked up** is charged; no answer, busy and failed
  calls are free.
- While a call is on the line it **holds** enough credits for its longest
  possible run (`max_call_minutes`); the rest comes back when it ends. So
  `available` = `balance` − `held`.
- No credits for one more call → the call is not placed (`no_credits`, §6b), a
  booked call is cancelled with `failure_reason: "no_credits"`, and the
  employer gets a push `type: "ai_credits.low"`.
- Credits never expire. Recruiters and managers see the account's balance; only
  the owner buys.

### `GET /employer/ai-credits`
```json
{
  "credits": {
    "enabled": true,            // false = admin made AI calls free; hide the screen's balance warnings
    "balance": 48, "held": 0, "available": 48,
    "per_minute": 1, "minutes": 48,
    "min_for_job": 10, "can_enable_on_job": true,
    "low": false,               // under the admin's alert line: show a warning
    "max_call_minutes": 6
  },
  "packs": [
    { "id": 2, "name": "Growth", "price": 999, "gst_amount": 179.82, "price_with_gst": 1178.82,
      "credits": 90, "bonus_credits": 10, "total_credits": 100, "minutes": 100, "popular": true }
  ],
  "rules": ["1 credit = 1 minute of AI calling.", "Charged per started minute: …", "…"],
  "totals": { "added": 100, "spent": 52, "calls": 14, "recharged_amount": 1178.82 },
  "can_buy": true,              // owner and payments on
  "billing_email": "accounts@company.in",
  "payment": { "configured": true, "key": "rzp_live_xxx" }
}
```

### `GET /employer/ai-credits/ledger?filter=all|added|spent&page=1&per_page=20`
Every change to the balance, newest first:
```json
{
  "data": [
    { "id": 31, "type": "call", "type_label": "AI call", "direction": "debit",
      "credits": -3, "balance_after": 45,
      "description": "AI call — Ramesh Kumar · Plumber for apartment project · 2 min 14 s",
      "seconds": 134, "screening_call_id": 88, "amount_paid": null, "invoice": null,
      "created_at": "2026-10-16T09:12:00+00:00", "created_label": "16 Oct 2026, 2:42 PM" },
    { "id": 30, "type": "recharge", "type_label": "Recharge", "direction": "credit",
      "credits": 90, "balance_after": 48, "description": "Recharge — Growth pack",
      "amount_paid": 1178.82,
      "invoice": { "id": 12, "number": "KRG/26-27/00012", "url": "…/api/v1/employer/invoices/12",
                   "pdf_url": "…/pdf", "web_url": "…", "web_pdf_url": "…" } }
  ],
  "meta": { "current_page": 1, "last_page": 3, "per_page": 20, "total": 47 },
  "balance": 45
}
```
`type`: `recharge` · `bonus` (with a pack) · `welcome` (admin's gift to new
employers) · `call` · `admin_credit` / `admin_debit` (by Super Karigar, the
reason is the `description`) · `refund`. `screening_call_id` opens the call
(`GET /employer/screening-calls/{call}`).

### `POST /employer/ai-credits/packs/{pack}/checkout` (owner only)
Body `{ "email": "accounts@company.in" }`, optional: where the GST invoice goes
(saved on the account, same as plan checkout).
```json
// 201
{ "purchase_id": 7, "razorpay_order_id": "order_Nxyz", "razorpay_key": "rzp_live_xxx",
  "amount_paise": 117882, "currency": "INR",
  "pack": { ...as in packs }, "amounts": { "subtotal": 999, "gst_percent": 18, "gst": 179.82,
  "cgst": 89.91, "sgst": 89.91, "igst": 0, "place_of_supply": "Haryana (06)", "total": 1178.82 },
  "billing_email": "accounts@company.in" }
```
Open the Razorpay checkout SDK with `key: razorpay_key`, `order_id:
razorpay_order_id`, `amount: amount_paise`. This is a **one-time order**, not a
subscription. `403` for a team member, `422 payments_off`, `502 checkout_failed`.

### `POST /employer/ai-credits/callback`
Send the three values the SDK returns on success:
```json
{ "razorpay_payment_id": "pay_xxx", "razorpay_order_id": "order_xxx", "razorpay_signature": "…" }
// 200
{ "message": "100 AI call credits added.", "credits": { ...as above }, "invoice_id": 12 }
// 422 { "code": "verification_failed" }
```
Safe to retry: the credits and the GST invoice are added once. If the app dies
before calling this, the Razorpay webhook credits the purchase anyway, so on
reopening just re-fetch `GET /employer/ai-credits`.

---

## 7. Find Workers 🔒
Typesense-powered directory, 15/page. A number is shown only for karigars this
employer has **unlocked** (`POST /employer/workers/{worker}/unlock` spends one
database unlock; `422` with `code: "verification_required"` while an admin wants the
business verified first, a switch that is off by default: show `message` and lead to
KYC), and for karigars who applied to one of its jobs, whose number
shows with no unlock (`contact_unlocked: true`, `can_unlock: false`). The plan's database
quota (`access.quota`) says how far down the results can be unlocked:
`can_unlock: true` marks the rows the employer can unlock now. Show an
"Unlock contact" button on those rows and a locked state on the rest.

### `GET /employer/workers?q=&state=&city=&skill=&page=`
Full filter-sheet support:
`experience_min` (0–60), `wage_min` / `wage_max` (**per month**, matched
against the karigar's monthly `expected_wage`), `languages[]` (≤10),
`verified=1` (KYC only), `available=1` (available now),
`sort=best_match|nearest|rating|experience|wage_low`, and
`latitude` + `longitude` (send both) with optional `radius_km` (1–500) for
"distance from site". Distances are measured from that point, else the
employer's own pin, else its city's centre; `sort=nearest` needs a point or it
falls back to relevance. `rejected=1` lists only the karigars this employer
rejected (the "Rejected" tab); without it they are left out.

Every row also carries, for the card line **"1.5 km · Sanganer, Jaipur"**:
- `distance_label`: `"1.5 km"`, `"800 m"`, or `"~4 km"` when the karigar only
  gave a city (their pin is the city's centre, `distance_approx: true`).
  `null` when unknown, or for an approximate distance under 1 km. Show
  `location_label` alone then.
- `distance_km` (number), `area` (`"Sanganer"` or `null`), `location_label`
  (`"Sanganer, Jaipur"` / `"Jaipur"`).
- `unlocked_by_count`: how many **other** employers unlocked this karigar.
  Show "Unlocked by 3 other HRs" when > 0.
- `rejected`: this employer rejected the karigar (only true in the Rejected tab).
```json
{
  "workers": { "data": [ { "id", "user_id", "name", "avatar_url", "bio",
      "skills": [...], "city", "state", "experience_years", "expected_wage",
      "wage_type", "available", "verified", "rating",
      "distance_km": 1.5, "distance_label": "1.5 km", "distance_approx": false,
      "area": "Sanganer", "location_label": "Sanganer, Jaipur",
      "unlocked_by_count": 3, "rejected": false,
      "phone", "locked", "contact_unlocked", "can_unlock" } ],
    "links": {...}, "meta": {...} },
  "filters": { "q": null, ... },
  "access": { "quota": 25, "accessible": 6, "total": 6, "has_plan": true },
  "unlocks": { ...UnlockSummary },      // unlocks left for the counter
  "database": { ...DatabaseCard },      // plan banner / "Buy Database" button
  "contact_counts": { "database_total": 4, "applicants_total": 3 },  // tab badges, see §7b
  "rejected_count": 2                   // "Rejected (2)" tab
}
```
`phone` is `null` and `locked: true` until the karigar is unlocked, and again
once the Worker Database access ends. `access.has_plan` is true while a job
plan or a database plan opens the database (`quota` > 0).

### `GET /employer/workers/{worker}`
`{worker}` is a **worker profile id**: the `id` on a database/matches card, or
`worker.profile_id` on an applicant (never the applicant's `worker.id`, which is
a user id). Contact is revealed while the employer may
see it: an applicant the employer can see on its applicants screen (no unlock
needed), or a karigar unlocked from the database while Worker Database access
lasts. `can_unlock` is false for an applicant, and for a karigar
unlocked before whose number is hidden now; renewing brings it back without a
new unlock.
```json
{
  "worker": { "id", "user_id", "name", "avatar_url", "bio", "skills": [...],
    "spoken_languages": [...], "city", "state", "experience_years", "education",
    "expected_wage", "wage_type", "available", "verified",
    "distance_km", "distance_label", "distance_approx", "area", "location_label",
    "unlocked_by_count": 3, "rejected": false,
    "phone": null, "email": null, "contact_unlocked": false, "can_unlock": true },
  "rating": { "average": 4.8, "count": 23 },
  "reviews": [ { ...ReviewResource } ]        // latest 10
}
```

### `POST /employer/workers/{worker}/unlock`
Reveal a directory karigar's number, spending one database unlock (the database
plan's allowance first, then the job plan's). A karigar already unlocked, or one
who applied to the employer's job, costs nothing. After an unlock the employer can also open a chat with the karigar.
```json
// 200
{ "message": "Contact unlocked.",
  "worker": { "id", "user_id", "phone": "9876543210", "email", "contact_unlocked": true },
  "unlocks": { ...UnlockSummary } }
// 422 — no active plan / database quota → open the database plans
{ "message": "Subscribe to a plan to unlock karigar contacts.", "code": "no_plan" }
// 422 — nothing left → offer a bigger database plan
{ "message": "You have reached your plan's contact unlock limit.",
  "code": "unlock_limit_reached", "unlocks": {...} }
```

### `POST /employer/workers/{worker}/reject`
"Not interested", **without** unlocking: free, no unlock is spent and the number
stays hidden. The karigar leaves this employer's searches and job matches (so
the next karigar moves up into the plan's reach) and shows under the Rejected
tab (`GET /employer/workers?rejected=1`). A team member rejects for the account.
```json
// 200
{ "message": "Karigar rejected. They won't show in your search any more.",
  "worker": { "id": 2414, "user_id": 2443, "rejected": true },
  "rejected_count": 3 }
```
Remove the card from the list straight away.

### `DELETE /employer/workers/{worker}/reject`
Undo: back into the searches. Same answer with `"rejected": false`.

---

## 7b. My contacts 🔒
The karigars whose numbers the employer holds, as two lists (two tabs next to
Find Workers): **Database contacts** (unlocked from Find Workers with the plan)
and **Applicant contacts** (applicants to the employer's own jobs whose contact
is unlocked). Every row carries the number, so the list is also the employer's
phone book. 20 per page; the paginator is Laravel's plain one (`data`,
`current_page`, `last_page`, `total`, `next_page_url`, ...).

Both take `q` (name or phone, partial), `skill` (a whole skill, any case),
`state`, `city`, `sort=recent|oldest|name` and `page`. `filters` echoes what was
applied and is always an object (`{}` when empty).

**Row** (both lists):
```json
{ "worker_id": 88, "profile_id": 41, "name": "Meena Devi", "avatar_url": "https://…",
  "phone": "9876543210", "email": "meena@…", "city": "Jaipur", "state": "Rajasthan",
  "skills": ["Weaving", "Dyeing"], "experience_years": 6,
  "expected_wage": "20800.00", "wage_type": "monthly" }
```
Database rows add `unlocked_at` (ISO) and `unlocked_by` (team member's name).
Applicant rows add `application_id`, `job: { id, title }`, `stage`
(`pending|shortlisted|interview|hired|rejected`, as on the applicants screen)
and `applied_at`. `profile_id` opens `GET /employer/workers/{worker}`.

**`usage`** (both lists): the plan banner and the tab badges.
```json
{ "plan": "Pro", "database_plan": "Database Basic",
  "limit": 180, "used": 12, "remaining": 168, "purchased": 50,
  "resets_at": "2026-10-02T07:14:09+00:00",
  "pools": {
    "job": { "plan": "Pro", "limit": 150, "used": 10, "remaining": 140, "resets_at": "…" },
    "database": { "plan": "Database Basic", "limit": 30, "used": 2, "remaining": 28, "resets_at": "…" }
  },
  "used_database": 8, "used_applicants": 0,
  "has_database_access": true, "has_job_plan": true, "job_plan_lapsed": false,
  "database_total": 23, "applicants_total": 17,
  "database_hidden": 0, "applicants_hidden": 0 }
```
`pools` has one entry per plan held, each renewing on its own cycle; the top
`limit` / `used` / `remaining` add them up (`remaining: null` = a plan does not
meter unlocks). `plan` is the job plan, `database_plan` the database plan, both
`null` when not held. `used_applicants` is always 0 for new unlocks now
(applicants need none); hide it. The applicants list holds every applicant the
applicants screen shows. The lists hold only what the employer can see now: when
the database access or the job plan ends, `database_hidden` /
`applicants_hidden` say how many are out of sight until it renews (karigars the
employer shortlisted or hired stay).

### `GET /employer/contacts/database`
Extra filter: `period=all|cycle` (`cycle` = unlocked this billing cycle).
```json
{ "contacts": { "data": [ { ...Row, "unlocked_at", "unlocked_by" } ], "total": 23, ... },
  "filters": { "skill": "Weaving" },
  "usage": { ... } }
```

### `GET /employer/contacts/applicants`
Extra filters: `job` (one of the employer's job ids) and
`stage=all|pending|shortlisted|interview|hired|rejected`. `jobs` lists the
employer's jobs for the job picker.
```json
{ "contacts": { "data": [ { ...Row, "application_id", "job": { "id", "title" },
                            "stage", "applied_at" } ], "total": 17, ... },
  "filters": { "stage": "hired" },
  "usage": { ... },
  "jobs": [ { "id": 153, "title": "Handloom weaver" } ] }
```
An unknown `stage` or `sort` is a `422`.

---

## 8. Business verification (KYC) 🔒
**Full spec: [`employer-app-verification.md`](employer-app-verification.md)** — business
type, company details, documents per type, the "I don't have this document"
alternate, and the rule that **an unverified employer cannot publish a job**
(`422`, `code: "verification_required"`; drafts still save).

**Both routes `404` while `features.verification_enabled` is `false`** — that is
the admin switch, not an error; hide the screens instead of showing "not found".

- `GET /employer/kyc` → `{ business, gstin, required_documents, kyc, verification, digilocker, auto_verification_enabled }`
- `POST /employer/kyc` (multipart) → `business_type`, `legal_name`,
  `registered_address` + per document either `{number}` + `{doc}_doc` (photo
  **required** since 2026-11-18, except an Aadhaar verified through DigiLocker,
  a PAN matching DigiLocker, or a photo already on file), or `{doc}_missing=1`
  + `{doc}_alt_type` / `{doc}_alt_number` (**required**) / `{doc}_alt_doc`. No
  reason is asked (`{doc}_reason` is optional and ignored if empty).
  `GET /reference` → `verification.photo_required` /
  `alternate_number_required` say this per role.
- **Individual** (`business_type: individual`, since 2026-11-20): Aadhaar and a
  **residence proof**, no PAN. The residence proof has no number:
  `address_proof_type` (one of `verification.documents[key=address_proof].proof_types`:
  aadhaar, electricity_bill, water_bill, gas_bill, rent_agreement, voter_id,
  passport, ration_card, bank_passbook) + `address_proof_doc` (photo / PDF,
  required unless one is on file). It has no "I don't have this". PAN is now
  one of Aadhaar's alternates (`aadhaar_alt_type: pan`). A person always
  checks the residence proof, so an individual is never verified on the spot.
  See [`app-updates/2026-11-20/employer-signup-individual-skills-residence-proof.md`](app-updates/2026-11-20/employer-signup-individual-skills-residence-proof.md).
- PAN and GSTIN are checked against government records on submit. When every
  document checks out and the names agree, the answer is already
  `kyc.status: "verified"` and `verification.can_post_jobs: true`. An unknown
  PAN/GSTIN, or a GSTIN that is not Active, is `422` on `pan_number` / `gstin`.
- Aadhaar (individual / proprietorship) through DigiLocker:
  GST: `POST /employer/kyc/digilocker/gst` `{ gstin, consent, business_type }`, see
  [the 2026-12-27 note](app-updates/2026-12-27/employer-gst-through-digilocker.md). Aadhaar:
  `POST /employer/kyc/digilocker` → `{ reference, authorization_url, return_url_prefix, expires_in_minutes }`,
  then `GET /employer/kyc/digilocker/{reference}`. Full flow:
  [`kyc-verification-decentro.md`](kyc-verification-decentro.md).

---

## 9. Notifications & push 🔒 (shared with the worker app)

### `GET /notifications` → `{ "notifications": { paginated 20/page }, "unread": 3 }`
Each row: `{ id, type, title, message, application_id, screening_call_id,
job_listing_id, conversation_id, url, read, created_at, created_ago }`. The ids
are the same ones a push carries (`null` when not relevant); route a tap the
same way: `screening_call_id` → View conversation, `conversation_id` → chat,
`job_listing_id` → the job.
### `POST /notifications/{id}/read` → `{ "unread": 2 }`
### `POST /notifications/read-all` → `{ "unread": 0 }`

### `POST /device-tokens`
Register/refresh this device's FCM token — call after login and on every FCM
token rotation.
```json
// body → 200
{ "token": "fcm-token...", "platform": "android" }   // platform: android | ios | web
{ "registered": true }
```
### `DELETE /device-tokens` — body `{ "token": "fcm-token..." }` → `{ "removed": true }`
Call this on logout so the device stops receiving pushes.

---

## 10. Reviews 🔒

### `GET /employer/reviews`
Reviews workers left for this employer account, paginated (15/page).
```json
{
  "data": [ { "id", "rating": 5, "comment": "...", "created_at", "created_ago": "1 month ago",
              "reviewer": { "id", "name" }, "job": { "id", "title" } } ],
  "summary": { "average": 4.6, "count": 18 },
  "links": {...}, "meta": {...}
}
```
A review whose writer has deleted their account stays, with
`"reviewer": { "id": null, "name": "Former user" }`.

### `POST /employer/applicants/{application}/review`
Rate a **hired** worker — the application must be `accepted` (`403` otherwise)
and one review per worker+job (`422` on a repeat).
```json
// body → 201
{ "rating": 5, "comment": "Neat work, finished ahead of time." }
{ "message": "Review submitted.", "review": { ...ReviewResource } }
```

---

## 11. Team members 🔒 (account owner only)
The owner invites staff by mobile number; they log in with their own OTP.
Roles: `manager` (posts & manages jobs) · `recruiter` (works applicants only).
Non-owners get `403` on every route here.

### `GET /employer/team`
→ `{ "members": [ { "id", "name", "phone", "role", "added_ago" } ], "roles": ["manager", "recruiter"] }`

### `POST /employer/team`
```json
// body → 201
{ "name": "Ravi", "phone": "9876500000", "role": "recruiter" }
{ "message": "Team member added — they can log in with their mobile number.",
  "member": { "id", "name", "phone", "role", "added_ago" } }
```
`phone` must be a valid 10-digit Indian mobile. `422` if the number is your own,
belongs to a worker account, already runs or belongs to another team, or already
has its own job posts.

### `PATCH /employer/team/{member}` — body `{ "role": "manager" }` → `{ "message": "Role updated.", "role" }`
### `DELETE /employer/team/{member}` → `{ "message": "Team member removed." }`

---

## 12. Messages 🔒 (chat — shared with the worker app)
Employer ↔ worker threads, scoped to the employer **account** so team members
share one inbox. An employer may only open a thread with a worker who applied to
one of their jobs (unlocking a contact implies an application).

### `GET /conversations`
Paginated 20/page, newest activity first.
```json
{
  "data": [ { "id": 4, "job": { "id", "title" },
      "participant": { "id", "name", "role", "avatar_url" },
      "last_message": { "body", "sent_by_me", "created_ago" },
      "unread": 2, "last_message_at": "..." } ],
  "unread_total": 3, "links": {...}, "meta": {...}
}
```

### `POST /conversations`
Start or re-open a thread. Employers send `worker_id` (worker's user id),
workers send `employer_id`; `job_id` optionally pins the thread to a job and
`body` (≤2000) sends the first message.
→ `201` (new) / `200` (existing) `{ "conversation": { ...ConversationResource } }`
→ `422 { "code": "chat_not_allowed" }` when there is no application between you.

### `GET /conversations/{conversation}`
Latest 30 messages (returned oldest→newest) and marks the thread read.
```json
{ "conversation": {...},
  "messages": [ { "id", "body", "sender_id", "sent_by_me", "read", "created_at", "created_ago" } ],
  "meta": { "current_page": 1, "last_page": 2, "per_page": 30, "total": 34 } }
```

### `POST /conversations/{conversation}/messages` — body `{ "body": "Can you start Monday?" }`
→ `201 { "message": { ...ChatMessageResource } }`, pushes to the other side.

### `POST /conversations/{conversation}/read` → `{ "unread": 0, "unread_total": 1 }`

Non-participants get `403`.

---

## 13. Plans & Worker Database 🔒

**There are no contact credits.** Nothing is bought as credits or top-ups and
jobs are not boosted. Karigar numbers are unlocked only through plans:

- a **database plan** ("Buy Database") opens the Worker Database: it lets the
  employer browse so many karigar contacts (`contact_database_limit`, e.g.
  1,000) and unlock the numbers of some of them each month
  (`contact_unlock_limit`, e.g. 50). Unlocking = the phone number shows.
- a **job plan** posts jobs, unlocks applicants, and also opens part of the
  database.

**DatabaseCard** — the home card that replaced "12 contact credits / Buy".
Show `title`, `subtitle` and a button labelled `cta` as they are; the button
always opens the database plans (`GET /employer/plans`, `type: "database"`).
```json
// no plan that opens the database
{ "active": false, "plan": null, "plan_type": null, "contacts": 0,
  "unlock_limit": 0, "unlocks_used": 0, "unlocks_remaining": 0, "renews_at": null,
  "title": "Worker Database",
  "subtitle": "Buy a database plan to see karigar numbers",
  "cta": "Buy Database" }
// with Database Basic
{ "active": true, "plan": "Database Basic", "plan_type": "database",
  "contacts": 1000, "unlock_limit": 50, "unlocks_used": 12, "unlocks_remaining": 38,
  "renews_at": "2026-11-06T10:00:00+05:30",
  "title": "1,000 karigar contacts",
  "subtitle": "38 of 50 unlocks left · Database Basic",
  "cta": "View plans" }          // "Upgrade" once unlocks_remaining is 0
```
`plan_type: "job"` means no database plan is held and the job plan's own
database access is shown. `unlocks_remaining: null` = the plan does not meter
unlocks.

**UnlockSummary** (dashboard, unlock and plan calls):
```json
{ "unmetered": false, "plan_limit": 75, "plan_remaining": 40, "unlocks_used": 35,
  "unlocks_reset_at": "2026-08-28T10:00:00+05:30", "plan": "Basic",
  "database_plan": { "name": "Database Basic", "limit": 50, "used": 12, "remaining": 38,
                     "renews_at": "2026-10-10T09:00:00+05:30" } | null,
  "directory_quota": 2000 }
```
`plan_limit` / `plan_remaining` / `unlocks_used` add up the job plan and the
database plan. Unlocks are for the Worker Database only and spend the database
plan first, then the job plan. Applicants never use one. **Without any plan
nothing unlocks** (`plan_remaining: 0`).
The allowance renews every billing cycle, like job posts: `unlocks_used` counts
karigars first unlocked in the cycle now running, and `unlocks_reset_at` is when
it next renews (`null` without a subscription). A karigar unlocked once stays
unlocked across cycles and never costs again.
`plan_limit: 0` means the plan does not meter unlocks — then `unmetered` is
`true` and `plan_remaining` is `null`.

### `GET /employer/plans`
```json
{
  "unlocks": { ...UnlockSummary },
  "database": { ...DatabaseCard },
  "plans": [ { "id", "name", "slug", "type", "price", "currency", "interval",
               "features": {...}, "is_current": false, "purchasable": true,
               "already_purchased": false, "can_purchase": true,
               "active_until": null, "purchase_note": null } ],
  "current": { "id", "plan", "status", "starts_at", "ends_at" } | null,          // job plan
  "current_database": { "id", "plan", "status", "starts_at", "ends_at" } | null, // database plan
  "job_plan_lapsed": false,
  "invoices": [ { "id", "invoice_number", "plan", "total", "date", "url" } ],
  "payment": { "configured": true, "key": "rzp_live_xxx", "gst_percent": 18 }
}
```
`purchasable: false` means payments are not configured on the server — hide or
disable the buy buttons. Razorpay plans are created at checkout, so a new plan
is buyable straight away. Show every plan `plans` returns, cheapest first,
using its `feature_list` lines as they are, in two groups by `type`: **job
plans** (post jobs, see applicants, open the database) and **database plans**
(the Worker Database only). "Buy Database" opens this screen on the database
group — the database plans are seeded as Database Basic ₹299 (1,000 contacts,
50 unlocks / month), Database Standard ₹599 (3,000 / 125) and Database Pro ₹999
(10,000 / 300), all before GST and editable in Admin → Plans. An account holds at most one of each at a time, so
`is_current` can be true on two plans. `job_plan_lapsed: true` means the job
plan ran out: its jobs are paused and applicants hidden until it renews — show
a Renew prompt. `invoices` has **one entry per payment**, renewals included
(`cycle`: 1 = first payment, 2+ = renewals), newest first. `invoices[].id` is the
**invoice** id. `invoices[].url` is the token-auth JSON endpoint below;
`invoices[].web_url` is the printable web page, for "open in browser" / share.
`billing_email` is where the invoice emails go: `null` means the employer has
no real email (phone-OTP sign-up) and gets no invoice email until they add one.
Ask for it at checkout (`email` on subscribe) or on the profile.

`can_purchase: false` disables the Buy button: the plan is already running
(`already_purchased: true`, show `purchase_note` / `active_until`) or payments
are not configured. Other plans stay buyable (upgrade, or a database plan next
to a job plan).

### `GET /employer/orders`
Order history: every plan checkout, paid or not, newest first, each with its
payments (first payment + renewals) and their tax invoices.
```json
{ "orders": [ { "id", "order_number": "ORD-00030", "plan", "plan_type", "interval",
    "ordered_at", "ordered_label", "amount", "discount", "coupon",
    "payment_status": "paid|pending|not_completed|renewal_failed", "payment_label",
    "plan_status": "active|expired|cancelled|completed|none", "plan_label",
    "starts_at", "ends_at", "period_label", "total_paid",
    "payments": [ { "invoice_id", "invoice_number", "cycle", "renewal", "amount",
                    "paid_at", "paid_label", "period_label",
                    "invoice_url", "pdf_url", "web_url", "web_pdf_url" } ] } ] }
```
`not_completed` = checkout opened 30+ minutes ago and never paid; `pending` =
opened in the last 30 minutes. `pdf_url` downloads the invoice PDF with the
Bearer token. See `docs/app-updates/2026-10-07/employer-app-orders.md`.

### `GET /employer/invoices/{invoice}` · `GET /employer/invoices/{invoice}/pdf`
The tax invoice as data, so the app lays it out natively (and can print or share
from there) instead of opening a session-authenticated web page.
```json
{
  "invoice": { "number": "KRG/26-27/00001", "date": "28 Jul 2026", "cycle": 1,
               "plan": { "name": "Starter", "interval": "monthly", "price": 399 },
               "coupon_code": "FIRST20", "discount": 100, "subtotal": 399,
               "gst_percent": 18, "gst_amount": 71.82, "total": 470.82,
               "period": { "from": "28 Jul 2026", "to": "28 Aug 2026" },
               "payment_ref": "sub_xxx" },
  "seller": { "name", "address", "gstin", "email" },
  "buyer": { "name", "address", "gstin", "email", "phone" }
}
```
`{invoice}` is the id from `invoices[]` (an invoice id, no longer a
subscription id). Numbers run `KRG/YY-YY/00001` per financial year; invoices
issued before 7 Oct 2026 keep their old `KRG-2026-000NN` numbers. `403` for
another account's invoice. Team members read the **owner's** invoices, matching
the rest of billing.

### `POST /employer/plans/{plan}/subscribe`
**Owner only** (`403` for team members). Creates the Razorpay subscription; the
app then opens Razorpay checkout with `razorpay_subscription_id` + `razorpay_key`.
```json
// body (all optional) → 201
{ "coupon": "FIRST20", "email": "accounts@firm.in" }
{ "subscription_id": 12, "razorpay_subscription_id": "sub_xxx", "razorpay_key": "rzp_...",
  "plan": { "id", "name", "price" },
  "amounts": { "discount": 100, "subtotal": 399, "gst_percent": 18, "gst": 71.82, "total": 470.82 } }
```
`email` is where the GST invoice goes; it becomes the account's email (the same
one `PUT /employer/profile` edits). Send it when `billing_email` is `null`.
`422` when payments are unconfigured, the plan has no Razorpay plan id, the
coupon is invalid/expired, or the email is taken by another account (the message
says which).
`422 { "code": "already_subscribed" }` when this exact plan is already running
(the message says till when).
`422 { "code": "verification_required" }` for a database plan while an admin wants the
business verified before it opens numbers (off by default): show `message` and lead
to KYC. No payment is started.

### `POST /employer/plans/callback`
Verify the checkout signature and activate — issues the tax invoice and records
the coupon redemption.
```json
// body → 200
{ "razorpay_payment_id": "pay_x", "razorpay_subscription_id": "sub_x", "razorpay_signature": "..." }
{ "message": "Subscription activated!", "unlocks": { ...UnlockSummary }, "database": { ...DatabaseCard } }
```
`422 { "message": "Payment verification failed." }` on a bad signature.

---

## 14. Settings 🔒 (shared with the worker app)

### `GET /preferences`
→ `{ "preferences": { "theme": "system", "applicant_alerts": true, "job_alerts": true, "message_alerts": true } }`
### `PUT|PATCH /preferences` — any subset of the same keys (`theme` in `system|light|dark`)
→ `{ "message": "Preferences saved.", "preferences": {...} }`

### `GET /auth/sessions`
Signed-in devices (Sanctum tokens) for "Login & security".
→ `{ "sessions": [ { "id", "device", "current", "last_used_ago", "last_used_at", "created_at" } ] }`
### `DELETE /auth/sessions/{token}` → `{ "message": "Device signed out." }` (`404` if not yours)

---

## 15. Terms & Privacy and Help & Support (public)

Both settings rows, and neither needs a token — the OTP screen links to the
legal documents before an account exists, and someone who cannot sign in still
needs help.

### `GET /app/update?app=worker|employer&platform=android|ios&version=1.3.5`
Launch check, public. → `{ "app", "platform", "installed_version", "latest_version", "min_version",
"update_available", "force_update", "store_url", "message" }`. `force_update` means the installed
version is below the admin's minimum: block the app until updated. Versions are set in
Admin → Settings → Mobile apps; unset values come back `null`, except `store_url` on Android, which falls
back to the app's own Play Store page. Send the version of the installed build, not a fixed one. `422` for
an unknown app/platform.

### `GET /app/maintenance?app=employer`
Launch check, public. → `{ "app": "employer", "maintenance": bool, "message": string|null, "until": ISO 8601|null }`.
`app` is required (`422` without it). Each app has its own switch: the employer app can be in maintenance
while the other keeps working. While on, **every other endpoint returns `503`** with that body plus
`"code": "maintenance"`, except `/app/*`, `/legal`, `/legal/{document}` and `/support`.
**Send `X-App: employer` on every API call** so the server knows which app is calling (it falls back to
the `role` sent to `/auth/otp/verify`, then the signed-in user's account).

### `GET /legal`
The two documents without their bodies, for the settings row.
```json
{ "documents": [
  { "key": "terms", "title": "Terms of use", "summary": "The rules for using…",
    "updated_at": "2026-09-03", "updated_label": "3 September 2026", "web_url": null },
  { "key": "privacy", "title": "Privacy policy", "summary": "What we hold about you…",
    "updated_at": "2026-08-12", "updated_label": "12 August 2026",
    "web_url": "https://superkarigar.com/privacy" }
] }
```
`web_url` is the same text as a web page, for an "open in browser" link — it is
**`null` for the terms** (no web page yet), so handle null rather than assuming
a URL. `updated_label` is pre-formatted; `updated_at` is there for comparing.

### `GET /legal/{document}` — `document` is `terms` or `privacy`
The full document, as sections of blocks the app renders in its own type.
```json
{ "document": {
  "key": "privacy", "title": "Privacy policy",
  "updated_at": "2026-08-12", "updated_label": "12 August 2026",
  "summary": "…", "intro": "Super Karigar connects skilled karigars with…",
  "web_url": "https://superkarigar.com/privacy",
  "sections": [
    { "id": "what-we-collect", "title": "What we collect", "blocks": [
      { "type": "heading", "text": "Everyone" },
      { "type": "list", "items": ["Your mobile number…", "Your name…"] },
      { "type": "paragraph", "text": "We use your information to…" }
    ] }
  ]
} }
```
**There are exactly three block types** — `paragraph` and `heading` carry
`text`, `list` carries `items`. Nothing else will ever appear, so a client only
needs three renderers. `heading` is a sub-heading *inside* a section: render it
smaller than the section title and keep it out of any contents rail (build that
from `sections[].title` / `sections[].id`).

`404` for any other document key. The privacy policy's identity-document
section **disappears** when an admin switches verification off, so build the
screen from what you get rather than from a fixed list of sections.

Content is English only for now.

### `GET /support?audience=worker|employer`
```json
{ "channels": { "email": "support@superkarigar.com", "whatsapp": "919000000000",
                "phone": "…", "hours": "Monday to Saturday, 10 AM to 7 PM IST" },
  "faqs": [ { "id": "otp-not-received", "audience": "all",
              "question": "I did not get my OTP.", "answer": "The code takes a few seconds…" } ] }
```
- **A channel that is not configured is left out entirely** — don't render a row
  for a missing key. `whatsapp` is digits with the country code and no `+`, so
  the app builds its own `wa.me` link.
- Pass `audience` to get the entries for your app plus the shared ones; omit it
  and you get all of them. `audience` on each row is `worker | employer | all`.
  Anything else → `422`.
- `id` is stable — safe to deep-link to one answer.

---

## Endpoint index

| Method | Path | Section |
| --- | --- | --- |
| POST | `/auth/otp/send` · `/auth/otp/verify` | 1 |
| GET/POST | `/auth/me` · `/auth/logout` · `/locale` · `GET /account/deletion` · `DELETE /account` | 1 |
| GET | `/reference` · `/reference/cities` · `/reference/cities/search` · `/reference/job-categories` | 2 |
| GET | `/employer/dashboard` | 3 |
| GET/PUT/PATCH/POST | `/employer/profile` · `/employer/profile/logo` | 4 |
| GET/POST/PATCH/DELETE | `/employer/jobs`, `/employer/jobs/{job}`, `/close`, `/matches`, `/invite`, `/employer/jobs/suggest-description` | 5 |
| GET/PATCH/POST/DELETE | `/employer/jobs/{job}/applicants`, `/employer/shortlisted`, `/employer/applicants/{application}` (+ `/status`, `/shortlist`, `/unlock`, `/interview`, `/resume`), `/employer/jobs/{job}/rescore` | 6 |
| GET/POST | `/employer/applicants/{application}/screening-calls` · `/employer/screening-calls/{call}/confirm` | 6b |
| GET/PUT | `/employer/ai-call-settings` | 6b |
| GET/POST | `/employer/ai-credits` (+ `/ledger`, `/packs/{pack}/checkout`, `/callback`) | 6c |
| GET | `/employer/workers` · `/employer/workers/{worker}` | 7 |
| GET/POST | `/employer/kyc` | 8 |
| GET/POST | `/notifications` (+ `/{id}/read`, `/read-all`) · `/device-tokens` | 9 |
| GET/POST | `/employer/reviews` · `/employer/applicants/{application}/review` | 10 |
| GET/POST/PATCH/DELETE | `/employer/team` · `/employer/team/{member}` | 11 |
| GET/POST | `/conversations` (+ `/{id}`, `/messages`, `/read`) | 12 |
| GET/POST | `/employer/plans` (+ `/{plan}/subscribe`, `/callback`) · `/employer/orders` · `/employer/invoices/{invoice}` | 13 |
| GET/PUT/PATCH/DELETE | `/preferences` · `/auth/sessions` (+ `/{token}`) | 14 |
| GET | `/legal` · `/legal/{document}` · `/support` (all public) | 15 |

Postman collection: `docs/karigar-employer-app.postman_collection.json`.

---

## Not included (no backend yet)
- **Job "Share" link** — no dedicated endpoint; use `job.share_url` from
  EmployerJobResource (the public web job page).
- **Escrow / worker payouts** — a separate payment surface, unrelated to the
  employer app screens.

---

## Deploy notes

1. `php artisan migrate` — employer-profile wizard fields + `credit_balance`,
   job `experience_min` / `views_count` / boost columns, application offer +
   interview + AI-score columns, worker `resume_*` columns, and the
   `conversations`, `chat_messages`, `job_invites`, `credit_purchases` tables.
2. **Typesense** — the worker collection carries `spoken_languages`, `available`,
   `verified`, `rating`, `location`, and jobs carry `boosted`. Recreate the
   collections after deploying so the filters/sorts work:
   ```
   php artisan scout:delete-index "App\Models\WorkerProfile"
   php artisan scout:import "App\Models\WorkerProfile"
   php artisan scout:delete-index "App\Models\JobListing"
   php artisan scout:import "App\Models\JobListing"
   ```
3. GST and invoice details live in `config/billing.php`; plan prices and
   limits in Admin → Plans. Credit packs and boosts are gone.
4. A queue worker must be running: AI scoring (`ScoreApplication`), push
   notifications and emails are all queued.
