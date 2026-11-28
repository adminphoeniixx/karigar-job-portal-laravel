# Worker app: closed jobs on Applied, distance on search results, alert wording

**Date:** 2026-11-27 · **App:** worker · **Server change:** `GET /worker/applications`, `GET /jobs` (search), application alerts, offer address

## 1. `job.closed` on each application

```json
"job": { "id": 173, "title": "Electrician QA Test Chennai", "closed": true, ... }
```

`true` when the employer closed the job or its end date has passed. Show a "Job closed" tag next to the status. The card used to look like a live job.

Also: a shortlisted application is still `status: "pending"`. When `tracking_steps` has `shortlisted` = `done`, show the badge as **Shortlisted**, not "Pending".

## 2. `distance_km` on search results

A search (`q`, `state`, `city`, `category` or `skill`) now returns `distance_km` on each job, like the plain feed. It is measured from the same point the feed uses: the karigar's picked feed location, else `lat`/`lng` from the request, else their profile pin. So it comes even when the app sends no position. It is `null` for a job with no map pin, or when the karigar has no location at all. Show it the same way as in the feed ("923 km away").

## 3. What "Jobs near …" is near

`GET /worker/dashboard` → `feed_location.mode` is now the real source of the distances: `chosen` (a place the karigar picked, with `label`), `current` (the phone's `lat`/`lng`), `profile` (their profile pin), `city`, or `none`. It used to say `current` even with location off. `GET /jobs` → `feed.location` already carried the same values. Show "Your profile location" / "Your city" instead of "Current location" for `profile` / `city`.

## 4. Wording

- Status alerts say "was rejected" / "was accepted", in lower case. They used to say "was Rejected".
- The offer `address` no longer repeats the city: it was "12 Anna Salai, Chennai, Chennai, Tamil Nadu", now "12 Anna Salai, Chennai, Tamil Nadu".

No other field changed.
