# Worker app: notification rows say what a tap opens

**Date:** 2026-11-26 · **App:** worker · **Server change:** `GET /notifications`

Push messages already carried `job_listing_id` and `conversation_id`, but the
Alerts list did not, so a tap on a row could not open the same screen a push
tap opens.

Every row now has the same ids the push has (`null` when not relevant):

```json
{
  "id": "9b1c…", "type": "job.invite",
  "title": "...", "message": "...",
  "application_id": null,
  "screening_call_id": null,
  "job_listing_id": 57,
  "conversation_id": null,
  "url": "/jobs/57",
  "read": false, "created_at": "...", "created_ago": "2 hours ago"
}
```

Route a tap the same way as a push tap:

| field set | open |
| --- | --- |
| `conversation_id` | that chat |
| `application_id` | that application (and its hire offer) |
| `job_listing_id` | the job page |

`screening_call_id` is for the employer app; the worker app can ignore it.
