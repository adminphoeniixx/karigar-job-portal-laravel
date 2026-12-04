# Employer app: Schedule interview, withdrawn stage, nothing to do on closed jobs (4 Dec 2026)

## Server

### Applicant stage `withdrawn`

Applicants have a new `stage`: **`withdrawn`**. Before, a karigar who withdrew showed up as `pending`.
- `JobApplication::STAGES` and the contacts filter accept `withdrawn`.
- The per-job `counts` now include `withdrawn`.

### Shortlisted means still in the running

- `GET /employer/shortlisted` lists only open applications. Hired, rejected and withdrawn applicants are left out.
- An applicant's `shortlisted` flag is false once they are rejected or withdraw.
- The job and dashboard `shortlisted` numbers no longer count rejected or withdrawn applicants. A hire still counts, as the funnel did before.

### Interviews

- `POST /employer/applicants/{id}/interview` returns **422** with `code: interview_not_allowed` in two cases:
  - the application isn't open (hired, rejected or withdrawn);
  - the job isn't live.
  
  `interview_at` must be in the future. The web panel follows the same rules.
- If only the mode or the note changes, the karigar gets "Interview details changed", not a second "Interview scheduled". Saving the same details again sends nothing.
- The karigar's alert now says how the interview happens and includes the note.

### Other

- **Status messages:** `PATCH /employer/applicants/{id}/status` replies "Hire offer sent." or "Applicant rejected.", not "Applicant Accepted." / "Applicant Rejected.".
- **Monthly pay cap:** `wage_min` and `wage_max` are capped at **₹5,00,000** a month. Over that is a 422: "Monthly pay can be at most ₹5,00,000." (₹20,00,091 used to go through.)
- **Matching-skills picker:** `match_jobs` leaves out expired jobs. Two jobs with the same title are told apart: "Tailor — Gomti Nagar" / "Tailor — Malviya Nagar", or "— #id" when they share the area too.
- **Profile distance:** `GET /employer/workers/{id}?job_id=` measures the distance from that job. The app now sends the applicant's own job.

## App (done in karigar-flutter-employer, uncommitted)

- **Manage Job, interviews:**
  - A shortlisted applicant now has **Schedule interview**. It opens a sheet with date, time, mode (At workplace / Phone call / Video call) and a note.
  - The same sheet changes a booked interview (the button is now "Change").
  - **Cancel interview** asks first.
- **Manage Job, list:**
  - Withdrawn applicants and closed jobs show a line instead of action buttons.
  - "AI shortlist from database" is hidden on a closed job.
  - After an action, the list refreshes in place instead of jumping to the top.
  - Pull to refresh works.
- **Reject sheet:**
  - The text field scrolls clear of the keyboard, so Reject stays visible.
  - The counter ignores leading spaces.
- **Applicant profile (from an applicant):**
  - The distance is measured from the job they applied to.
  - A photo that fails to load shows the initials.
  - The Karigar Database buttons (Invite / Not interested) are hidden.
- **Home:** the plan card's "250 left" no longer runs into "0/250 used". "used" moves to the next line when there's no room.
- **Hindi and Hinglish:**
  - About 320 more strings, including Settings, Profile, plans, orders, KYC, AI call settings, the post-job form, sign-up, and "18% match".
  - Profile section headings are translated before they are uppercased.
  - The language picker shows each language in its own script ("English" no longer reads "अंग्रेज़ी").
- **Plurals:** "1 view", "1 yr", "1 year".

## Web panel (same as the app)

- **Applicants page:**
  - Cancel interview asks first.
  - Withdrawn applicants and closed jobs get a note in place of the buttons. Call & schedule shows only on open applications.
  - One stage pill per card: "Interview" for a booked interview, "Hired" for a hire, and no "Pending" next to "Shortlisted".
- **Karigar Database:**
  - Nearest karigars first when nothing is typed, as in the app.
  - The stale "same as unlocking an applicant" line is gone.
- **Contacts:** has the Withdrawn stage.
- **Chat:** a sent message shows at once with "Sending…".

## Later the same day (second fix round)

### Server

- **Admin bonus contacts can now be unlocked.** `contact_quota_bonus` is added to the unlock allowance of the plan the card shows, the database plan's if there is one. Before, the card said "275 karigar contacts" while only 250 could be unlocked. `unlock_limit`, `unlocks_remaining` and `plan.unlocks` include the bonus.
- **Job-title suggestions** (`GET /employer/jobs/suggest-category`):
  - Everyday trade words are understood: "Zari" now suggests Kadhai / Embroidery, along with kadhai, silai, darji, bunkar, kumhar, murti, wireman and bijli.
  - For a specialised title such as "Gents Tailor", skills named after a sibling title ("Blouse stitching") move down the list, so the app's top-3 preselect leaves them out.
- **Booked interview wording:** a booked in-person interview reads "In person, at the workplace" (was "…at the worksite").

### App (karigar-flutter-employer, uncommitted)

- **Home:**
  - The plan card puts job posts, unlocks and AI credits side by side in one row. Tapping the AI credits cell buys more.
  - The "Hiring today?" subtitle is one line.
  - Recent applicants start higher on the screen.
  - A withdrawn applicant on Home has a grey card and no Shortlist / Hire / Reject buttons.
- **Karigars tab:**
  - The tabs are now Find, Database, Applicants, Rejected.
  - The tab a tile opened is scrolled into view (it showed as "Ap" at the edge).
  - A count is shown only once it has loaded (no "Rejected · 0" first).
  - The applicant card's link reads "Open job".
- **Dark mode:**
  - Secondary text across the app uses a theme-aware grey (`context.mutedText`).
  - "View matched karigars" is a dark button, no longer cream.
- **Pay display:**
  - Pay chips use a wallet icon, since the text already starts with ₹.
  - Whole-rupee amounts drop ".00" (₹499, but ₹588.82 stays).
  - AI Credits shows "Spent −8".
- **Plans:**
  - Every date reads "2 Jan 2027" (`dayMonthYear()` in `widgets/common.dart`).
  - "Each job stays live for 15 days" is left out when the plan's feature list already says it.
- **Post Job:**
  - The preview never shows "₹20,000 – ₹10,000": it shows only the "From" until the step check flags the error.
  - The "Writing…" spinner stops before the AI choice sheet opens.
- **Translations:** every form label, hint and tooltip now goes through `context.tr`, with Hindi and Hinglish for the new strings.

### Web panel (same as the app)

- **Dashboard:**
  - A "My plan" card: days left, job posts, unlocks, AI credits with Buy credits.
  - A "Recent applicants" list.
  - The sidebar badge names the plan ("Factory Plan").
  - The activity chart says its columns count events, not states, so they don't add up.
- **Wording:**
  - The applicants page says "Hire", not "Accept".
  - Interview modes read At workplace / Phone call / Video call.
- **My Jobs:** drafts show no expiry date.
- **AI Credits:** "Spent −8".
