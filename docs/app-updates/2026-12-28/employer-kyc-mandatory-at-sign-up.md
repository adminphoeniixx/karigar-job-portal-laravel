# Employer app: the documents are the last step of sign-up, no "Skip for now"

A new employer finishes sign-up by sending the documents (`POST
/employer/kyc`): those of the business type, or a household's personal and
residence proof. Sent is enough: the app opens, an admin checks them after.
Posting a job still waits for the approval, as before.

## What the server says

- `GET /auth/me` and `POST /auth/otp/verify` → `user.kyc_needed`: `true` until
  the documents are sent. Open sign-up on its last step while it is `true`,
  also when `hiring_as` is already set (the form was filled on the website):
  take the answers from `GET /employer/profile`.
- `GET /employer/kyc` → `kyc_needed`: the same. `false` with `kyc: null` means
  nothing is asked (KYC switched off, or an older account): finish without it.
- Not sent for team members: they are never asked.

## Saving the profile after the documents

`POST /employer/kyc` sets the legal name and the GST number. Leave `legal_name`,
`gstin` and `finish` out of the `PUT /employer/profile` that follows: a verified
legal name cannot be changed there and a different one is refused (`422`).

Accounts made before 28 Dec 2026, 5 PM IST (`EMPLOYER_KYC_AT_SIGN_UP_SINCE`)
with a finished form are never held back.

## "I don't have this"

With no skip, a business without a GST number needs the way the website has:
a toggle on every numbered document that sends `{doc}_missing: 1`,
`{doc}_alt_type` (a key of that document's `alternates` in `/reference`),
`{doc}_alt_number` and `{doc}_alt_doc` instead. The app has it again.
