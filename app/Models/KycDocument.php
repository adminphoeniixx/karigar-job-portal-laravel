<?php

namespace App\Models;

use App\Enums\KycStatus;
use App\Support\KycRequirements;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string|null $pan_number
 * @property string|null $aadhaar_number
 * @property string|null $pan_doc_path
 * @property string|null $aadhaar_doc_path
 * @property string|null $gst_doc_path
 * @property string|null $address_proof_type
 * @property string|null $address_proof_doc_path
 * @property string|null $business_type
 * @property array<string, array{alt_type: string, alt_number: ?string, doc_path: ?string, reason?: ?string}>|null $missing_documents
 * @property bool $has_missing_documents
 * @property array<string, array<string, mixed>>|null $checks
 * @property bool $auto_verified
 * @property array<string, array{file: string, result: string, checked_at?: string}>|null $photo_checks
 * @property string|null $aadhaar_last4
 * @property KycStatus $status
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $remarks
 */
class KycDocument extends Model
{
    protected $fillable = [
        'pan_number', 'aadhaar_number', 'aadhaar_hash',
        'pan_doc_path', 'aadhaar_doc_path', 'gst_doc_path', 'status',
        'address_proof_type', 'address_proof_doc_path',
        'reviewed_by', 'reviewed_at', 'remarks',
        'business_type', 'missing_documents', 'has_missing_documents',
        'checks', 'auto_verified', 'aadhaar_last4', 'photo_checks',
    ];

    /**
     * Raw identity numbers and document paths are never serialized to the frontend.
     *
     * @var list<string>
     */
    protected $hidden = [
        'pan_number', 'aadhaar_number', 'aadhaar_hash',
        'pan_doc_path', 'aadhaar_doc_path', 'gst_doc_path', 'address_proof_doc_path', 'missing_documents', 'checks', 'photo_checks',
    ];

    /**
     * @var list<string>
     */
    protected $appends = ['masked_pan', 'masked_aadhaar'];

    protected function casts(): array
    {
        return [
            'pan_number' => 'encrypted',
            'aadhaar_number' => 'encrypted',
            'missing_documents' => 'encrypted:array',
            'has_missing_documents' => 'boolean',
            'checks' => 'encrypted:array',
            'auto_verified' => 'boolean',
            'photo_checks' => 'array',
            'status' => KycStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function maskedPan(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->pan_number
            ? substr($this->pan_number, 0, 2).'XXXXX'.substr($this->pan_number, -1)
            : null);
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function maskedAadhaar(): Attribute
    {
        // A DigiLocker Aadhaar comes with its last four digits only.
        $last4 = $this->aadhaar_number ? substr($this->aadhaar_number, -4) : $this->aadhaar_last4;

        return Attribute::get(fn (): ?string => $last4 ? 'XXXX XXXX '.$last4 : null);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * The proof file stored for one document (aadhaar, pan, gst or address_proof).
     */
    public static function pathFor(self $kyc, string $doc): ?string
    {
        return match ($doc) {
            'aadhaar' => $kyc->aadhaar_doc_path,
            'pan' => $kyc->pan_doc_path,
            'gst' => $kyc->gst_doc_path,
            'address_proof' => $kyc->address_proof_doc_path,
            default => null,
        };
    }

    /**
     * Every document photo on file: `pan` and the like, or `alt-pan` for the ID
     * sent in its place. With the kind of document it should be and its number.
     *
     * @return array<string, array{path: string, document: string, label: string, number: string|null}>
     */
    public function photos(): array
    {
        $photos = [];

        foreach (KycRequirements::DOCUMENTS as $doc => $about) {
            if (($path = self::pathFor($this, $doc)) !== null) {
                $kind = $doc === 'address_proof' ? (string) $this->address_proof_type : $doc;
                $photos[$doc] = [
                    'path' => $path,
                    'document' => $kind,
                    'label' => $doc === 'address_proof' ? (KycRequirements::ADDRESS_PROOF_TYPES[$kind] ?? $about['label']) : $about['label'],
                    'number' => match ($doc) {
                        'aadhaar' => $this->aadhaar_number ?? $this->aadhaar_last4,
                        'pan' => $this->pan_number,
                        'gst' => $this->user?->employerProfile?->gstin,
                        default => null,
                    },
                ];
            }
        }

        foreach ($this->missing_documents ?? [] as $doc => $alt) {
            if (($alt['doc_path'] ?? null) !== null) {
                $photos['alt-'.$doc] = [
                    'path' => $alt['doc_path'],
                    'document' => (string) $alt['alt_type'],
                    'label' => KycRequirements::ALTERNATES[$doc][$alt['alt_type']] ?? (string) $alt['alt_type'],
                    'number' => $alt['alt_number'] ?? null,
                ];
            }
        }

        return $photos;
    }

    /** What the photo check said about the file there now; null when it was not checked. */
    public function photoResult(string $key): ?string
    {
        $check = ($this->photo_checks ?? [])[$key] ?? null;
        $path = $this->photos()[$key]['path'] ?? null;

        return $check !== null && $path !== null && $check['file'] === hash('sha256', $path) ? $check['result'] : null;
    }

    /**
     * What stands between the Aadhaar photo and an approval without an admin
     * (an {@see AadhaarPhotoApproval} verdict), or `approved`; null when it was
     * not weighed.
     */
    public function photoVerdict(string $key): ?string
    {
        $check = $this->photoResult($key) !== null ? $this->photo_checks[$key] : [];

        return ($check['approved'] ?? false) ? 'approved' : ($check['verdict'] ?? null);
    }

    /**
     * Column holding one document's proof file.
     */
    public static function pathColumn(string $doc): string
    {
        return $doc.'_doc_path';
    }

    /**
     * One entry per document this submission covers: given (masked number,
     * whether a photo is on file), missing (the alternate offered instead) or,
     * for an optional one (GST), not given at all.
     * Admins get the full numbers to check them by hand; Aadhaar stays masked.
     *
     * @param  string|null  $gstin  an employer's GSTIN, kept on its profile
     * @return list<array<string, mixed>>
     */
    public function documentsSummary(?string $gstin = null, bool $forAdmin = false): array
    {
        $role = $this->user?->isEmployer() ? 'employer' : 'worker';
        $docs = KycRequirements::documentsFor($role, $this->business_type);
        $missing = $this->missing_documents ?? [];

        return collect($docs)->map(function (string $doc) use ($missing, $gstin, $forAdmin): array {
            $entry = [
                'type' => $doc,
                'label' => KycRequirements::DOCUMENTS[$doc]['label'],
                'missing' => isset($missing[$doc]),
            ];

            // A residence proof has a kind (electricity bill…) and a file, no number.
            if ($doc === 'address_proof') {
                return $entry + [
                    'number' => null,
                    'proof_type' => $this->address_proof_type,
                    'proof_type_label' => KycRequirements::ADDRESS_PROOF_TYPES[(string) $this->address_proof_type] ?? null,
                    'has_file' => $this->address_proof_doc_path !== null,
                    ...($forAdmin ? ['photo_check' => $this->photoResult($doc)] : []),
                    'alternate' => null,
                    'check' => null,
                ];
            }

            if (isset($missing[$doc])) {
                $alt = $missing[$doc];

                return $entry + [
                    'number' => null,
                    'has_file' => false,
                    ...($forAdmin ? ['photo_check' => $this->photoResult('alt-'.$doc)] : []),
                    'alternate' => [
                        'type' => $alt['alt_type'],
                        'label' => KycRequirements::ALTERNATES[$doc][$alt['alt_type']] ?? $alt['alt_type'],
                        'number' => $forAdmin ? $alt['alt_number'] : self::mask($alt['alt_number']),
                        'has_file' => ($alt['doc_path'] ?? null) !== null,
                        'reason' => $alt['reason'] ?? null,
                    ],
                    'check' => null,
                ];
            }

            $number = match ($doc) {
                'aadhaar' => $this->masked_aadhaar,
                'pan' => $forAdmin ? $this->pan_number : $this->masked_pan,
                'gst' => $gstin,
            };

            $hasFile = self::pathFor($this, $doc) !== null;

            return $entry + [
                'not_given' => KycRequirements::optional($doc) && blank($number) && ! $hasFile,
                'number' => $number,
                'has_file' => $hasFile,
                ...($forAdmin ? ['photo_check' => $this->photoResult($doc), 'photo_verdict' => $this->photoVerdict($doc)] : []),
                'alternate' => null,
                'check' => $this->checkSummary($doc, $forAdmin),
            ];
        })->all();
    }

    /**
     * What the automatic check found for one document, or null when it was
     * not checked (Aadhaar typed in by hand, Decentro switched off), or when
     * an admin has decided on what it could not settle. The name
     * on record goes to admins only.
     *
     * @return array<string, mixed>|null
     */
    private function checkSummary(string $doc, bool $forAdmin): ?array
    {
        $check = ($this->checks ?? [])[$doc] ?? null;

        if ($check === null) {
            return null;
        }

        $verified = $check['status'] === KycCheck::PASSED && ($check['name_matches'] ?? true);

        // An admin has decided: "our team will check" is over. Admins still
        // see what the lookup said.
        if (! $verified && ! $forAdmin && $this->status !== KycStatus::Pending) {
            return null;
        }

        return [
            'status' => $check['status'],
            'via' => $check['method'],
            'verified' => $verified,
            'name_matches' => $check['name_matches'] ?? null,
            'message' => $check['message'] ?? null,
            'checked_at' => $check['checked_at'] ?? null,
        ] + ($forAdmin ? [
            'name' => $check['name'] ?? null,
            'alt_name' => $check['alt_name'] ?? null,
            'detail' => $check['detail'] ?? null,
        ] : []);
    }

    private static function mask(?string $value): ?string
    {
        if ($value === null || strlen($value) <= 4) {
            return $value;
        }

        return str_repeat('X', strlen($value) - 4).substr($value, -4);
    }
}
