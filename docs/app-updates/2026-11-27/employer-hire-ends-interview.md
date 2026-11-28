# Employer app: hiring ends an upcoming interview; AI-booked interviews carry no note

**Date:** 2026-11-27 · **App:** employer · **Server change:** `PATCH /employer/applicants/{id}/status`, interview confirm from an AI call, `POST /employer/team`

- **Hire clears the interview.** When an applicant with an interview still to come is hired (`status: accepted`), the server clears `interview` (`at`, `mode`, `note`) and cancels any booked interview-day reminder call. Before, the interview stayed booked, so the hired karigar still got the morning reminder and the AI reminder call, and the app showed no "Cancel interview" button once hired. Reload the applicant after a hire and it comes back with `interview: null`.
- **Confirming an AI-proposed slot no longer copies the call summary into `interview.note`.** The note is shown to the karigar, and the summary is written for the employer ("they expect 50,000 per month…"). The summary is still on the applicant's `screening_call`.
- **Team add keeps an existing account's name.** Adding a number that already has an account no longer renames that person to whatever name was typed. Only a placeholder name ("Team member 1234") is replaced.
