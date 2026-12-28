# Worker app: Aadhaar photo, phone numbers, salary filter (27 Dec 2026)

13 of the first 21 karigars had sent an Aadhaar number and no photo of the card, so an admin had nothing to check.

**Server (works for every app build)**
- `POST /kyc`: an `aadhaar_number` whose check digit is wrong is a `422` on `aadhaar_number`, in the karigar's language.
- `POST /kyc` with only `aadhaar_doc` adds the photo to a number already sent (KYC `pending` or `rejected`). Without a
  number on file it is still a `422`.
- `GET /reference`: `verification.photo_required.worker` can now be `true` (Admin → Settings → "Karigars must send an
  Aadhaar photo", off today). Then a typed number without `aadhaar_doc` is a `422` on `aadhaar_doc`. DigiLocker never needs a photo.
- An admin push to "KYC document missing" also reaches karigars whose Aadhaar photo is missing.

**App (done in the worker app)**
- KYC page: number keyboard and 12 digits only. Waiting without a photo shows "Aadhaar photo is missing" with **Send photo**.
- The photo can be taken with the camera, picked from the gallery, or be a PDF. Big camera photos are made smaller first;
  they were turned down for being over 4 MB.
- The sign-up and KYC pages say "(optional)" only while `photo_required.worker` is false.
- "+91 98765 43210" pasted or typed into a phone box keeps the ten digits of the number. It lost the last two.
- Job filter: the salary boxes stay above the keyboard on small phones.
- Hindi, Marathi and Bangla say कारीगर / कारागीर / কারিগর, as the brand does, not कामगार / কর্মী. The "never charges you to work"
  notice names Super Karigar in every language; it read as "a karigar never charges".
