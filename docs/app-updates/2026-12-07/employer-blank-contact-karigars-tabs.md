# Employer app, 7 Dec 2026: blank contact box, Karigars tabs, slim chips

QA round of 7 Dec 2026. One server change, the rest is app UI (already done in
`karigar-flutter-employer`, uncommitted).

## Server: `contact_defaults` is now empty

`GET /api/v1/employer/jobs/form-options` still returns `contact_defaults`, but
every value is empty:

```json
"contact_defaults": { "name": null, "designation": null, "company": null, "email": null, "email_verified": false, "address": null }
```

The employer fills in the whole contact (phone, name, designation, company,
email, address) on every new job. The key stays so older builds that read it
simply fill in nothing. The app no longer reads it, and no longer puts the
login phone into the contact number either. Editing a job still shows that
job's own contact. The web job form starts empty too.

## App UI (no API change)

- **Karigars tabs:** Applicants → Find → Database → Rejected. Opens on
  Applicants. (Indexes unchanged: 0 Find, 1 Database, 2 Applicants,
  3 Rejected; the default `initialTab` is now 2.)
- **Database tab:** one slim card, "Saved (N)" over
  "619 unlocks left · Renews 17 Dec 2026", built from `usage.remaining` /
  `usage.resets_at` of `GET /employer/contacts/database`. The separate plan
  card ("620 database unlocks per month") is gone.
- **Applicants tab empty:** "No applications yet. Karigars who apply to your
  jobs will appear here." (with filters: "No applications match your search or
  filters.")
- **Find / Rejected cards:** skill tags in a tighter box (`BrandChip(compact:
  true)`), same font size.
- **Manage Job:** All / Pending / Shortlisted / … chips in one scrollable row,
  slimmer.
