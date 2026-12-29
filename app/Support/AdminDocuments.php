<?php

namespace App\Support;

use App\Models\KycCheck;
use App\Models\User;
use App\Services\Kyc\DocumentPhotoCheck;
use Illuminate\Database\Eloquent\Builder;

/**
 * The "Documents" column of the admin's karigar and employer lists (28 Dec
 * 2026): every file an account has sent, opened right there on the list.
 *
 * KYC documents only show to an admin whose role opens KYC review; a karigar's
 * résumé shows to anyone who can see the list.
 */
class AdminDocuments
{
    /** The "Documents" filter: sent any, sent none, or a photo our check found wrong. */
    public const FILTERS = ['sent', 'none', 'problem'];

    private const PATHS = ['aadhaar_doc_path', 'pan_doc_path', 'gst_doc_path', 'address_proof_doc_path'];

    /**
     * @return array{files: list<array<string, mixed>>, without_file: list<string>, kyc: array<string, mixed>|null, digilocker: array{state: string, text: string}|null}
     */
    public static function cell(User $user, bool $seesKyc): array
    {
        $files = [];
        $withoutFile = [];
        $kyc = $seesKyc ? $user->kyc : null;

        if ($kyc !== null) {
            // The document rules ask the submission whose it is.
            $kyc->setRelation('user', $user);
            $photos = $kyc->photos();

            foreach ($photos as $key => $photo) {
                $files[] = [
                    'key' => $key,
                    'label' => $photo['label'],
                    'url' => route('admin.kyc.document', [$kyc, $key]),
                    // An Aadhaar number stays masked, as in KYC review.
                    'number' => $key === 'aadhaar' ? $kyc->masked_aadhaar : $photo['number'],
                    'photo_check' => $kyc->photoResult($key),
                    'photo_verdict' => $kyc->photoVerdict($key),
                ];
            }

            foreach ($kyc->documentsSummary($user->employerProfile?->gstin, forAdmin: true) as $document) {
                if (! isset($photos[$document['type']]) && ! isset($photos['alt-'.$document['type']])) {
                    $withoutFile[] = match (true) {
                        ($document['check']['verified'] ?? false) && $document['check']['via'] === 'digilocker' => $document['label'].': from DigiLocker, no photo',
                        filled($document['number']) => $document['label'].': only the number, no photo',
                        $document['not_given'] ?? false => $document['label'].': not given (optional)',
                        default => $document['label'].': not sent',
                    };
                }
            }
        }

        if ($user->isWorker() && filled($user->workerProfile?->resume_path)) {
            $files[] = ['key' => 'resume', 'label' => 'Résumé', 'url' => route('admin.karigars.resume', $user), 'number' => null, 'photo_check' => null, 'photo_verdict' => null];
        }

        return [
            'files' => $files,
            'without_file' => $withoutFile,
            'digilocker' => $seesKyc ? self::digilocker($user) : null,
            'kyc' => $kyc !== null ? ['id' => $kyc->id, 'status' => $kyc->status->value, 'remarks' => $kyc->remarks] : null,
        ];
    }

    /**
     * Whether the Aadhaar came from DigiLocker (28 Dec 2026: a photo that
     * passes our own check reads like a verified Aadhaar, and is not one).
     *
     * @return array{state: string, text: string}|null
     */
    public static function digilocker(User $user): ?array
    {
        $state = match (true) {
            ($user->kyc?->checks['aadhaar']['status'] ?? null) === KycCheck::PASSED => 'verified',
            $user->latestDigilockerCheck !== null => match ($user->latestDigilockerCheck->status) {
                KycCheck::PASSED => 'verified',
                KycCheck::INITIATED => 'opened',
                default => 'failed',
            },
            // Every karigar can use it; not every business is asked for an Aadhaar.
            $user->isWorker() && $user->kyc !== null => 'not_used',
            default => null,
        };

        return $state === null ? null : ['state' => $state, 'text' => [
            'verified' => 'DigiLocker: verified',
            'opened' => 'DigiLocker: opened, not finished',
            'failed' => 'DigiLocker: tried, did not work',
            'not_used' => 'DigiLocker: not used',
        ][$state]];
    }

    /** @param  Builder<User>  $query */
    public static function filter(Builder $query, string $filter): void
    {
        $sent = fn (Builder $kyc) => $kyc->where(function (Builder $any): void {
            foreach (self::PATHS as $path) {
                $any->orWhereNotNull($path);
            }
            // An ID sent in place of a missing document.
            $any->orWhere('has_missing_documents', true);
        });

        match ($filter) {
            'sent' => $query->whereHas('kyc', $sent),
            'none' => $query->whereDoesntHave('kyc', $sent),
            'problem' => $query->whereHas('kyc', fn (Builder $kyc) => $kyc->where(function (Builder $any): void {
                foreach (DocumentPhotoCheck::PROBLEMS as $problem) {
                    $any->orWhereRaw('cast(photo_checks as text) like ?', ['%"result":"'.$problem.'"%']);
                }
            })),
            default => null,
        };
    }
}
