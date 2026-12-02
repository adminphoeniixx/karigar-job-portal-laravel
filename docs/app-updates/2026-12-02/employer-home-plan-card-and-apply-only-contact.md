# Employer app: plan card on Home, AI credit balance, apply-only jobs skip the contact

Server changes of 2 Dec 2026. Built and tested in the employer app on branch
`app-fixes-2026-11-28`.

## 1. `GET /api/v1/employer/dashboard` has two new keys

### `plan`: the plan running now, or `null` without one

```json
"plan": {
  "name": "Starter",
  "type": "job",
  "ends_at": "2026-12-27T09:12:00+00:00",
  "days_left": 26,
  "renews": true,
  "job_posts": { "limit": 1, "used": 1, "remaining": 0 },
  "unlocks":   { "limit": 50, "used": 0, "remaining": 50 }
}
```

- The job plan when there is one, else the database plan.
- `days_left`: whole days, counting today's part; `0` only once it has ended.
- `renews`: `false` once the plan was cancelled; it runs to `ends_at` and stops.
  Show "ends <date>" then, otherwise "renews <date>".
- `job_posts`: job posts this billing period. `null` when the plan has no limit.
- `unlocks`: karigar contact unlocks this period. `null` when the plan does not
  meter them.

### `ai_credits`: the AI call credit balance, or `null` while AI calls are free

Same object as `ai_credits` on `GET /employer/plans`: `balance`, `held`,
`available`, `per_minute`, `minutes`, `min_for_job`, `can_enable_on_job`,
`low`, `max_call_minutes`. Show `available` and `minutes`; use `low` to colour
it.

### In the app

Home shows one "My plan" card under the stat strip: plan name, "26 days left ·
renews 27 Dec" (red at 5 days or fewer, with a Renew button), a Job posts tile
and a Contact unlocks tile ("0 left · 1/1 used" with a bar), and the AI credit
balance with a **Buy credits** button to the AI Credits screen. Without a plan,
the old Karigar Database card stays and the AI credit line sits under it.

## 2. Apply-in-the-app jobs ask for no contact details

`POST /employer/jobs` and `PUT /employer/jobs/{id}` with `status: active` and
`contact_mode: apply` no longer require `contact_name`, `contact_designation`,
`contact_phone`, `contact_company`, `contact_email` (or its code) or
`contact_address`. Karigars never see the contact on an apply-only job; the
sign-up details stand.

With `contact_mode: call` or `both`, all six stay mandatory and the email must
be verified, as before.

In the app, the Contact person card is hidden while "Apply in the app" is
picked, and step 4 does not check it.

## 3. Also fixed on the server today (no app change needed)

- `POST /employer/contact-email/send-code` answered 429 before sending any code
  after the job form's category suggestions; each limit now has its own
  counter.
- An email typed into the profile no longer counts as verified for the job's
  contact email. Phone sign-ups start with a verified placeholder, and that
  mark used to carry over to the real email.
- The unverified-email error now reads "Verify your email using the code we
  sent."
