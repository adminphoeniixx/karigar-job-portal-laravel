# Employer app: sign-up step 5 needs a GST number or the business PAN on "Verify & Finish", nothing on "Skip for now"

Asked on 2026-11-20 with screenshots of sign-up step 5/5, "Verify your
business" (GST number (optional), Business PAN, upload, "Skip for now",
"Verify & Finish"). The server side is live after the next deploy. The
database change (`employer_profiles.pan_number`) has already run.

## What the employer gets

| Button | GST box | PAN box | Result |
|---|---|---|---|
| Verify & Finish | empty | empty | Stays on step 5, message #7 under the PAN box |
| Verify & Finish | empty | typed | The PAN is checked (#5), then it finishes |
| Verify & Finish | typed | empty | The GST number is checked (#1–#4), then it finishes |
| Verify & Finish | typed | typed | Both are checked, and they must agree (#6) |
| Skip for now | anything | anything | No check. Nothing from step 5 is sent. It finishes |

Check in the app first, with the same rules and messages as the server. Show
each message under its own box, keep them on step 5 and put the cursor in the
first wrong box.

The boxes take letters and digits only, in capitals: at most 15 for GST and 10
for PAN. Drop spaces and dashes as they are typed or pasted, rather than
cutting the text short. With a plain `maxLength: 15`, a pasted
"22 ABCDE 1234 F1ZA" loses its last characters.

## The checks

Remove spaces, dots and dashes and upper-case first. For each box, stop at its
first problem:

| # | Box | Problem | Message |
|---|---|---|---|
| 1 | GST | Not 15 characters | A GST number has 15 characters, like 22ABCDE1234F1ZA. |
| 2 | GST | Not the shape `^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$` | Enter the GST number in the format 22ABCDE1234F1ZA. |
| 3 | GST | First two digits aren't a state code: 01–38 except 25 and 28, or 97 | A GST number starts with a state code (01–38). Check the first two digits. |
| 4 | GST | 15th character isn't the check character (below) | This GST number is not valid. Check it for a typing mistake. |
| 5 | PAN | Not the shape `^[A-Z]{5}[0-9]{4}[A-Z]$` | PAN must be in the format ABCDE1234F. |
| 6 | GST | Both fine, but GST characters 3–12 ≠ the PAN | This GST number does not match the business PAN. |
| 7 | PAN | Both empty | Enter your business PAN, or a GST number. |

The check character (GSTN's own rule) catches one mistyped character, and
most swapped pairs, which the shape alone lets through:

```text
chars = "0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ"
sum = 0
for i = 0 … 13:
    v = indexOf(chars, gst[i]) × (i is even ? 1 : 2)
    sum = sum + (v div 36) + (v mod 36)        // whole-number division
valid when gst[14] == chars[(36 − sum mod 36) mod 36]
```

The mockup has all of it in JavaScript: `checkRegStep5()` and
`gstinProblem()` in `app-mockup/employer-app.html` (open `#reg5`).

Values to try:

| GST | PAN | Result |
|---|---|---|
| | | #7 |
| | `ABCDE1234F` | OK |
| | `ABCD1234F` | #5 |
| `22ABCDE1234F1ZA` | | OK (made up, passes every check) |
| `27AAPFU0939F1ZV` | | OK (the GST portal's sample) |
| `22abcde 1234 f1za` | | OK, sent as `22ABCDE1234F1ZA` |
| `22ABCDE1234F1Z5` | | #4 (the old example in our docs, its check character is A) |
| `27AAPUF0939F1ZV` | | #4 (two letters swapped) |
| `99ABCDE1234F1ZP` | | #3 |
| `22ABCDE1234F0ZA` | | #2 |
| `22ABCDE1234F1Z` | | #1 |
| `22ABCDE1234F1ZA` | `ABCDE1234F` | OK |
| `22ABCDE1234F1ZA` | `ABCDE1234G` | #6 |

## What to send

"Verify & Finish": `PATCH /employer/profile` with the last step's fields and
`finish`:

```json
{ "gstin": "22ABCDE1234F1ZA",   // the GST box; leave it out when empty
  "pan_number": "ABCDE1234F",   // the Business PAN box; leave it out when empty
  "finish": true }
```

"Skip for now": don't send `gstin`, `pan_number` or `finish`.

## What the server does

- **`pan_number`** (new) is optional and must have the `ABCDE1234F` shape.
  Spaces and dashes are dropped and it is saved in capitals, encrypted.
  `GET /employer/profile` returns it, to the employer only. `""` or `null`
  clears it.
- **`gstin`** gets checks 1–4. It is saved without spaces or dashes, in
  capitals.
- **Both together** must agree (#6). The error goes on `gstin` when both are
  sent. When only one is sent, it is compared with the other as saved, and the
  error goes on the one that was sent.
- **`finish: true`** for `hiring_as` business or contractor, while verification
  is on (`features.verification_enabled`), needs `gstin` or `pan_number`, sent
  now or saved. Otherwise it is `422`,
  `errors.pan_number: ["Enter your business PAN, or a GST number."]`. This
  rule doesn't apply to individuals, whose step 5 is Aadhaar + residence
  proof. It doesn't apply with verification off either, when the app hides
  step 5.
- **Older builds:** "Finish setup" for a business with neither now gets that
  `422`. "Skip for now" still works.
- **`completion`:** a business's PAN counts in place of the GSTIN.
- **`POST /employer/kyc`** (Business Verification) checks a GSTIN the same way
  (1–4). It keeps its own PAN message: "This GSTIN does not belong to the PAN
  given above."
- **`GET /reference` → `verification.documents[key=gst]`:** `pattern` is the
  stricter one above, and `hint` is `22ABCDE1234F1ZA` (it was
  `22ABCDE1234F1Z5`, which now fails). Use the hint as the placeholder.
- **A wrong GST number already saved** comes back as an error the next time
  Edit Business Profile sends it. Only the test account 9000000001 has one, and
  it is made up.

The upload on this screen isn't part of this change. The profile has no file
for it; document photos go with Business Verification (`POST /employer/kyc`).

## Texts

| # | English | Hindi |
|---|---|---|
| 1 | A GST number has 15 characters, like 22ABCDE1234F1ZA. | GST नंबर 15 अक्षरों का होता है, जैसे 22ABCDE1234F1ZA। |
| 2 | Enter the GST number in the format 22ABCDE1234F1ZA. | GST नंबर इस तरह लिखें: 22ABCDE1234F1ZA |
| 3 | A GST number starts with a state code (01–38). Check the first two digits. | GST नंबर राज्य कोड (01–38) से शुरू होता है। पहले दो अंक जांचें। |
| 4 | This GST number is not valid. Check it for a typing mistake. | यह GST नंबर सही नहीं है। टाइपिंग की गलती जांचें। |
| 5 | PAN must be in the format ABCDE1234F. | PAN इस तरह होना चाहिए: ABCDE1234F |
| 6 | This GST number does not match the business PAN. | यह GST नंबर इस बिज़नेस PAN से मेल नहीं खाता। |
| 7 | Enter your business PAN, or a GST number. | बिज़नेस PAN डालें, या GST नंबर। |
| Placeholders | 22ABCDE1234F1ZA · ABCDE1234F | 22ABCDE1234F1ZA · ABCDE1234F |

## Test it

On step 5 (or the mockup, `app-mockup/employer-app.html#reg5`):

- Leave both boxes empty → "Verify & Finish" → message #7 under the PAN box.
- Type PAN `ABCDE1234F` only → it finishes. `GET /employer/profile` has
  `pan_number: "ABCDE1234F"`.
- Type GST `22ABCDE1234F1Z5` → message #4. Change the last character to `A` →
  it finishes.
- Type GST `22ABCDE1234F1ZA` with PAN `ABCDE1234G` → message #6.
- Type `abc` in a box → "Skip for now" → it finishes, with no message.
- Postman: `PATCH /employer/profile` with the earlier steps, `"finish": true`
  and neither number → `422` with message #7.
