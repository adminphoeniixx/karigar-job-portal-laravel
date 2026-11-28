# Worker app: the interview note is no longer the AI call summary

**Date:** 2026-11-27 · **App:** worker · **Server change:** `GET /worker/applications` (`interview.note`)

An interview booked from an AI screening call used to arrive with the employer's call summary in `interview.note` ("The applicant themselves answered… They expect 50,000 per month…"). The interview card showed that text to the karigar. Now `note` is `null` for those interviews; it holds only a note the employer typed when scheduling by hand.

Also: when the karigar is hired, an interview still to come is cleared (`interview: null`).

Nothing to change in the app: it already hides an empty note.
