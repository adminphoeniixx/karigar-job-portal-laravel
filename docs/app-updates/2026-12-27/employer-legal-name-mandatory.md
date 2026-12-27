# Employer app: business name and legal name are mandatory

An employer's company was saved as their email address and had no legal name.
The website now requires both. The employer app has the same since 27 Dec 2026 (branch `app-fixes-2026-11-28`); what follows is how it works.

## 1. Add a "Legal name" box

On sign-up step 2 (Business and Contractor only, not Individual) and in Edit
profile, under the business name:

- Label: **Legal name \***
- Hint: "As printed on your GST certificate or PAN card."
- Optional shortcut: "Same as business name" copies the business name in.
- Required, 2 to 150 characters. Stop Continue / Save while it is empty.

Send and read it as `legal_name` on `PUT|PATCH /employer/profile` and
`GET /employer/profile`.

## 2. Show the new errors

`422` under the matching box:

| Field | When |
|---|---|
| `company_name`, `legal_name` | The value is an email, a phone number or a link |
| `legal_name` | KYC is verified and the name was changed. Make the box read-only when `verified` is true and `legal_name` is set |

## 3. Not enforced by the API yet

`finish: true` does **not** fail when `legal_name` is missing, because the
builds people have now have no box for it and could not finish sign-up. Tell us
once the new build is out and older ones are blocked, and we will require it.
Until then, an employer who signed up in the app without it is asked for it
when they open the website, and on the KYC form.
