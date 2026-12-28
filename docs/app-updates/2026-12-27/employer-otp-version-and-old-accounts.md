# Employer app: OTP, app version, loading, and names from older accounts (27 Dec 2026)

**Server (works for every app build)**
- Resend sends the same code again for 15 minutes. The same wrong code counts as one try.
- `422` on `otp` is in the app's language: send `X-Locale`. A karigar's number is refused here and told to use the Super Karigar app.
- `GET /app/update`: `store_url` is this app's Play Store page until another link is saved in Admin → Settings.
- `POST /employer/kyc`: an email, phone number or link as `legal_name` is a `422`, and so is an `aadhaar_number` with a wrong check digit.
- `user.legal_name` on `/auth/me` and OTP verify, for the owner only. A team member gets the owner's `company_name` and `hiring_as`.

**App (done in the employer app)**
- An account made before the legal name was compulsory is asked for its business name and legal name once, before
  the dashboard, as on the website. An individual and team members are never asked.
- Requests stop after 30 seconds (90 with a file) with a message, instead of loading for ever.
- "New version available" always has an Update button, and the check sends the installed version. Settings shows it.
- A wrong OTP empties the boxes.
- "+91 98765 43210" pasted or typed into a phone box (sign-in, team member, job contact) keeps the ten digits. It lost the last two.
- Edit profile has "Address / landmark" (`address` on `PATCH /employer/profile`), as on the website.
- Version 1.0.4+26: the Play Store has 1.0.3.
- Raise "Latest version" in Admin → Settings → Mobile apps only once a build with this change is on the Play Store.
