# Employer app: `user.hiring_as` tells whether sign-up is finished

**Date:** 2026-11-27 · **App:** employer · **Server change:** `GET /auth/me` and `POST /auth/otp/verify` (the `user` block)

The `user` block now carries the employer profile's `hiring_as`:

```json
"user": { "id": 3961, "name": "QA Signup Test", "role": "employer",
          "company_name": null, "hiring_as": "individual", ... }
```

- `null`: sign-up isn't finished. Step 5 ("Verify & Finish" or "Skip for now") was never reached. Send the employer to the sign-up wizard.
- `business` / `contractor` / `individual`: sign-up is done. Open Home.

**Why:** the app used to decide this from `company_name`. An individual never has a company name, so a finished individual was sent back to sign-up on every login. And someone who closed the app halfway through sign-up landed on Home with an empty profile and was never asked again.

Use it in two places: after OTP verify, and on app start (the saved session, from `/auth/me`). If `hiring_as` is missing (an older server), fall back to the company name.
