# Worker app: alerts in the karigar's language, back to the profile location, Hindi search (4 Dec 2026)

## Server

### Alerts and pushes in the karigar's language

`GET /api/v1/notifications` now sends `title` and `message` in the karigar's saved language (`users.locale`: `hi`, `hinglish`, `mr`, `ta`, `te`, `bn`). Pushes go out in that language too. English stays as it was.

- Covered: hired (with the offer), not selected, shortlisted, interview set / moved / details changed / cancelled, interview-day reminder, new job nearby, invite, chat with no sender name, KYC verified / rejected.
- Hinglish is written in Roman letters, never Devanagari.
- Any other kind of alert keeps its stored English text.
- The app should **show `message` as it comes**. Don't patch it with a regex: the old Hindi regex turned "not selected this time" into "आवेदन not selected this time".

`PUT /api/v1/me` with `locale: "hinglish"` is saved as `hinglish`. Before, it was saved as `hi`, which made alerts come back in Devanagari.

### Interview alerts say how, and the note

The interview message now ends with how the interview happens and the employer's note, for example:

> Interview for "Site Electrician" on 05 Dec, 11:00 AM. Over the phone. Note: Gate 2 par aayein

If only the mode or the note changes, the title is **"Interview details changed"** (data `details_changed: true`). Saving the same details again sends nothing. The data also carries `interview_note`.

### Back to the profile location

`PUT /api/v1/worker/feed-location` takes `{ "profile": true }`. The feed then measures from the profile's own pin.

- If the profile has no pin, the reply is **422**: "Your profile has no location yet. Add it in Edit Profile."
- `DELETE /api/v1/worker/feed-location` now tells the karigar what the feed falls back to: their current location, profile location or city.
- `GET /worker/dashboard` → `feed_location` now also has `latitude` and `longitude`, so the map picker opens on the right spot.

### Search typed in Hindi or Marathi

`GET /jobs?q=प्लंबर` (or नलसाजी, वेल्डर, "प्लंबर की नौकरी") now finds jobs:
- about 95 trade words become their English name;
- filler words (की, नौकरी, चाहिए…) are dropped;
- anything else is written in Roman letters.

### Saved jobs and the public job page

`GET /worker/saved` → each `job.distance_km` is now filled in (it was null). The public job page has it too when a karigar is signed in.

## App (done in karigar-flutter-workers, uncommitted)

- **Language:**
  - Hinglish is its own locale (`hi-Latn`), so moving from Hindi to Hinglish redraws every screen.
  - It is saved to the server as `hinglish`.
  - After a language change, or after more than a minute in the background, every tab reloads.
- **Alerts:**
  - The app shows the server's `message` directly.
  - The body is bold only when the alert is unread and has no title.
- **Jobs → Show jobs near:**
  - New row **"Your profile location"** (ticked when it is in use).
  - The sheet's text is translated.
- **Applied:**
  - The filter row fades at the right edge, so "Withdrawn" can be found.
  - A withdrawn card has a grey stripe (it was red).
  - Back from an alert-opened Applied tab goes back to Alerts.
- **Strings:**
  - The apply sheet title ("Apply for …") is translated.
  - "1 hour ago" is singular in Marathi, Tamil and Telugu, and so is "1 review".
  - Shorter Tamil labels for Verified and Applied.

## Web panel (same as the app)

- **Notifications page:** in the user's language, with page buttons. The bell's unread count shows again; a prop name clash had hidden it.
- **My Applications:**
  - Tabs All / Applied / Selected / Not selected / Withdrawn (`?status=`), with page buttons.
  - Each row shows the company name, and "Job closed" when the job is closed.
  - The interview box and the offer (pay, joining date, note) are shown.
- **Job page:**
  - Shows the distance.
  - The status reads "Not selected", never "Rejected".
  - Tamil, Marathi, Telugu, Bangla, Gujarati and Hinglish strings filled in.
- **Saved jobs:** shows the distance.
- **New pages:** `/terms` and `/help`. Workers get Messages and Help in the sidebar; employers get Help.
- **KYC page:** says KYC is for the verified badge when it isn't required to apply. The payout text no longer mentions escrow.

## Later the same day (second fix round)

### Server

- **Applied tile:** `GET /worker/dashboard` → `stats.applications` leaves out withdrawn applications. The tile is labelled "Applied".
- **Booked interview wording:** a booked in-person interview reads "In person, at the workplace" (was "…at the worksite"). The app's translation keys follow.

### App (karigar-flutter-workers, uncommitted)

- **KYC:** the KYC page shield is green when verified, amber while pending, and red with an alert shield when rejected. It was orange whatever the status.
- **Profile:** the tab opens fresh at the top each time, as Alerts does.
- **Applied:** the "Job closed" pill follows the theme. It kept light colours in dark mode.
- **Pay chips:** they use a wallet icon, since the text already starts with ₹.
- **Tamil:** the Home hero line is shorter ("உங்களுக்கு 14 வேலைகள்"), so it no longer cuts off.

### Web panel (same as the app)

- **Browse Jobs** with nothing typed shows the app's feed:
  - only the karigar's own crafts, nearest first, with jobs already applied to left out;
  - a "See all jobs" link (`?all=1`);
  - in a search or the full list, a job already applied to carries its status (Applied / Selected / Not selected / Withdrawn).
- **Craft names** appear in the page's language on job cards, job pages, saved jobs and the dashboard (`resources/js/lib/crafts.ts`, the same words as the app).
- **"/ month"** is translated everywhere (`wageText`).
- **Dashboard:**
  - "Jobs for you" shows the pay range, not only the minimum.
  - The chart is labelled Applications / Shortlisted / Decided, with a note that the columns count events.
