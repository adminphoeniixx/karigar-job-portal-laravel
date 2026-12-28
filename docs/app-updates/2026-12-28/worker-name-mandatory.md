# Worker app: the karigar's own name is compulsory (28 Dec 2026)

50 of 116 karigars were still "Karigar 8379": they left sign-up before the location step, the first one that saved.

**Server**
- `PATCH /worker/profile`: `name` can not be empty, one letter, a phone number, an email or the stand-in
  "Karigar 1234" (422 on `name`). `name` and `gender` may now be saved without `state` / `city`; `skills` still needs them.
- `POST /auth/otp/verify`: `needs_registration` is also `true` while the name is the stand-in.
- `POST /jobs/{job}/apply` without a real name: 422, `code: "name_required"`, with a message to show.

**App (done in the worker app)**
- Sign-up: the first step saves name and gender at once.
- Opening the app with the stand-in name shows the sign-up form again.
- Edit profile leaves the stand-in name out of the box and does not save without a name.
