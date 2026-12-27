# Worker app: state and city are compulsory (27 Dec 2026)

45 of 102 karigars had no location: sign-up saved everything only on its last step, and whoever closed
the app halfway was let in the next time.

**Server**
- `POST /auth/otp/verify`: `needs_registration` is now also `true` for a karigar without a state, a city or
  skills, not only for a new account.
- `PATCH /worker/profile`: `state` and `city` can no longer be emptied. While they are missing, a save that
  sends `name` or `skills` must send them too (422 on `state` / `city`).
- `POST /jobs/{job}/apply` without a location: 422, `code: "location_required"`, with a message to show.

**App (done in the worker app)**
- Sign-up: Continue checks the step on screen. The location step saves name, gender, state and city at once.
- Opening the app with sign-up unfinished shows the sign-up form again, filled with what was saved.
- Edit profile does not save without a state and city.
