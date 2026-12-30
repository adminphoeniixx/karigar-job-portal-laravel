<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Which identity documents a user is asked for, and what may stand in for one
 * they do not have. A worker gives Aadhaar only (no PAN); an employer is asked
 * by its business type — a person hiring for their own home proves who they are
 * and where they live (Aadhaar + a residence proof), a proprietor proves who
 * they are and the business, a firm or a company proves the business (its
 * PAN + GST).
 *
 * Any numbered document may be marked "I don't have it": an alternate ID, its
 * photo and a reason go to the admin instead, who verifies it by hand. GST may
 * simply be left out ({@see OPTIONAL}); a given one is still checked. The
 * residence proof has no number: the person picks which proof they send
 * (a bill, rent agreement, an ID with the address) and uploads it.
 */
class KycRequirements
{
    /** Admin → Settings: a karigar must send the photo of their Aadhaar too. */
    public const WORKER_PHOTO_KEY = 'worker_kyc_photo_required';

    /** Business types an employer picks on the verification screen. */
    public const BUSINESS_TYPES = [
        'individual' => 'Individual (hiring for myself)',
        'proprietorship' => 'Sole proprietorship',
        'partnership' => 'Partnership firm',
        'llp' => 'LLP',
        'private_limited' => 'Private limited company',
        'public_limited' => 'Public limited company',
        'other' => 'Trust / Society / Other',
    ];

    /**
     * Each document: its label, the request field holding its number, and
     * the format that number must have. The residence proof has neither: it
     * is a kind of proof ({@see ADDRESS_PROOF_TYPES}) and its file.
     *
     * @var array<string, array{label: string, number_field: string|null, pattern: string|null, hint: string}>
     */
    public const DOCUMENTS = [
        'aadhaar' => [
            'label' => 'Aadhaar card',
            'number_field' => 'aadhaar_number',
            'pattern' => '^\d{12}$',
            'hint' => '12 digits',
        ],
        'pan' => [
            'label' => 'PAN card',
            'number_field' => 'pan_number',
            'pattern' => '^[A-Z]{5}[0-9]{4}[A-Z]$',
            'hint' => 'ABCDE1234F',
        ],
        'gst' => [
            'label' => 'GST certificate',
            'number_field' => 'gstin',
            // The server also checks its state code and check character.
            'pattern' => Gstin::PATTERN,
            'hint' => Gstin::EXAMPLE,
        ],
        'address_proof' => [
            'label' => 'Residence proof',
            'number_field' => null,
            'pattern' => null,
            'hint' => 'A recent bill, rent agreement or an ID that shows your address',
        ],
    ];

    /**
     * What may be sent as a residence proof (`address_proof_type`).
     *
     * @var array<string, string>
     */
    public const ADDRESS_PROOF_TYPES = [
        'aadhaar' => 'Aadhaar card',
        'electricity_bill' => 'Electricity bill',
        'water_bill' => 'Water bill',
        'gas_bill' => 'Gas bill',
        'rent_agreement' => 'Rent agreement',
        'voter_id' => 'Voter ID',
        'passport' => 'Passport',
        'ration_card' => 'Ration card',
        'bank_passbook' => 'Bank passbook',
    ];

    /**
     * What may be sent instead of each document.
     *
     * @var array<string, array<string, string>>
     */
    public const ALTERNATES = [
        'aadhaar' => [
            'voter_id' => 'Voter ID',
            'driving_licence' => 'Driving licence',
            'passport' => 'Passport',
            'pan' => 'PAN card',
            'ration_card' => 'Ration card',
            'other' => 'Other government ID',
        ],
        'pan' => [
            'form_60' => 'Form 60 (no PAN declaration)',
            'voter_id' => 'Voter ID',
            'driving_licence' => 'Driving licence',
            'passport' => 'Passport',
            'other' => 'Other government ID',
        ],
        'gst' => [
            'udyam' => 'Udyam registration',
            'shop_establishment' => 'Shop & establishment licence',
            'trade_licence' => 'Trade licence',
            'incorporation' => 'Certificate of incorporation / partnership deed',
            'other' => 'Other business proof',
        ],
        // Any of ADDRESS_PROOF_TYPES will do, so nothing stands in for it.
        'address_proof' => [],
    ];

    /**
     * Documents that may be left out with nothing in their place (29 Dec 2026:
     * many small businesses have no GST). A proprietor whose Aadhaar and PAN
     * checked out is still approved at once; an admin approves the others.
     */
    public const OPTIONAL = ['gst'];

    /** Business types whose verification is about the person, not a registered entity. */
    private const PERSONAL = ['individual'];

    /** Business types run by one owner: the owner's ID plus the business's GST. */
    private const PROPRIETOR = ['proprietorship'];

    /**
     * Documents asked of a worker, or of an employer of this business type.
     *
     * @return list<string>
     */
    public static function documentsFor(string $role, ?string $businessType = null): array
    {
        // A karigar proves who they are with Aadhaar alone: once it is
        // verified (DigiLocker, or an admin), they are verified.
        if ($role !== 'employer') {
            return ['aadhaar'];
        }

        return match (true) {
            // Who they are and where they live (2026-11-20: no PAN).
            in_array($businessType, self::PERSONAL, true) => ['aadhaar', 'address_proof'],
            in_array($businessType, self::PROPRIETOR, true) => ['aadhaar', 'pan', 'gst'],
            // A firm or company (or an older submission made before business
            // types existed): the business's own PAN and GST.
            default => ['pan', 'gst'],
        };
    }

    public static function optional(string $doc): bool
    {
        return in_array($doc, self::OPTIONAL, true);
    }

    /**
     * Whether this role must send a photo / PDF of every document and the
     * number of any alternate ID. Employers must (an admin checks them by
     * hand); a karigar's form stays light. Nobody is asked why a document
     * is missing any more.
     */
    public static function proofRequired(string $role): bool
    {
        return $role === 'employer';
    }

    /**
     * Whether this role must send the photo / PDF. A karigar may type the
     * Aadhaar number alone until an admin says otherwise (Settings): with no
     * photo there is nothing to check the number against. DigiLocker never
     * needs one.
     */
    public static function photoRequired(string $role): bool
    {
        return self::proofRequired($role)
            || ($role === 'worker' && Setting::bool(self::WORKER_PHOTO_KEY, false));
    }

    /**
     * Everything the apps need to build the verification screen, for /reference.
     *
     * @return array<string, mixed>
     */
    public static function reference(): array
    {
        return [
            'business_types' => collect(self::BUSINESS_TYPES)
                ->map(fn (string $label, string $key) => [
                    'key' => $key,
                    'label' => $label,
                    'documents' => self::documentsFor('employer', $key),
                ])
                ->values(),
            'worker_documents' => self::documentsFor('worker'),
            // A photo / PDF of each document (none for an Aadhaar verified
            // through DigiLocker, or a PAN matching it) and an alternate ID's
            // number: required of employers. A karigar's photo is up to an
            // admin's switch, and the number of an alternate ID is optional.
            'photo_required' => ['employer' => self::photoRequired('employer'), 'worker' => self::photoRequired('worker')],
            'alternate_number_required' => ['employer' => self::proofRequired('employer'), 'worker' => self::proofRequired('worker')],
            'documents' => collect(self::DOCUMENTS)
                ->map(fn (array $doc, string $key) => [
                    'key' => $key,
                    'label' => $doc['label'],
                    'number_field' => $doc['number_field'],
                    'pattern' => $doc['pattern'],
                    'hint' => $doc['hint'],
                    // May be left empty: no number, photo or alternate needed.
                    'optional' => self::optional($key),
                    'alternates' => collect(self::ALTERNATES[$key])
                        ->map(fn (string $label, string $alt) => ['key' => $alt, 'label' => $label])
                        ->values(),
                    // The residence proof: pick one of these, then upload it.
                    // Null for documents that have a number instead.
                    'proof_types' => $key === 'address_proof'
                        ? collect(self::ADDRESS_PROOF_TYPES)->map(fn (string $label, string $type) => ['key' => $type, 'label' => $label])->values()
                        : null,
                ])
                ->values(),
        ];
    }
}
