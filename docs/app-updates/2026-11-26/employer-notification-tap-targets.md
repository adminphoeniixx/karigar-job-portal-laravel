# Employer app: notification rows say what a tap opens

**Date:** 2026-11-26 · **App:** employer · **Server change:** `GET /notifications`

Push messages already carried `screening_call_id`, `job_listing_id` and
`conversation_id`, but the list in the Notifications screen did not. So a tap
on an "AI call finished" row opened the job instead of the call.

Every row now has the same ids the push has (`null` when not relevant):

```json
{
  "id": "9b1c…", "type": "screening.completed",
  "title": "...", "message": "...",
  "application_id": 412,
  "screening_call_id": 88,
  "job_listing_id": 12,
  "conversation_id": null,
  "url": "/employer/jobs/12/applicants",
  "read": false, "created_at": "...", "created_ago": "2 hours ago"
}
```

Route a tap the same way as a push tap:

| field set | open |
| --- | --- |
| `screening_call_id` | View conversation (`GET /employer/screening-calls/{id}`) |
| `conversation_id` | that chat |
| `job_listing_id` | that job's applicants / Manage Job |
