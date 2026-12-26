# Karigar app: pushes an admin sends by hand now open a screen

**Date:** 26 Dec 2026 · **Work needed:** none for today's build. Read the two notes below.

A push from Admin → Push Notifications used to come as `admin.broadcast`, and a tap only opened the
app, whatever link the admin had typed. The admin now chooses what a tap opens, and the server sends a
type the app already handles:

| Admin chooses | `data.type` | `data.url` | Opens |
|---|---|---|---|
| The KYC screen | `kyc.reviewed` | `/kyc` | KYC |
| One job | `job.posted` | `/jobs/{id}` | that job (the id is read from the url) |
| The app | `admin.broadcast` | none | only the app |

## Notes

- A `kyc.reviewed` push is no longer always a KYC result: it can be a reminder to send the documents.
  Never show "You are verified" from the type alone. Read the state from `GET /api/v1/kyc`.
- An admin can now change the title and message of the automatic KYC result push, so show both as they
  arrive.
- As before, a push sent by hand is not kept in the alerts list, so there is no row to mark read.
