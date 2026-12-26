# Employer app: pushes an admin sends by hand

**Date:** 26 Dec 2026 · **Work needed:** none for today's build. Read the two notes below.

Until now an admin could send a push to karigars only. Admin → Push Notifications can now send one
to **employers** too: all of them, one person, a city, a category, or everybody at one point of
their KYC (not done, document missing, rejected, waiting for review, verified).

The admin also chooses what a tap opens. The app opens a screen by the push's `type`, so the server
sends a type the app already handles:

| Admin chooses | `data.type` | `data.url` | Opens |
|---|---|---|---|
| The KYC screen | `kyc.reviewed` | `/kyc` | `KycScreen` |
| Plans | `plan.reminder` | `/plans` | `PlansScreen` |
| The app | `admin.broadcast` | none | only the app |

## Notes

- A `kyc.reviewed` push is no longer always a KYC result: it can be a reminder to send the documents.
  Never show "You are verified" from the type alone. Read the state from `GET /api/v1/employer/kyc`.
- An admin can now change the title and message of the automatic KYC result push, so show both as they
  arrive.
- As before, a push sent by hand is not kept in the notifications list, so there is no row to mark read.
