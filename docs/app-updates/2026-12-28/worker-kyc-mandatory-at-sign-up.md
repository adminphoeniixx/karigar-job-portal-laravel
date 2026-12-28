# Karigar app: KYC is the last step of sign-up, no "Skip for now"

A new karigar finishes sign-up with one of the two:

- **DigiLocker** (`POST /kyc/digilocker`): verified at once.
- **Aadhaar number and its photo** (`POST /kyc` with `aadhaar_number` and
  `aadhaar_doc`): sent is enough, the app opens and an admin checks it.

## What the server says

- `GET /worker/profile` → `data.kyc_needed`: `true` until the KYC is sent.
  Open the sign-up form on its last step while it is `true`. `false` (KYC
  switched off, or an account from before this rule): do not ask.
- `POST /auth/otp/verify` → `needs_registration` is `true` for these too.
- `POST /kyc` during sign-up answers 422 on `aadhaar_doc` without the photo,
  whatever `reference.verification.photo_required.worker` says.

Accounts made before 28 Dec 2026, 3:30 PM IST
(`WORKER_KYC_AT_SIGN_UP_SINCE`) with a finished form are never held back.
