# GST is optional in business verification

For every business type, an employer without a GST can now finish the
verification. Everything else (Aadhaar, PAN, their photos) stays as it was.

## What to send: `POST /employer/kyc`

- No GST: leave `gstin` and `gst_doc` out, or send `gst_missing=1` alone.
- A GST number given: its certificate (`gst_doc`) is still required, unless it
  was fetched through DigiLocker, and it must match the PAN.
- Another business proof (Udyam and the like) may still be sent with
  `gst_missing=1` + `gst_alt_type`, `gst_alt_number`, `gst_alt_doc`. Send all
  three or none.

A submission without a GST is checked by an admin, except (since 30 Dec 2026) a
sole proprietorship whose Aadhaar and PAN both came through DigiLocker: that one
answers `kyc.status: verified` at once.

## What comes back

- `GET /reference` → `verification.documents[].optional`: `true` for `gst`.
- `GET /employer/kyc` → `optional_documents: ["gst"]`, and `not_given: true` on
  the GST entry of `kyc.documents` when it was left out.

## App

- The GST card says "(optional)" and has "I don't have a GST".
- The last sign-up step has the same tick: it closes the GST box and asks for
  the business PAN.
- Older builds still ask for a GST number or another proof: this needs a new build.
