# New Job Post: contact, fee, bonus range, qualification, joining

Done in the employer app on branch `app-fixes-2026-11-28`. Needs this day's server deploy.

## New job fields (`POST/PUT /employer/jobs`, and in the job answers)

| Field | Values / limits | Required |
|---|---|---|
| `incentive_min` | number ≤ `incentive_max` | no (app asks both when the bonus is on) |
| `qualifications[]`, `certifications[]` | ≤10, ≤60 chars each; suggestions in `/reference` and form-options `details` | no |
| `worker_fee_receiver` | `employer` / `contractor` / `consultancy` / `other` | when a fee is asked and the key is sent |
| `worker_fee_note` | ≤255 | when `worker_fee_purpose` is `other` and the key is sent |
| `contact_company`, `contact_email`, `contact_address` | ≤150 / email / ≤500 | see below |
| `hiring_urgency` | `asap` / `soon` (1–2 weeks) / `can_wait` | no (`immediate` is still accepted) |

`worker_fee_purpose`, `work_days[]` and `interview_days[]` take the server keys
(`security_deposit`, `mon` …), not the labels.

## Whole contact is mandatory

When `contact_company` is sent and `status` is `active`, all of `contact_name`,
`contact_designation`, `contact_phone`, `contact_company`, `contact_email`,
`contact_address` are required (apply-only jobs too), and the email must be verified.
Drafts are not checked. Builds that never send `contact_company` behave as before.
Karigars see the contact only on `call` / `both` jobs.

## Verify the contact email

1. `POST /employer/contact-email/send-code` `{ "email" }` →
   `{ "verified": true }` (nothing sent) or `{ "verified": false, "message", "expires_in": 600 }`;
   `429` `{ "retry_after" }` when a code went less than 60 s ago.
2. `POST /employer/contact-email/verify` `{ "email", "code" }` (6 digits) →
   `{ "verified": true }`, or `422` on `code` (wrong, expired, 5 wrong tries).

The job answer has `contact_email_verified`.

## Preview

`GET /employer/jobs/matching-karigars` fills "Karigars ready for this job" at the end of
step 4; show the cards, not `count`.
