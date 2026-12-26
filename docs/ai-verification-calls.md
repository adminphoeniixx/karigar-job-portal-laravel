# AI verification calls

An AI call to a karigar or employer whose KYC is not done. It explains, step by step, how to verify.
It uses the same phone line, LiveKit agent and webhook as the AI screening calls, so the agent
server does not need a redeploy. Nobody's AI credits are charged.

## Who gets a call

- **KYC not started** (never sent): the agent explains the whole process.
- **KYC rejected**: the agent first explains the reviewer's reason in plain words, then the steps.
- Nobody whose KYC is **waiting for review**, nobody already **verified**, and nobody for whom
  verification is switched off (master switch, or the karigar switch for karigars).
- Employers: only the account **owner** (team members cannot verify the business).
- Karigars who turned AI calls off (`screening_calls_opted_out`) are never rung.

## When

- **Admin → AI Verification Calls → "AI call"**: any account in the list, any time. Outside
  10 AM–7 PM IST the call waits for the next opening inside those hours.
- **Automatic** (the switch on the same page, default **off**): accounts that sign up **after the
  switch is turned on** and are still not verified are called at the time the admin picks:
  - **Right away**: on the next sweep (every five minutes), still inside calling hours.
  - **After a delay**: a set number of minutes, hours or days after sign-up (default 1440 = 24 hours).
  - **At a set time the next day**: a clock time in IST (default 10:00).
- An account whose KYC is **rejected** gets the same timing, counted from the rejection, once per
  rejection. Accounts made before the switch went on (including the seeded demo accounts with
  made-up numbers) are never rung automatically. Turning the switch off and on again restarts the clock.
- A missed or busy call is tried again after a gap (default 90 minutes, between 15 and 1440) and up
  to a set number of tries (default 3, between 1 and 5). Both are set on the same page; the defaults
  come from `screening.retry_after_minutes` and `screening.max_attempts`.
- The page shows how many people were called, how many calls are booked, ringing, picked up, not
  picked up and failed, and the result and transcript of every call. A booked call that has not
  dialled yet can be cancelled there.

`verification-calls:run` (every five minutes, in the scheduler) books the automatic calls and dials
every booked call whose time has come. **Production needs the scheduler running.**

## What the agent says

`App\Services\Verification\VerificationCallScript`. Greeting (recorded-call notice + "am I speaking
to X?"), the reason for the call, why verifying helps (the actual rule: required to apply or to
post jobs, or just the verified badge), then the steps **one per reply**, checking after each.

- **Karigar:** app → KYC card → Verify with DigiLocker → Aadhaar number → OTP → Allow → verified
  at once. Fallbacks: Aadhaar typed in with a photo (no mobile linked to Aadhaar), or an alternate ID
  through "I don't have this".
- **Employer:** KYC → business type (asked on the call if not saved) → documents for that type
  (`KycRequirements`) → number + photo → Submit → the team checks. An individual can use DigiLocker
  and a matching PAN to be approved at once. Alternates for missing GST, PAN or Aadhaar.
- Never asks for, or lets them read out, an Aadhaar number, PAN, GST number, OTP or PIN, and tells
  them we never ask for an OTP on the phone. It says verification is free and promises no review time.

Outcomes: `will_verify`, `needs_help`, `not_interested`, `callback_later`, `unclear`, plus an
English summary and the transcript. Both are shown under "Calls made". The recording is not kept.

## Code

- `verification_calls` table, `App\Models\VerificationCall`
- `App\Services\Verification\VerificationCalls`: who, when, dialling, results, the sweep
- `VoiceAgent::placeScript()`: dials with any script. The room is `screening-kyc-<id>-…`, so the
  existing webhook accepts it, and `ScreeningWebhookController` sends it to `VerificationCalls::apply()`.
- `Admin\VerificationCallController` + `resources/js/pages/admin/VerificationCalls.vue`
- Tests: `tests/Feature/VerificationCallTest.php`
