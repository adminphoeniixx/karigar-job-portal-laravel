# Worker app: DigiLocker on the last sign-up step (28 Dec 2026)

None of the 23 karigars with a KYC had used DigiLocker: sign-up only asked for the number and a photo, and
the button was hidden once a KYC was waiting. No endpoint changed.

**App (done in the worker app)**
- Sign-up, last step: "Verify with DigiLocker" first (`POST /kyc/digilocker`, web view, `GET /kyc/digilocker/{reference}`),
  the number and photo under it. The profile is saved before DigiLocker opens.
- KYC screen: the button also shows while the KYC is `pending`; a finished DigiLocker verifies it at once.
