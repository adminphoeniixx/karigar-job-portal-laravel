# GST: kept on a resubmission, and the PAN filled in from it

Follows [GST is optional](../2026-12-29/employer-gst-optional.md). No new fields.

- `POST /employer/kyc` with an empty `gstin` and no `gst_missing`, when a GST
  certificate is already on file: the GST on file is kept. Before, the number
  and the certificate were removed without a word. To take the GST off, send
  `gst_missing=1`.
- `verification_required` message: "Verify your business to post jobs. GST is
  not compulsory. …" (it said "(PAN / GST)", which read as if GST was needed).
- A sole proprietorship without a GST is `verified` at once when its Aadhaar and
  PAN both came through DigiLocker and the names agree. No app change needed.

## App (1.0.5+27)

- Last sign-up step: when only a GST number is typed, its PAN (characters 3-12)
  is filled in on the documents form.
- The line under the boxes now says that the PAN card is needed in the next
  step and the GST is not.
- "I don't have a GST" is only in builds made after 29 Dec 2026, 20:30.
