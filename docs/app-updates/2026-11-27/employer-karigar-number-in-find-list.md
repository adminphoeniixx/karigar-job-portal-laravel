# Employer app: unlocked karigars in the Find list now carry their number

**Date:** 2026-11-27 · **App:** employer · **Server change:** `GET /employer/workers` (each row's `phone`)

An unlocked karigar's `phone` in the Find list used to be the *profile* phone only. Most karigars never fill that in (it is an optional override), so the row came back with `contact_unlocked: true` and `phone: null`. The app then showed "Contact unlocked" with no number and no Call or WhatsApp button.

The row now falls back to the karigar's login phone, the same rule the profile page (`GET /employer/workers/{id}`) already used:

```json
{ "id": 1308, "contact_unlocked": true, "phone": "8799907721", ... }
```

Nothing to change in the app. Keep showing the number and the contact buttons whenever `phone` is set. `phone` is still `null` while the contact is locked.
