# Worker app QA fixes (3 Dec 2026)

A QA pass on a real phone found 18 issues. Fixed in the server, the worker app and the web worker pages.

## Server (API)

| Change | Where |
|---|---|
| A karigar's `status_label` is now **Applied / Selected / Not selected / Withdrawn**, never "Rejected". The employer side keeps Pending / Accepted / Rejected. | `GET /worker/applications`, `GET /jobs/{id}` → `meta.application.status_label` |
| The "not selected" alert: title "Not selected this time", message `Your application for "<job>" was not selected this time. Keep applying, new jobs come in every day.` The 8 old alerts on live were reworded too. | push + `GET /notifications` |
| Search is **nearest first** when the karigar has a point (phone lat/lng, picked place or profile pin). Every hit still matches the words; jobs without a pin go last. | `GET /jobs?q=…` and the other filters |
| The job page sends `distance_km`, the same as the card. It takes optional `lat`/`lng`; without them it uses the feed's point. | `GET /jobs/{id}` → `data.distance_km` |
| Rupee amounts use Indian grouping everywhere: "₹2,08,000", not "₹208,000". | wage labels, resume, invoices, offers |
| The resume line no longer says "385 characters read". | — |

## App (karigar-flutter-workers)

1. "Rejected" is gone for the karigar: the status pill, the filter tabs (All / Applied / Selected / Not selected / Withdrawn) and the alerts. Opening an applied job shows the status on the button ("Not selected", "Selected 🎉"). The call button is hidden once the application is closed.
2. The language picker never translates the language names, so "English" can always be found.
3. Kannada stays hidden. The phone needed a new build.
4. Search results come nearest first (server).
5. Home is shorter. Saved Jobs moved into the stat strip, and the "Profile complete" card was removed because it repeated the Profile tile.
6. The availability label says "Not available" when switched off.
7. In Hindi, Shortlisted is "शॉर्टलिस्ट हुए" and Selected / Not selected are "चयन हुआ" / "चयन नहीं हुआ". They no longer read "चयनित → चयनित नहीं".
8. These now come in Hindi and Hinglish: "/ month" after wages, the interview mode chips, the trade names (Mason, Carpenter, Welder…), and the hire, new-job and not-selected alerts. "KYC" stays "KYC". "Jobs near" reads "नज़दीकी नौकरियां:".
9. The job page shows the same "79 km away" as the card.
10. ₹2,08,000 was one profile (user 1309). Its daily 8000 had been multiplied by 26. It is set back to 8000.
11. Button labels use Outfit, not Roboto.
12. Filters no longer bring up the keyboard or show a snackbar each time.
14. See 1.
15. The relocation line now reads "Karigars from farther away can also apply if they will move here". It no longer contradicts "within 20 km".
16. Dark mode: the stat strip numbers and the company name on the job page are brighter.
17. A saved AI resume draws its preview on opening.
18. Home asks for a second Back press before leaving. The chat list shows the last message ("You: …"). The resume line uses plain words.

Not changed:
- 13: there are 64 duplicate demo jobs (the demo seeder ran twice: ids 6–69 and 70–133). They are still live and waiting on a decision.
- Help & Support offers email only because Admin → Settings → Website has no support phone or WhatsApp. The app shows both as soon as they are filled in.

## Web (worker pages, same as the app)

- The applications list, the job page and the dashboard donut say Applied / Selected / Not selected.
- The jobs list and job page show "X km away", and search is nearest first from the karigar's point.
- The relocation line, the resume line and the Hindi tracker words match the app.
