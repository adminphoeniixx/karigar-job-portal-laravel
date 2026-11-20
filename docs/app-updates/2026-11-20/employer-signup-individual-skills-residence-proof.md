# Employer app: sign-up for "Individual / Household", skills by industry, residence proof

Asked on 2026-11-20. This changes the 5-step sign-up wizard (step 2 for
individuals, step 4 for everyone, step 5 for individuals). The server side is
live after the next deploy. The database change has already run.

## Step 1/5: no change

"You are hiring as" is Business / Company, Contractor or Individual / Household.
It is sent as `hiring_as`: `business` | `contractor` | `individual`.

## Step 2/5: "Individual / Household" gets its own screen

Business and Contractor keep "Tell us about your business" (company name,
industry, company size). For **Individual / Household** show this instead:

- Heading: **Tell us about your work**
- Subheadline: **This helps us show you the right workers.**
- **Type of work** (one choice), from `GET /reference` → `individual_work_types`.
  Show each as its name with its `skills` in brackets:
  - Home Repair & Maintenance (Plumber, Electrician, Carpenter, Painter)
  - Construction & Renovation (Mason, Tile setter, Welder)
  - Household & Domestic Help (Driver, Gardener, Cook, Cleaner)
  - Event & Personal Work (Tailor, Decorator, Helper)
  - Other. When picked, show a text box labelled "Specify work type (optional)".
- **How often do you hire?** One choice, from `hiring_frequencies`: One-time work ·
  Occasional · Regular / Monthly. Make it required on this screen.
- No company name, no company size.

Save it like any step:

```json
PATCH /employer/profile
{ "hiring_as": "individual",
  "industry": "Other",                 // the type of work's name
  "industry_other": "Pest control",    // only with "Other"; optional, ≤100
  "hiring_frequency": "occasional" }   // one_time | occasional | regular
```

The type of work is saved in `industry`, so "Finish setup" counts it as the
industry. Picking anything but "Other" clears `industry_other`. The server
doesn't require `hiring_frequency` on "Finish setup", so app builds without
this screen keep working.

## Step 4/5: skills by the industry picked (everyone)

- Subheadline: **Select the skills you usually hire for. You can choose multiple.**
- Chips: `GET /reference` → `hiring_skills[<what step 2 picked>]`. That is the
  industry for a business or contractor, or the type of work for an individual.
  For "Other", or anything not in the map, use `hiring_skills["Other"]` (every
  skill).
- Last chip: **+ Other**. It opens a text box, and what is typed becomes one more
  picked chip (≤100 characters).
- Send the picked chips as `hiring_categories`, as before (≤20). The server drops
  blank and repeated entries.

These are trades (Plumber, Mason…), not the job categories used on job posts.
`hiring_categories` is shown on the profile ("Usually hiring for") and isn't
used to match karigars. Edit Business Profile should show the same chips.

## Step 5/5: Individual = personal proof + residence proof

For `hiring_as: individual`, verify with `business_type: individual`.
`GET /reference` → `verification.business_types` gives its documents:
`["aadhaar", "address_proof"]`. **PAN is no longer asked of individuals.**

- **Personal proof**: the Aadhaar section, as today: DigiLocker, or the number
  plus a photo. Under "I don't have this", the alternates now include
  **PAN card** (`aadhaar_alt_type: pan`).
- **Residence proof**: no number and no "I don't have this". Show a picker of
  `verification.documents[key=address_proof].proof_types`: Aadhaar card,
  Electricity bill, Water bill, Gas bill, Rent agreement, Voter ID, Passport,
  Ration card, Bank passbook. Then show an upload.
  - `address_proof_type`: a `key` from `proof_types`, required.
  - `address_proof_doc`: jpg / png / pdf, ≤5 MB. It is required unless one is
    already on record.
- Label `legal_name` "Full name (as on Aadhaar)".
- A person checks the residence proof, so an individual's answer is always
  `kyc.status: "pending"`, never verified on the spot (DigiLocker or not). The
  summary in `kyc.documents` has `proof_type` / `proof_type_label` for it.
- A build that still sends a PAN for an individual gets `422` on
  `address_proof_type` / `address_proof_doc`.

Full field list: [`employer-app-verification.md`](../../employer-app-verification.md).
Postman has "Submit business verification (individual, after DigiLocker)"
updated, with the real answer as its example.

## Profile answer

`GET /employer/profile` adds `industry_other`, `hiring_frequency` and
`hiring_frequency_label`. For an individual, `completion` no longer counts the
business name and GSTIN, so it can reach 100.

## Texts

| Where | English | Hindi |
|---|---|---|
| Step 2 heading | Tell us about your work | अपने काम के बारे में बताएं |
| Step 2 subheadline | This helps us show you the right workers. | इससे हम आपको सही कारीगर दिखा पाएंगे। |
| Label | Type of work | काम का प्रकार |
| Option | Home Repair & Maintenance | घर की मरम्मत और देखभाल |
| Option | Construction & Renovation | निर्माण और मरम्मत (रेनोवेशन) |
| Option | Household & Domestic Help | घरेलू काम में मदद |
| Option | Event & Personal Work | इवेंट और निजी काम |
| Option | Other | अन्य |
| Other's box | Specify work type (optional) | काम का प्रकार लिखें (ज़रूरी नहीं) |
| Label | How often do you hire? | आप कितनी बार काम पर रखते हैं? |
| Options | One-time work · Occasional · Regular / Monthly | एक बार का काम · कभी-कभी · नियमित / हर महीने |
| Step 4 subheadline | Select the skills you usually hire for. You can choose multiple. | जिन कामों के लिए आप आमतौर पर लोग रखते हैं, वे चुनें। एक से ज़्यादा चुन सकते हैं। |
| Last chip | + Other | + अन्य |
| Step 5 document | Residence proof | घर के पते का प्रमाण |
| Its picker | Proof you are sending | आप कौन सा प्रमाण भेज रहे हैं |

## Test it

On a new employer number (sign-up runs once), or with 9000000001 / OTP 1234
through Edit Business Profile:

- Step 1 Individual / Household. Step 2 shows "Tell us about your work". Pick
  Other, type "Pest control", and pick Occasional. `GET /employer/profile` then
  has `industry: "Other"`, `industry_other: "Pest control"` and
  `hiring_frequency: "occasional"`.
- Step 4 shows every skill. Add "+ Other" → "Water tank cleaning". It comes
  back in `hiring_categories`.
- Step 5: Aadhaar, plus Residence proof → Electricity bill with a photo. The
  answer is `201` and `pending`. Admin → KYC shows "Residence proof: Electricity
  bill" with the file.
