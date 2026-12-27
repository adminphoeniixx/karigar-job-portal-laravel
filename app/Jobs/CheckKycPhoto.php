<?php

namespace App\Jobs;

use App\Enums\KycStatus;
use App\Models\KycDocument;
use App\Models\Setting;
use App\Notifications\KycReviewedNotification;
use App\Services\Kyc\DocumentPhotoCheck;
use App\Services\Kyc\DocumentReader;
use App\Services\Kyc\LockedDocumentException;
use App\Services\KycSubmission;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Reads one uploaded KYC photo on our own server and notes whether it is the
 * document it was sent as (27 Dec 2026: "nobody should upload just anything").
 *
 * One job per photo, on a queue with a single low-priority worker, so many
 * uploads at once wait in line and do not slow the site. With "Send wrong
 * document photos back" on in Admin → Settings, a waiting submission with a
 * wrong photo is turned down once all its photos are read.
 */
class CheckKycPhoto implements ShouldQueue
{
    use Queueable;

    public const QUEUE = 'documents';

    public const SEND_BACK_KEY = 'kyc_photo_send_back_enabled';

    public int $tries = 3;

    public int $backoff = 60;

    public int $timeout = 80;

    public function __construct(public int $kycId, public string $key, public string $file)
    {
        $this->onQueue(self::QUEUE);
    }

    /** Queue every photo of this submission; one DigiLocker has vouched for needs no reading. */
    public static function queueFor(KycDocument $kyc): int
    {
        if (! DocumentReader::available()) {
            return 0;
        }

        $photos = collect($kyc->photos())
            ->reject(fn (array $photo, string $key) => ($kyc->checks[$key]['method'] ?? null) === 'digilocker'
                && ($kyc->checks[$key]['status'] ?? null) === 'passed')
            ->map(fn (array $photo) => hash('sha256', $photo['path']));

        $kyc->photo_checks = $photos->map(fn (string $file) => ['file' => $file, 'result' => DocumentPhotoCheck::QUEUED])->all() ?: null;
        self::saveQuietly($kyc);

        $photos->each(fn (string $file, string $key) => self::dispatch($kyc->id, $key, $file)->afterCommit());

        return $photos->count();
    }

    public function handle(DocumentReader $reader): void
    {
        $kyc = KycDocument::with('user.employerProfile')->find($this->kycId);
        $photo = $kyc?->photos()[$this->key] ?? null;

        // Replaced or deleted since: the new photo has its own job.
        if ($photo === null || hash('sha256', $photo['path']) !== $this->file) {
            return;
        }

        $fixed = in_array($photo['document'], ['aadhaar', 'pan', 'gst'], true);
        $result = DocumentPhotoCheck::UNREADABLE;

        try {
            $reader->read(KycSubmission::DISK, $photo['path'], function (string $text) use ($photo, &$result): bool {
                $found = DocumentPhotoCheck::judge($photo['document'], $text, $photo['number']);

                // A later reading (the photo turned) replaces an earlier one only when it saw more.
                if (DocumentPhotoCheck::surer($found, $result)) {
                    $result = $found;
                }

                return in_array($found, [DocumentPhotoCheck::OK, DocumentPhotoCheck::WRONG_NUMBER], true)
                    || ($found === DocumentPhotoCheck::NUMBER_UNREAD && $photo['number'] === null);
            }, $fixed ? 'eng' : 'eng+hin');
        } catch (LockedDocumentException) {
            $result = DocumentPhotoCheck::LOCKED;
        }

        $this->finish($result);
    }

    public function failed(?Throwable $e): void
    {
        $this->finish(DocumentPhotoCheck::ERROR);
    }

    private function finish(string $result): void
    {
        $sentBack = DB::transaction(function () use ($result): ?KycDocument {
            $kyc = KycDocument::lockForUpdate()->find($this->kycId);

            if ($kyc === null || ($kyc->photo_checks[$this->key]['file'] ?? null) !== $this->file) {
                return null;
            }

            $kyc->photo_checks = [...$kyc->photo_checks, $this->key => ['file' => $this->file, 'result' => $result, 'checked_at' => now()->toIso8601String()]];
            $remarks = $this->reasonToSendBack($kyc);

            if ($remarks === null) {
                self::saveQuietly($kyc);

                return null;
            }

            $kyc->fill([
                'auto_verified' => false,
                'status' => KycStatus::Rejected,
                'reviewed_by' => null,
                'reviewed_at' => now(),
                'remarks' => $remarks,
            ])->save();

            return $kyc;
        });

        $sentBack?->user?->notify(new KycReviewedNotification($sentBack));
    }

    /** What to tell the user, or null when the submission stays as it is. */
    private function reasonToSendBack(KycDocument $kyc): ?string
    {
        if ($kyc->status !== KycStatus::Pending || ! Setting::bool(self::SEND_BACK_KEY, false)) {
            return null;
        }

        $results = collect($kyc->photos())->map(fn (array $photo, string $key) => $kyc->photoResult($key));

        if ($results->contains(DocumentPhotoCheck::QUEUED)) {
            return null;
        }

        $labels = array_column($kyc->photos(), 'label');
        $problems = $results->values()->map(fn (?string $result, int $i) => match ($result) {
            DocumentPhotoCheck::WRONG_NUMBER => __('The number on the :document photo is not the number you typed.', ['document' => $labels[$i]]),
            DocumentPhotoCheck::WRONG_DOCUMENT => __('The photo sent as :document is another document.', ['document' => $labels[$i]]),
            DocumentPhotoCheck::UNREADABLE => __('We could not read a :document in the photo you sent.', ['document' => $labels[$i]]),
            DocumentPhotoCheck::LOCKED => __('The :document PDF is locked with a password.', ['document' => $labels[$i]]),
            default => null,
        })->filter();

        return $problems->isEmpty() ? null : Str::limit($problems->implode(' ').' '.__('Upload a clear photo of the whole document.'), 480);
    }

    /** Without moving updated_at, which the admin's list shows and sorts by as "Submitted". */
    private static function saveQuietly(KycDocument $kyc): void
    {
        $kyc->timestamps = false;
        $kyc->save();
        $kyc->timestamps = true;
    }
}
