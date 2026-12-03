# Employer app: who rejected and why, Shortlist again, Reschedule (3 Dec 2026)

## Server

### Reject with a reason

`PATCH /api/v1/employer/applicants/{id}/status` takes two optional fields with `status=rejected`:

| Field | Values |
|---|---|
| `reason` | `skills_mismatch`, `less_experience`, `wage_too_high`, `too_far`, `not_reachable`, `position_filled`, `other` |
| `note` | free text, up to 500 characters |

Any other `reason` gives a 422. Both fields are optional, so older builds keep working.

### Rejection on every applicant

Every applicant payload now has `rejection`. It is null unless the applicant is rejected:

```json
"rejection": {
  "by": "employer",
  "reason": "skills_mismatch",
  "label": "Skills don’t match",
  "note": "Tiler, we need a plumber",
  "at": "2026-12-03T11:53:40+00:00"
}
```

- `by: "ai"` comes from two places:
  - the AI auto-reject: `reason: "ai_low_match"`, note like "AI match 28%: …";
  - a karigar who ruled themselves out on the AI screening call: `ai_not_interested` or `ai_already_placed`, with the call summary as the note.
- Rejections from before 3 Dec have `by: null`.
- The karigar's API never carries the reason. They are only told they were not selected.

### Shortlist again

`POST /employer/applicants/{id}/shortlist` on a rejected applicant still undoes the rejection, and the `rejection` block clears. Any move out of rejected clears it, hire included.

### Reschedule

`POST /employer/applicants/{id}/interview` on an applicant who already has an interview now:
- replies "Interview rescheduled. The karigar has been told the new time.";
- sends the karigar "Interview time changed": `Interview for "<job>" moved from <old> to <new>.` The data has `rescheduled: true` and `previous_interview_at`;
- re-arms the interview-day reminder for the new time. A reminder call booked for the old time cancels itself.

## App (done in karigar-flutter-employer)

- **Reject sheet:** reject (✕) opens a sheet with the reason chips and an optional note ("Other" needs the note). It says only the employer sees the reason.
- **Rejected cards:** they show "Rejected by AI · Low AI match" or "Rejected by you · Skills don't match", with the note, above "Shortlist again". AI rejections add "Think the AI got it wrong? Shortlist them again." Old rejections (`by` null) show no panel.
- **Interview cards:** they show the slot, mode and note, with **Reschedule** (date → time, prefilled, keeps the mode and note) next to Cancel interview. The interview time is read as typed (IST wall-clock), never converted.
- **Strings:** new text in Hindi and Hinglish.

## Web panel (same as the app)

- **Applicants page:** Reject opens a modal with the same reason chips and note ("Other" needs the note). Rejected cards show the same "Rejected by AI / you · reason" panel, and the button says **Shortlist again**.
- **Interviews:** the web had no way to set an interview by hand before. It now has **Schedule interview** on open applicants, and **Reschedule** + **Cancel interview** under a booked one. The modal is prefilled with the time, mode and note.
- **Routes:** `POST /employer/applications/{id}/interview` (book or move) and `DELETE` on the same URL (cancel). `PATCH /employer/applications/{id}` takes `reason` and `note` like the API.
- **One code path:** the app API and the web both use `App\Services\InterviewScheduling`, so the karigar gets the same "Interview time changed" message from either.
- **Job edit message:** after editing a live job, the web toast now says the same as the app: "Changes saved. We’ll notify you once the updated job goes live."
