# Worker app: OTP sign-in and app version (27 Dec 2026)

Live logs: everybody who failed again and again had tapped **Resend OTP** first. The new SMS had a new code,
so the late first SMS was "wrong", in English, and tapping Verify on it again and again locked the number.
On a phone the keyboard also covered the Verify button, so four digits looked like they did nothing.

**Server (works for every app build)**
- Resend sends the same code again for 15 minutes.
- The same wrong code counts as one try. 8 different wrong codes still lock the number.
- `422` on `otp` is in the app's language: send `X-Locale: hi | hinglish | mr | bn | ta | te | gu | en`. Without it this app gets Hindi.
- An employer's number is refused here and told to use the Super Karigar Employer app.
- `GET /app/update`: `store_url` is this app's Play Store page until another link is saved in Admin → Settings.

**App (done in the worker app)**
- The fourth digit, typed or filled in from the SMS, verifies at once. ✓ on the number keyboard sends the OTP.
- A wrong code empties the boxes, and a second tap while it is checking does nothing.
- The update check sends the installed version (it always sent 1.0.0, so the "Update" box would never have gone away),
  and Settings shows it.
- Raise "Latest version" in Admin → Settings → Mobile apps only once a build with this change is on the Play Store.
