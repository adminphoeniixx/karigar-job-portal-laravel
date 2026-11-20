# Employer app: GST number checked on "Verify & Finish", never on "Skip for now"

Asked on 2026-11-20 with a screenshot of sign-up step 5/5, "Verify your
business" (GST number (optional), Business PAN, upload, "Skip for now",
"Verify & Finish"). The server side is live after the next deploy.

## What the employer gets

- **GST number stays optional.** An empty box with "Verify & Finish" is fine.
- **Something typed + "Verify & Finish":** check it in the app first. When it
  is wrong, show the message under the box, keep them on step 5 and put the
  cursor in the box. Don't call the server.
- **"Skip for now":** no check at all, whatever is in the box. Don't send the
  GST number, PAN or file typed on this step, and don't send `finish`
  (as before).

The box: letters and digits only, in capitals, at most 15. Drop spaces and
dashes as they are typed or pasted, rather than cutting the text at 15. With a
plain `maxLength: 15`, a pasted "22 ABCDE 1234 F1ZA" loses its last
characters.

## The check (the same as the server's)

Remove spaces, dots and dashes, upper-case, then stop at the first problem:

| # | Problem | Message |
|---|---|---|
| 1 | Not 15 characters | A GST number has 15 characters, like 22ABCDE1234F1ZA. |
| 2 | Not the shape `^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$` | Enter the GST number in the format 22ABCDE1234F1ZA. |
| 3 | First two digits aren't a state code: 01–38 except 25 and 28, or 97 | A GST number starts with a state code (01–38). Check the first two digits. |
| 4 | 15th character isn't the check character (below) | This GST number is not valid. Check it for a typing mistake. |
| 5 | Business PAN typed (10 characters) and GST characters 3–12 ≠ that PAN | This GSTIN does not belong to the PAN given above. |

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

The mockup has it in JavaScript: `gstinProblem()` in
`app-mockup/employer-app.html` (open `#reg5`).

Values to try:

| Typed | Result |
|---|---|
| `22ABCDE1234F1ZA` | OK (made up, passes every check) |
| `27AAPFU0939F1ZV` | OK (the GST portal's sample) |
| `22abcde 1234 f1za` | OK, sent as `22ABCDE1234F1ZA` |
| `22ABCDE1234F1Z5` | #4: the old example in our docs, its check character is A |
| `27AAPUF0939F1ZV` | #4: two letters swapped |
| `99ABCDE1234F1ZP` | #3 |
| `22ABCDE1234F0ZA` | #2 |
| `22ABCDE1234F1Z` | #1 |

## What the server does

- `PATCH /employer/profile` → `gstin`: optional. A non-empty one gets checks
  1–4, otherwise `422`, `errors.gstin: ["<message>"]`. It is saved without
  spaces or dashes, in capitals. `""` or `null` clears a saved one, so on skip
  send nothing.
- `POST /employer/kyc` → `gstin`: checks 1–4, then #5. Only one message comes
  back at a time.
- `GET /reference` → `verification.documents[key=gst]`: `pattern` is the
  stricter one above and `hint` is `22ABCDE1234F1ZA` (it was `22ABCDE1234F1Z5`,
  which now fails). Use the hint as the placeholder.
- A wrong GST number already saved comes back as an error the next time Edit
  Business Profile sends it. The employer fixes it or empties the box. Only the
  test account 9000000001 has one, and it is made up.

## Texts

| Where | English | Hindi |
|---|---|---|
| #1 | A GST number has 15 characters, like 22ABCDE1234F1ZA. | GST नंबर 15 अक्षरों का होता है, जैसे 22ABCDE1234F1ZA। |
| #2 | Enter the GST number in the format 22ABCDE1234F1ZA. | GST नंबर इस तरह लिखें: 22ABCDE1234F1ZA |
| #3 | A GST number starts with a state code (01–38). Check the first two digits. | GST नंबर राज्य कोड (01–38) से शुरू होता है। पहले दो अंक जांचें। |
| #4 | This GST number is not valid. Check it for a typing mistake. | यह GST नंबर सही नहीं है। टाइपिंग की गलती जांचें। |
| #5 | This GSTIN does not belong to the PAN given above. | यह GST नंबर ऊपर दिए गए PAN का नहीं है। |
| Placeholder | 22ABCDE1234F1ZA | 22ABCDE1234F1ZA |

## Test it

On step 5 (or the mockup, `app-mockup/employer-app.html#reg5`):

- Type `22ABCDE1234F1Z5` → "Verify & Finish" → message #4 under the box. Change
  the last character to `A` → it finishes.
- Type `22ABCDE1234F1ZA` with Business PAN `ABCDE1234G` → message #5.
- Type `abc` → "Skip for now" → it finishes, with no message.
- Leave the box empty → "Verify & Finish" → it finishes.
- Postman: `PATCH /employer/profile` with `{"gstin": "22ABCDE1234F1Z5"}` →
  `422` with message #4.
