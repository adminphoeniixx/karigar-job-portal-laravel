# Area on Edit profile, checks after an admin decided, drafts before leaving

- **Edit profile has "Area / locality"** under state and city, with the list
  from `GET /reference/areas` and free text. Send it as `area` on
  `PUT /employer/profile` (`null` clears it). A new state or city empties it.
  It is part of the company address offered on Post Job, so an old area stayed
  there after the address was changed.
- **`kyc.documents[].check` is `null` once an admin has approved or rejected**
  what the automatic check could not settle, so "Our team will check this" is
  not shown on a verified account. No app change needed.
- **A job refused at Post is saved as a draft before the app opens KYC, the
  plans or AI credits.** The server still answers 422; the app sends the same
  body with `status: draft` and updates that draft on the next try.
