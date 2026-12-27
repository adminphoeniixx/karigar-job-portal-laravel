# Employer app: verify GST through DigiLocker

The employer types their GSTIN, signs in to DigiLocker and the GST record comes
straight from GSTN. No GST certificate photo is needed after that. Same steps as
the Aadhaar button you already have.

## 1. Show the button

`GET /employer/kyc` now also returns:

```json
"digilocker_gst": {
  "available": true,
  "consent_text": "I provide my consent to share my Aadhaar Number, …",
  "verified": false,
  "gstin": null, "legal_name": null, "trade_name": null,
  "address": null, "business_type": null, "verified_at": null
}
```

- Show **Verify GST with DigiLocker** in the GST section when `available` is true
  and "I don't have this" is off.
- Above it, a checkbox with `consent_text`, word for word (a DigiLocker rule).
  Keep the button disabled until it is ticked and a GSTIN is typed.

## 2. Start

`POST /employer/kyc/digilocker/gst`

```json
{ "gstin": "08AABCJ1234K1Z?", "consent": true, "business_type": "private_limited" }
```

`201` → `{ reference, authorization_url, return_url_prefix, expires_in_minutes }`.
`422` → `errors.gstin` / `errors.consent`. `404` → switched off, hide the button.
At most 10 starts an hour.

Open `authorization_url` in the in-app browser and close it when it reaches a URL
starting with `return_url_prefix`.

## 3. Result

`GET /employer/kyc/digilocker/{reference}` (same call as Aadhaar), with two new fields:

| Field | Meaning |
|---|---|
| `document` | `gst` or `aadhaar` |
| `gst` | `{ gstin, trade_name, address }` when GST passed, else `null` |

- `passed`: green "GST verified" with `name` (the legal name). Fill Legal name with it.
  `gst_doc` is **not required** when submitting this same GSTIN (for 30 days).
- `invalid` / `error`: show `message`; the employer uploads the certificate as before.

A company still waits for our team after submitting: its PAN is checked by hand.
