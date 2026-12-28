# Super Karigar — Worker App API (v1)

Token-based JSON API for the worker mobile app. Auth is via **Laravel Sanctum**
personal access tokens (issued after mobile-OTP verification). The web app keeps
using Inertia/Fortify sessions — this API is additive and independent.

- **Base URL:** `https://<host>/api/v1`
- **Auth header:** `Authorization: Bearer <token>`
- **Content type:** `application/json` (file uploads use `multipart/form-data`)
- **Always send:** `Accept: application/json`

Validation errors return `422` with `{ "message": ..., "errors": { field: [msg] } }`.
A whole request of 70 MB or more gets `413` with a `message`; a file over its own limit is a `422`.
Auth failures return `401`; role/permission failures `403`.

---

## 1. Auth (public)

### `POST /auth/otp/send`
Send/resend a 4-digit OTP (MSG91). In dev (no MSG91 keys) the OTP is written to
`storage/logs`.
```json
// body
{ "phone": "9876543210" }
// 200
{ "message": "OTP sent successfully", "cooldown": 30 }
```
Rate limited: 3/min per phone+IP (plus route throttle 6/min).

### `POST /auth/otp/verify`
Verify OTP → issue a token. Registers the account on first login.
```json
// body
{ "phone": "9876543210", "otp": "4821", "role": "worker", "device_name": "Pixel 8" }
// 200
{
  "token": "12|xxxxxxxx...",
  "is_new": true,
  "needs_registration": true,     // open the signup wizard: a new account, or one that has no state, city or skills yet
  "user": { "id": 5, "name": "Worker 3210", "phone": "9876543210", "role": "worker", "locale": "en", "avatar_url": null, "rating": { "average": 0, "count": 0 } }
}
```

`422` on `otp`, ready to show as it is. It comes in the language of the
`X-Locale` header (without it: Hindi in this app):
- wrong code, or a code older than 15 minutes (Resend sends the **same** code
  again until then, so a late first SMS still works);
- too many tries: 8 different wrong codes lock the number for a while. The same
  wrong code sent again counts once. Empty the boxes after a wrong code;
- the number has an employer account: it is sent to its own app.

### `POST /auth/logout` 🔒
Revoke the current token. → `{ "message": "Logged out." }`

### `GET /auth/me` 🔒
```json
{ "user": { ...UserResource }, "unread_notifications": 2 }
```

### `GET /account/deletion` 🔒
What deleting the account would take with it, for the confirm sheet.
```json
{ "role": "worker", "can_delete": true, "blocked_reason": null, "blocked_message": null,
  "team_member": false, "plans": [], "ai_credits": null, "jobs": null, "team_members": null,
  "applications": 3, "invoices_kept": 0,
  "warnings": [ "Your 3 job applications are deleted.", "Your profile, messages and documents are deleted, and you are signed out everywhere. This cannot be undone." ] }
```
`can_delete: false` → show `blocked_message` (`blocked_reason: test_account`
for the shared test numbers) and hide the Delete button.

### `DELETE /account` 🔒
Permanently delete the account (workers have no password, so a confirmation flag
is required). Revokes all tokens. Send `?confirm=1` instead of the body if your
HTTP client drops DELETE bodies.
```json
// body
{ "confirm": true }
// 200
{ "message": "Your account has been deleted." }
// 403: one of the shared test numbers
{ "code": "test_account", "message": "This is a shared test account, so it cannot be deleted. …" }
```

---

## 2. Reference data (public)
For registration dropdowns/chips and job filters. Cache on first launch.

### `GET /reference`
```json
{
  "states": ["Andhra Pradesh", ...],
  "skills": ["Bunai / Knitting", "Weaving", "Kadhai / Embroidery", ...],   // the 14 craft categories
  "spoken_languages": ["Hindi", "English", "Tamil", ...],
  "education_levels": ["Below 10th", "10th Pass", "12th Pass", "ITI / Diploma", "Graduate", "Post Graduate"],
  "wage_types": ["monthly"],                 // wages are monthly only
  "app_languages": [{ "code": "en", "native": "English", "english": "English" }, ...],
  "job_categories": ["Bunai / Knitting", "Weaving", ...]
}
```
`skills` and `job_categories` are the same list: every active craft category, in
display order. The sign-up skills step shows all of them, so a karigar's skills
match the categories jobs are posted under (the job feed matches on them).

### `GET /reference/cities?state=Tamil%20Nadu`
`{ "cities": ["Chennai", "Coimbatore", ...] }`

### `GET /reference/job-categories`
`{ "job_categories": [...] }`

---

## 3. Registration & Profile 🔒 (worker)

The signup wizard (location → spoken languages → education → skills → optional KYC)
is just repeated calls to **`PATCH /worker/profile`** with whatever fields the step
collected, then optionally `POST /kyc`.

### `GET /worker/profile`
→ `{ "data": WorkerProfileResource }` (see below), including `completion` (0–100).
Like `GET /jobs/{job}`, this endpoint wraps its resource in `data`; endpoints that
return a named key inside a plain object (`dashboard.profile`, …) do not.

### `PUT|PATCH /worker/profile`
Any subset of these fields (JSON):
```json
{
  "name": "Rakesh Kumar",
  "email": "rakesh@example.com",          // real email for job/application updates; must be unique
  "gender": "male",                       // male | female | other
  "skills": ["Plumbing", "Tiling"],
  "experience_years": 6,
  "education": "12th Pass",               // must be one of education_levels
  "spoken_languages": ["Hindi", "Tamil"],
  "bio": "6 years experience...",
  "expected_wage": 18000,                 // per month
  "wage_type": "monthly",                 // monthly only; a daily/hourly figure is converted
  "city": "Chennai",
  "state": "Tamil Nadu",
  "area": "T. Nagar",                     // locality, ≤120 chars
  "latitude": 13.0418,
  "longitude": 80.2341,
  "location_source": "gps",               // where latitude/longitude came from: gps | area | city
  "travel_radius_km": 15,
  "available": true,
  "payout_upi": "rakesh@okhdfcbank"
}
```
→ `{ "data": WorkerProfileResource }` with the updated profile (now with `area`
and `location_source`).

**Where the karigar is.** Employers see "2.3 km · T. Nagar, Chennai" on the
karigar's card, so the server keeps `area` and the pin in step:
- **Phone position** ("Use my location"): send `latitude` + `longitude` (with
  `location_source: "gps"` or none). The server names the area from the map.
- **Place picked from `GET /places`**: send its `latitude`, `longitude` and
  `area` (`location_source: "area"`).
- **Area typed alone**: send `area`; the server finds it and moves the pin.
- **City changed alone**: the pin moves to the city's centre and the old area
  is dropped. Employers then see an approximate "~4 km".
Send `latitude`/`longitude` only when the karigar sets their location, not on
every save, or the area is re-read from wherever the phone happens to be.

### `POST /worker/profile/avatar` (multipart)
Field `avatar` (image, ≤2 MB). → `{ "avatar_url": "https://.../storage/avatars/x.jpg" }`

### `PATCH /worker/availability`
`{ "available": false }` → `{ "available": false }`

While `available` is `false` the karigar is left alone: no job alerts, no
invites, no push and no email. `GET /jobs` comes back empty with
`"unavailable": true` and the dashboard's `latest_jobs` is empty. Updates on
their own applications still land in `GET /notifications`. See
`docs/app-worker-unavailable.md`.

### Resume

The AI matcher reads the worker's resume when scoring a new application, so an
uploaded resume directly changes the match score the employer sees.

#### `GET /worker/resume`
→ `{ "resume": null }` when none is uploaded, otherwise:
```json
{ "resume": { "name": "suresh-plumber.pdf", "uploaded_at": "2026-07-30T05:20:11+00:00",
              "uploaded_ago": "2 minutes ago", "characters": 1660, "max_characters": 8000 } }
```
`characters` is how much text was extracted — useful for reassuring the worker
their file was actually read.

#### `POST /worker/resume` (multipart)
Field `resume` — **PDF only**, ≤4 MB. Replaces any existing resume.
→ `201 { "message": "Resume uploaded — …", "resume": { … } }`

→ `422` when the file is not a PDF, is over 4 MB, or has no text layer (a scan or
photo saved as PDF): `{ "message": "We could not read any text in that PDF…" }`.
Tell the worker to upload a text PDF rather than a photo.

#### `DELETE /worker/resume`
→ `{ "message": "Resume removed.", "resume": null }` — drops the file and the
extracted text, so later applications are scored on the profile alone.

The PDF is stored on the private disk (same as KYC documents) and is never
publicly reachable. Only an employer the worker has applied to can fetch it.

`resume.source` is `"upload"` for an uploaded PDF and `"ai"` for one made in
the AI resume builder below.

#### `GET /worker/resume/file`
The resume PDF itself (`application/pdf`, uploaded or built). `404` when there
is none.

### AI resume builder

The karigar fills a form, the AI writes a resume from it (`en` or `hi`, Hindi
in Devanagari), the karigar edits it, and saving makes it their resume PDF,
replacing any upload. The AI only rewrites wording: name, phone, email, place,
employers, dates and languages are copied from the form. With no AI key, or
when the provider fails, the draft is a plain resume built from the answers
(still `200`). Screens and field list: `docs/app-updates/2026-10-13/worker-app.md`.

#### `GET /worker/resume/builder`
```json
{ "form": { "language": "en", "name": "Sunita Devi", "phone": "9876500011", "email": null,
            "city": "Lucknow", "state": "Uttar Pradesh", "trade": null, "experience_years": 12,
            "skills": ["Chikankari"], "tools": null, "work": [], "education": "8th pass",
            "training": null, "languages": ["Hindi"], "about": null, "achievements": null,
            "expected_wage": 18000, "relocate": false },
  "saved": null, "resume": null, "languages": ["en", "hi"], "limits": { "jobs": 5, "skills": 20 } }
```
`form` is the last answers sent to the builder, or else filled from the
profile. `saved` is the resume last saved from the builder (draft shape).

#### `POST /worker/resume/builder/draft` (JSON, throttled 10/min)
Body: the `form` fields. Required: `language`, `name`, `trade`; each
`work[].role`. → `{ "resume": { language, name, phone, email, location,
expected_wage, headline, summary, skills[], experience[{role, employer, place,
period, points[]}], education[], languages[], extras[] } }`. Takes 8–15 s.
The answers are remembered for the next `GET`.

Design fields (in the form, the draft, the preview and the save):
`template` `modern|classic|bold`, `accent` one of `#bf3a16 #1e3a5f #4f6b4a
#6b2d5c`, `show_photo` bool. `GET /worker/resume/builder` also returns
`templates`, `accents`, `photo_url` and `verified` (a verified karigar's PDF
carries a "Verified on Super Karigar" badge).

#### `POST /worker/resume/builder/preview` (JSON, throttled 60/min)
Same body as the save below → `200 application/pdf`, the resume as it would
be saved, **nothing stored**. For a live preview and the design picker.

#### `POST /worker/resume/builder` (JSON)
Body: the `form` fields **plus** `resume: { headline, summary, skills[],
experience[{role, employer, place, period, points[]}], education[],
languages[], extras[] }` (as edited). Contact fields inside `resume` are ignored.
→ `201 { "message", "resume": { …, "source": "ai" }, "saved": { … } }`

**WorkerProfileResource**
```json
{
  "id": 3, "name": "Rakesh Kumar", "email": "rakesh@example.com", "phone": "9876543210", "gender": "male",
  "skills": ["Plumbing"], "experience_years": 6, "education": "12th Pass",
  "spoken_languages": ["Hindi","Tamil"], "bio": "...", "expected_wage": "18000.00",
  "wage_type": "monthly", "city": "Chennai", "state": "Tamil Nadu",
  "latitude": 13.0827, "longitude": 80.2707, "travel_radius_km": 15,
  "available": true, "payout_upi": "rakesh@okhdfcbank",
  "avatar_url": null, "completion": 70
}
```

---

## 4. Jobs 🔒 (worker)

### `GET /jobs`
Paginated (15/page). Two modes, and nothing at all while the karigar is not
available for work (`"unavailable": true`, empty `data`).

The feed's "nearest first" point can be a place the karigar picked instead of
the phone's position: see `/worker/feed-location` and `/places` in
`docs/worker-app-feed-location.md`. Changing it (`PUT` / `DELETE
/worker/feed-location`) sends this same response back in `jobs`, so the app
needs no `GET /jobs` after a change.

**The karigar's feed** (no `q`, `state`, `city`, `category` or `skill`): jobs in
the karigar's own categories — a job whose category, or one of whose skills, is
one of the profile's `skills` — **nearest first**. Send the phone's current
position as `lat` + `lng` every time the list opens. Without it the saved
profile position is used, then the profile's city (same city, then same state).
Jobs with no map pin come after the pinned ones. Optional: `radius` (km) keeps
to that distance; `all=1` drops the category filter. A karigar with no skills
sees every job. Paused jobs (employer's plan ran out) never appear.
```json
{ "data": [ { ...JobResource, "distance_km": 3.4 } ],
  "feed": { "type": "for_you", "categories": ["Weaving"], "location": "current" },
  "links": {...}, "meta": {...} }
```
`feed.location`: `current` (from `lat`/`lng`) | `profile` | `city` | `none`.
`feed.categories` empty: not filtered by category.

`wage_min` / `wage_max` (rupees a month, optional) narrow the feed and the search to jobs whose salary
range meets them; a job with no salary is left out.

**Search** (any of `q`, `state`, `city`, `category`, `skill`): the full
Typesense search across every job, as before; `lat`/`lng`/`radius` filter by
distance there. No `feed` block, and `distance_km` is `null`.

**JobResource:** `id, title, category, skills, city, state, location_label,
wage_min, wage_max, wage_type, wage_label ("₹20,800 – ₹26,000 / monthly"),
work_mode (on_site | remote | both), work_mode_label ("Work from home"),
incentive_label ("Up to ₹2,000 a month · Per-piece rate" | null), urgent (bool),
vacancies, experience_label, created_at, created_ago, expires_at, distance_km,
employer{id, name, verified}`. Wages are **monthly**. Show a "Work from home"
chip on the card when `work_mode` is `remote` or `both`, the bonus as a line
under the wage ("+ Bonus up to ₹2,000 a month · Per-piece rate") when
`incentive_label` is set, and an "Urgent hiring" tag when `urgent` is true.
(`job_type` / `job_type_label` and the "Part time" chip are gone since
2026-11-22.) `employer.verified` is
true for a business the admin verified (false while verification is switched
off): show a ✔ Verified tag next to the name.

### `GET /jobs/{job}`
Full detail + the worker's context.
```json
{
  "data": { ...JobDetailResource, "contact_phone": "98..." /* only if callable */ },
  // data.employer: { "id", "name", "verified" }
  // data also: "experience_min", "experience_max", "experience_label" ("2–5 yrs"),
  // "shift_start", "shift_end", "shift_hours_label" ("9:00 AM – 6:00 PM"),
  // "work_mode" (on_site | remote | both) + "work_mode_label" ("At workplace / Site" | "Work from home" | "Both (Site & Home)"),
  // "interview_mode" (on_site | remote | both; follows work_mode since 2026-11-22) + "interview_mode_label" ("Interview on phone / video"), and on
  // a call job "contact_name" / "contact_designation" (who picks up) with "contact_phone"
  // 2026-11-19 (redone 2026-11-22), each with a ready label, null / [] when the job does not say
  // (job_type and education are gone; show the bonus under the pay, not with the requirements):
  // "english" (basic | good | fluent) + "english_label" ("Basic"), "age_min" / "age_max" + "age_label" ("18–40 yrs"),
  // "languages" (may include the employer's own, e.g. "Marwari"),
  // "assets" + "asset_labels" (["Aadhaar card", "Sewing machine"]: usual items by name, the employer's own as written),
  // "reach" + "reach_km" (nearby) / "reach_city" + "reach_state" (city) + "reach_label"
  // ("Karigars within 15 km" | "Karigars from anywhere in Kanpur"), "relocation_allowed",
  // "incentive_max" / "incentive_type" + "incentive_label" ("Up to ₹2,000 a month · Per-piece rate"),
  // "worker_fee_purpose" + "worker_fee_purpose_label" ("Uniform / T-shirt / bag"),
  // "work_days" + "work_days_label" ("Mon–Sat"), "interview_days" + "interview_days_label",
  // "interview_start" / "interview_end" + "interview_hours_label" ("11:00 AM – 4:00 PM"),
  // "interview_address" (null = the job address), "hiring_urgency" + "hiring_urgency_label",
  // "other_requirements", "experience_level" (any | fresher | experienced)
  "meta": {
    "employer_rating": { "average": 4.7, "count": 12 },
    "application": { "status": "pending", "status_label": "Pending", "created_ago": "2 hours ago" },
    "is_saved": false,
    "is_open": true,
    "can_apply": true
  }
}
```
**A job stops showing once it stops hiring:** when the employer's plan runs out,
the job passes its end date, or the employer closes it. It drops out of the
feed, search and `GET /worker/saved` for **every** worker, and this endpoint
returns `404`. A worker who **already applied** still gets the page so they can
see their status, with `is_open: false` and `can_apply: false`: show "This job
is no longer taking applications" and hide the Apply button. If the employer
renews the plan, the job comes back everywhere on its own.

---

## 5. Applications 🔒 (worker)

`ApplicationResource` also carries `interview` (`{ at, at_label, mode, note }`,
set when the employer schedules one) and `offer`, the hire offer (set when
the employer hires you, `status: accepted`). Both are `null` until they happen.

```jsonc
"offer": {
  "wage": "23400.00", "wage_label": "₹23,400 / month",      // null if not given
  "start_date": "2026-10-12", "start_date_label": "12 Oct 2026", // null if not given
  "message": "Report to the site by 9 AM with your tools",       // null if not given
  "employer_name": "Sri Sai Constructions",
  "address": "12 Anna Salai, Chennai, Tamil Nadu",               // where to report
  "contact_name": "Ramesh", "contact_phone": "9000000777"        // whom to call
}
```
`contact_phone` is the job's call contact when the job has one, else the
employer's own number. Show the offer card on the application whenever `offer`
is not `null`, and hide any row whose value is `null`. Details:
`docs/app-updates/2026-10-09/hire-offer.md`.

### `GET /worker/applications?status=pending`
`status` optional (`pending|accepted|rejected|withdrawn`). Paginated
`ApplicationResource` list. Each row's `job` block: `id, title, city, state,
location_label, wage_min, wage_max, wage_type, wage_label, employer {id, name}`.

**`ApplicationResource`** now also returns `status_changed_at` and a
`tracking_steps` array for the parcel-style status tracker:
```json
"tracking_steps": [
  { "key": "applied",     "state": "done",     "at": "2026-07-17T14:30:00+05:30", "result": null },
  { "key": "review",      "state": "done",     "at": null, "result": null },
  { "key": "shortlisted", "state": "done",     "at": "2026-07-18T09:00:00+05:30", "result": null },
  { "key": "decision",    "state": "done",     "at": "2026-07-19T11:00:00+05:30", "result": "accepted" }
]
```
`state`: `done | current | upcoming | rejected | skipped`. On the `decision`
step, `result` is `accepted | rejected | withdrawn | null`. The app maps each
`key` to a localized label and renders the icon from `state`.

It also carries two booleans that drive the "Rate employer" button, so the app
never has to work the rule out itself:
```json
{ "id": 10, "status": "accepted", "can_review": false, "has_reviewed": true }
```
- `has_reviewed` — the worker has already rated this job's employer.
- `can_review` — show the button. True only when the application is
  **accepted** and not yet reviewed; `false` on every other status.

Drive the button off `can_review` alone. Posting a review when it is `false`
is what `POST /applications/{application}/review` rejects — `403` if the
application is not accepted, `422` "You have already reviewed this person for
this job." if it is a repeat. Both flags are on the single-application payload
from `POST /jobs/{job}/apply` too (there they are `false`/`false`, since a new
application is always pending).

### `POST /jobs/{job}/apply`
```json
{ "cover_note": "Available from tomorrow", "expected_wage": 18000 }   // per month
// 201
{ "message": "Application submitted.", "application": { ...ApplicationResource } }
```
Notifies the employer + sends both transactional emails (same as web).
409-style guard: re-applying returns `422` "You have already applied...".
A job whose employer's plan ran out is paused: it drops out of search, and
applying returns `422` with `code: "job_not_hiring"` ("This job is not taking
applications right now."). Show the message; the job comes back when the
employer renews.

**KYC first.** While the admin rule "Karigars must be verified to apply" is on
(default), a karigar without a verified KYC gets `422` with
`code: "verification_required"`, a `message` and a `verification` block
(`{ required, status, can_apply, message }`). Show the message and a
**Complete KYC** button. `GET /worker/dashboard` → `verification` and
`GET /jobs/{job}` → `meta.verification` carry the same block, so the app can
show **Complete KYC** instead of **Apply** before the tap. See
[`kyc-verification-decentro.md`](kyc-verification-decentro.md).

### `DELETE /applications/{application}`
Withdraw your own application. → `{ "message": "Application withdrawn." }`

---

## 6. Saved jobs 🔒 (worker)

- `GET /worker/saved` → paginated `SavedJobResource` (each embeds a `JobResource`).
  Only jobs still hiring are listed (see `GET /jobs/{job}` above).
- `POST /jobs/{job}/save` → toggle. `{ "saved": true, "message": "Saved." }`

---

## 7. KYC 🔒 (worker, needed to apply)

The home **KYC Status** card opens this screen; hide the card while
`features.verification_enabled` is `false`. While verification is switched off
every route below answers `404 { "message", "code": "verification_disabled" }`.

Full spec, including the **"I don't have this document"** alternate:
[`worker-app-verification.md`](worker-app-verification.md). Automatic checks
(PAN against Income Tax records, Aadhaar through DigiLocker, instant approval):
[`kyc-verification-decentro.md`](kyc-verification-decentro.md).

### `POST /kyc/digilocker` → `{ reference, authorization_url, return_url_prefix, expires_in_minutes }`
Open `authorization_url` in an in-app browser; close it once the URL starts
with `return_url_prefix`, then call:

### `GET /kyc/digilocker/{reference}` → `{ status: initiated|passed|invalid|error, name, masked_aadhaar, message, kyc }`

### `GET /kyc`
`{ "kyc": null | { "status", "auto_verified", "documents": [{ ..., "check" }], "has_missing_documents", "remarks", ... }, "required_documents": ["aadhaar"], "digilocker": { available, verified, name, masked_aadhaar }, "auto_verification_enabled", "verification": { required, status, can_apply, message } }`

### `POST /kyc` (multipart)
Aadhaar only: no PAN is asked of a karigar. Either `aadhaar_number` (12 digits,
the last one a check digit) + `aadhaar_doc`, or `aadhaar_missing=1` +
`aadhaar_alt_type`, `aadhaar_alt_number` (optional), `aadhaar_alt_doc` (required),
`aadhaar_reason`. Files jpg/png/pdf ≤5 MB. The photo is optional while
`verification.photo_required.worker` in `GET /reference` is `false`; when an admin
turns it on, a number without a photo is `422` on `aadhaar_doc`. `aadhaar_doc`
alone adds the photo to a number already sent. Once `digilocker.verified` is true,
leave `aadhaar_number` out. → `201 { "message", "kyc": {...}, "verification": {...} }`;
only DigiLocker verifies by itself, anything typed is `pending` for an admin. Raw
numbers are encrypted at rest and never returned.

---

## 8. Notifications 🔒 (any auth)

Notification `type`s include `job.new`, `application.shortlisted`,
`application.accepted` (hired: the message carries the offer), `application.rejected`,
`application.interview`, `job.invite` (an employer invited you to apply) and
`chat.message`.

- `GET /notifications` → `{ "notifications": { paginated [{id,type,title,message,application_id,screening_call_id,job_listing_id,conversation_id,url,read,created_at,created_ago}] }, "unread": 2 }`
  (`title` and `application_id` are `null` on older rows and on types that don't set them)
- `POST /notifications/{id}/read` → `{ "unread": 1 }`
- `POST /notifications/read-all` → `{ "unread": 0 }`

### Push notification device tokens

Register the device's FCM token so it receives push notifications (application status, new jobs, shortlist, admin broadcasts). Call after login and whenever FCM rotates the token; remove on logout.

#### `POST /device-tokens` 🔒

```json
{ "token": "<FCM_DEVICE_TOKEN>", "platform": "android" }
```

- `token` — **required**, the FCM registration token from the device.
- `platform` — optional, one of `android` | `ios` | `web`.

Idempotent (`updateOrCreate` on the token). → `{ "registered": true }`

#### `DELETE /device-tokens` 🔒

```json
{ "token": "<FCM_DEVICE_TOKEN>" }
```

Removes the token so the device stops receiving pushes. → `{ "removed": true }`

---

## 9. Reviews 🔒 (worker)

- `GET /worker/reviews` → paginated `ReviewResource` (reviews received) + `"summary": { "average": 4.8, "count": 23 }`.
  A review whose writer has deleted their account stays, with
  `"reviewer": { "id": null, "name": "Former user" }`.
- `POST /applications/{application}/review` — rate the employer of an **accepted** application.
  ```json
  { "rating": 5, "comment": "Great to work with" }
  // 201 { "message": "Review submitted.", "review": {...} }
  ```

---

## 10. Dashboard & Locale 🔒 (worker)

### `GET /worker/dashboard?lat=&lng=`
Everything the home screen needs. `latest_jobs` is the top 5 of the karigar's
feed (see `GET /jobs`): send the phone's `lat`/`lng` for nearest first.
```json
{
  "greeting": "Rakesh Kumar",
  "profile": { ...WorkerProfileResource },
  "stats": {
    "available_jobs": 128, "applications": 3, "saved_jobs": 4,
    "kyc_status": "not_submitted", "kyc_status_label": "Not submitted",
    "profile_completion": 70, "unread_notifications": 2
  },
  "latest_jobs": [ { ...JobResource } ]
}
```
`stats.available_jobs` is the size of that same feed: the karigar's
categories, jobs taking applications, minus jobs already applied to; `0` while
not available for work. It matches the website dashboard.

`latest_jobs` is a **plain array**, not `{ "data": [...] }` like the paginated
lists: read `response.latest_jobs`, not `response.latest_jobs.data`.

### `POST /locale`
`{ "locale": "hi" }` → `{ "locale": "hi", "supported": [...] }`

---

## 11. Messages 🔒 (chat with employers)
Same endpoints the employer app uses — a worker may chat with any employer whose
job they applied to.

- `GET /conversations` → threads + `unread_total`
- `POST /conversations` — `{ "employer_id": 8, "job_id": 3, "body": "..." }`
  (`422 { "code": "chat_not_allowed" }` without an application between you)
- `GET /conversations/{id}` → latest 30 messages, marks the thread read
- `POST /conversations/{id}/messages` — `{ "body": "Yes, I can." }`
- `POST /conversations/{id}/read`

See `docs/employer-app-api.md` §12 for the exact payload shapes.

---

## 12. Settings 🔒 (shared)

- `GET /preferences`, `PUT|PATCH /preferences` — `theme` (`system|light|dark`),
  `job_alerts`, `message_alerts`, `applicant_alerts`
- `GET /auth/sessions`, `DELETE /auth/sessions/{token}` — signed-in devices

---

## 13. Terms & Privacy and Help & Support (public)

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

### `GET /app/maintenance?app=worker`
Launch check, public. → `{ "app": "worker", "maintenance": bool, "message": string|null, "until": ISO 8601|null }`.
`app` is required (`422` without it). Each app has its own switch: the worker app can be in maintenance
while the other keeps working. While on, **every other endpoint returns `503`** with that body plus
`"code": "maintenance"`, except `/app/*`, `/legal`, `/legal/{document}` and `/support`.
**Send `X-App: worker` on every API call** so the server knows which app is calling (it falls back to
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

## Notes / setup

1. **Run migrations** (adds `personal_access_tokens` + worker-profile fields
   `gender, education, spoken_languages, travel_radius_km`):
   ```
   php artisan migrate
   ```
2. OTP length is **4 digits** (MSG91 flow), matching the web login.
3. Job search needs the Typesense server (same as the web browse page).
4. Suspended accounts are blocked at OTP verify (`403`).
5. Auth guard `sanctum` is registered in `config/auth.php`.
