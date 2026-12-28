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
  - **Right away**: on the next sweep (every minute), still inside calling hours.
  - **After a delay**: a set number of minutes, hours or days after sign-up (default 1440 = 24 hours).
  - **At a set time the next day**: a clock time in IST (default 10:00).
- An account whose KYC is **rejected** gets the same timing, counted from the rejection, once per
  rejection. Accounts made before the switch went on (including the seeded demo accounts with
  made-up numbers) are not rung automatically, unless **Also call earlier sign-ups** is ticked under
  Change timing (default **off**): then they are booked too, after the new sign-ups. Turning the switch off and on again restarts the clock.
- A missed or busy call is tried again after a gap (default 90 minutes, between 15 and 1440) and up
  to a set number of tries (default 3, between 1 and 5). Both are set on the same page; the defaults
  come from `screening.retry_after_minutes` and `screening.max_attempts`.
- The page shows how many people were called, how many calls are booked, ringing, picked up, not
  picked up and failed, and the result and transcript of every call. A booked call that has not
  dialled yet can be cancelled there.

When the voice server does not answer, the phone never rang: the call is marked **Failed** and booked again
like a missed one. A call whose result never comes back is closed after 10 minutes (**Failed**, "sent no
result"), so the person can be called again; it is retried unless they had picked up. The phone network's own
words for a missed call ("Busy Here", "Temporarily Unavailable", "Decline") are saved as busy or no answer, so
"Failed" on the page means a fault on our side.

Calls go one at a time: a booked call is dialled only when no other AI call is on the line (screening and interview reminder calls use the same number), and
bookings are kept 5 minutes apart. An admin's "Call now" goes next.

`verification-calls:run` (every minute, in the scheduler) books the automatic calls and dials
the next booked call whose time has come, one per run, when the line is free (`CallLine`). Employers'
screening calls and interview reminders that are due go first. **Production needs the scheduler running.**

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
English summary and the transcript. Both are shown under "Calls made". The audio is kept too
(private Bunny disk, `recording_path`), plays only in the admin panel, and is deleted with the account.

## Analysis tab

- Every answered call gets a **response**: positive, neutral or negative. It is set from the outcome at
  once; `AnalyseVerificationCall` (queue) then has the AI read the transcript, correct it, and note the
  problems the person raised, from the fixed list in `CallAnalysis::PROBLEMS`.
- The tab shows the three counts, what stops people, how many sent their KYC after the call, and an AI
  report on what to improve, written when an admin presses the button (latest 80 calls).
- Long digit runs (Aadhaar, OTP, phone) are masked before anything goes to the AI. Names are not.
- Without an AI key the counts still work from the outcomes; problems and the report do not.

## Code

- `verification_calls` table, `App\Models\VerificationCall`
- `App\Services\Verification\VerificationCalls`: who, when, dialling, results, the sweep
- `VoiceAgent::placeScript()`: dials with any script. The room is `screening-kyc-<id>-…`, so the
  existing webhook accepts it, and `ScreeningWebhookController` sends it to `VerificationCalls::apply()`.
- `Admin\VerificationCallController` + `resources/js/pages/admin/VerificationCalls.vue`
- Tests: `tests/Feature/VerificationCallTest.php`
