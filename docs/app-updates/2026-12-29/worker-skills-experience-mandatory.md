# Worker app: every sign-up answer is compulsory (29 Dec 2026)

**Server**, `PATCH /worker/profile` (422 on the field, with a message to show)
- `skills`: at least one skill besides the category. `["Tailoring"]` alone is refused, `["Tailoring", "Cutting"]` is fine.
- `experience_years`: needed with `skills` until it is saved once. `0` is a valid answer (new to the work).
- `email`, `gender`, `area`, `education`, `spoken_languages`, `expected_wage`: may be left out of a request, but can not be sent empty.
- Requests without these fields (a switch, the first sign-up steps) save as before.

**App (done in the worker app)**
- Sign-up asks for email, area, education (no longer preselected), a skill, experience and expected salary before going on.
- Edit profile does not save without them. Both show "New to this work? Enter 0." under the experience.
- Karigars who signed up earlier are not locked out; they are asked when they next save their profile.
