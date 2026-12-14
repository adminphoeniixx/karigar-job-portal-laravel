# Worker app: language reaches the account, Update always opens a store, untranslated screens (14 Dec 2026)

No server change. All fixes are in the worker Flutter app (uncommitted).

| What was wrong | Fix |
| --- | --- |
| A language picked on the login screen (or the Hindi default) stayed on the phone. The account kept `locale = en`, so alerts and pushes came in English while the app was in Hindi. Seen on live: the test worker's server locale was `hinglish` while the app showed English. | After every OTP sign-in the app sends `POST /locale` with the app language, and on app start it sends it once if the server doesn't have it yet (`app_locale_on_server` in SharedPreferences). Verified on the phone against live: server `hinglish`, app English → server `en` after opening the app. |
| "New version available" → **Update** did nothing, because `store_url` is empty in Admin → Settings → Mobile apps on live. | With no store link, Update opens the Play Store page `com.superkarigar.workerapp` (Android). Setting the store link in Admin still wins. |
| About 50 lines stayed English in every language: maintenance and update screens, KYC (Type Aadhaar number, I don't have this, upload labels, DigiLocker errors), resume buttons (View PDF, Edit in AI builder), "Complete KYC", location messages, network errors, sign-up Aadhaar hints. | Added to `extra_translations.dart` in hi, hinglish, mr, ta, te, bn. Raw `Text` widgets on these screens now go through `AppText`. |
| Delete account dialog: Hindi showed Roman Hinglish and Hinglish showed English. | Each language gets its own text (application count line + main warning). |
| "Uploaded 1 week ago" (resume) and "Last used …" (Login & security) kept the time in English. | The time goes through the translator too. |
| Edit Profile travel radius jumped from 5 km to 15 km. | 10 km added. |

Tests: new `test/qa_1214_test.dart`; worker suite 82 green, analyzer clean.
