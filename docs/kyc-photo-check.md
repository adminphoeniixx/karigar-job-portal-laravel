# KYC photo check (27 Dec 2026)

Each document photo or PDF sent for KYC is read **inside our own container** with Tesseract. The photo
is never sent to an outside service. Working copies are deleted after reading; only the result is
stored (`kyc_documents.photo_checks`), never the text.

- `App\Jobs\CheckKycPhoto`: one job per photo, on the `documents` queue. Production runs one worker for
  it at the lowest priority (`queue-documents` in `supervisord.frankenphp.conf`), so uploads wait in line.
- `App\Services\Kyc\DocumentReader`: reads the file, turning the photo when it is sideways.
- `App\Services\Kyc\DocumentPhotoCheck`: Aadhaar, PAN or GST, and is the typed number on it? Other papers
  (bills, voter ID) are only checked for being readable.
- Documents verified through DigiLocker are not read again.

Admin → KYC Review shows the result on each document. Admin → Settings → **Send wrong document photos
back** (default **off**) turns down a waiting submission whose photo is another document, shows another
number, is locked or cannot be read. A check that failed on our side never turns anyone down.

`php artisan kyc:check-photos` queues the photos of submissions already waiting.
Limits: it does not spot a forged document or compare the face or name.
