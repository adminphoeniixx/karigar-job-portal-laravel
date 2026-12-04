# Worker app: second QA round (3 Dec 2026)

A full QA pass of the worker app on a phone against live (test worker 9000000002) found 13 issues. This round fixes them on the server, in the worker app and on the web panel.

## Server

### Interview cancelled
`DELETE /employer/applicants/{id}/interview` (app) and `DELETE /employer/applications/{id}/interview` (web) now notify the karigar. Before this, nothing was sent and the karigar's card kept the old slot.

- **Push and alert:** "Interview cancelled": `The interview for "<job>" on <22 Dec, 4:00 PM> has been cancelled. Your application is still open.`
- **Type:** `application.interview_cancelled`, with `application_id`, `job_listing_id`, `job_title`, `previous_interview_at`.
- **When it is sent:** only if an interview was actually booked.

### Interview mode in words
`interview` on the worker's applications (`GET /worker/applications`) has a new `mode_label` field: "In person, at the worksite", "Over the phone", "Video call", or "The employer will confirm how". The other fields are unchanged.

### Alert titles
- **API:** `GET /notifications` always fills `title`, old alerts included. Alerts saved without a title get their push title, for example "Not selected this time", "Interview time changed", or the chat sender's name.
- **Push:** every push now carries `notification_id`, the stored alert's id. An app that opens the push can call `POST /notifications/{id}/read`.

### Feed distance
`GET /jobs` (the feed) now measures great-circle distance, the same way search and the job page do. A job shows the same km on Home, in Jobs, in search and on its page. Before, Pune showed 923 km in the feed and 915 km in search. The feed's `feed` block also returns `latitude` / `longitude`: the point it measures from.

### Smaller fixes
- **Experience:** a job with minimum experience 0 and no maximum ("Freshers welcome") now has `experience_level: any` instead of `experienced`.
- **Help FAQ:** the language answer now says where to change it in the app and on the website.
- **Test account data:** test worker 1334's profile phone was a different number from its login. It is now 9000000002.

## App (done in karigar-flutter-workers)

- **Interview card:** shows the mode in words, translated, instead of "site".
- **Alerts:**
  - each alert shows its title in bold;
  - the badge refetches its count when a push arrives, when a push is opened, and when the app comes back;
  - opening a push marks that alert read;
  - an open Alerts list reloads when a push arrives.
- **Languages:**
  - Hinglish has its own Roman-script text (about 430 more strings). A missing string now stays English instead of turning into Devanagari.
  - Marathi, Tamil, Telugu and Bangla get the strings they were missing: Saved, Selected, Not selected, Freshers welcome, the interview mode chips, trades, and the job-page labels the server sends in English (days, documents, English level, Owner / Manager, "Within N km", "Anywhere in <city>").
  - The "15 minutes ago" text is translated in every language, and the Applied line no longer says "ago" twice.
  - Job page section headings are translated first and then capitalised, so Hinglish headings no longer stay English.
- **Layout:**
  - bottom-tab labels stay on one line and shrink to fit;
  - stepper labels use at most two lines and never break in the middle of a word;
  - a withdrawn application ends on a grey cross, not a green tick.
- **Job page:** "Karigars from" shows "Anywhere in Jaipur", not "Karigars from anywhere in Jaipur" again.
- **Location:**
  - the "Jobs near …" bar is hidden on Home while the karigar is unavailable, and on both screens while the feed has no location;
  - "Pick on map" opens at the feed's point when there is no GPS (for example the profile pin), not in the middle of India, and has a Cancel button. The server now sends that point: `GET /worker/dashboard` → `feed_location.latitude` / `longitude` are filled for `profile`, `city` and `current` too, not only for a picked place.
- **Language settings:**
  - Settings has a Language row, like the employer app;
  - the login screen has the language button (saved on the phone until sign-in).
- **Wording:** "1 job" instead of "1 jobs".
- **Home hero:** "16 jobs match your skills" may use two lines instead of shrinking the font, and in Hindi, Marathi, Tamil, Telugu and Bangla the number comes first, so it stays visible even when the line is cut.
- **Testing against a local server:** the API address is no longer fixed. `flutter build apk --dart-define=API_BASE_URL=http://127.0.0.1:8000/api/v1` points the build at a local server (with `adb reverse tcp:8000 tcp:8000`). Without the flag the build uses `https://superkarigar.com/api/v1` as before.
- **Logout:** a request answered with 401 after logout is ignored, so "Unauthenticated." no longer appears after "Logged out successfully."

## Web panel (same as the app)

- **My Applications:** shows a booked interview (time, mode, note), which the web page did not show before.
- **Tracker:** a withdrawn application ends on a grey cross.
- **Notifications:** each row shows the alert's title in bold above the message.
- **Shared code:** interview cancel, alert titles and the interview block are the same code for the app and the web (`InterviewScheduling`, `NotificationTitle`, `JobApplication::interviewForWorker()`).
