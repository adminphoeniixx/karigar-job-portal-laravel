# Employer app: AI Interviews rows carry the call length

**Date:** 2026-11-26 · **App:** employer · **Server change:** `GET /employer/ai-interviews`

Each row now has `duration_seconds`:

```json
{
  "id": 88,
  "outcome": "interested", "outcome_label": "Interested",
  "summary": "...",
  "credits_charged": 3,
  "duration_seconds": 134,
  "has_conversation": true,
  ...
}
```

It is `null` when the call never connected (no answer, busy, failed, not yet
placed). Show "2 min 14 s" when it has a value. When it is `null`, show nothing,
never "0 min 0 s".
