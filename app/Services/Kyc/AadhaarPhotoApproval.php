<?php

namespace App\Services\Kyc;

use App\Enums\KycStatus;
use App\Models\KycDocument;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Approves a karigar from the photo of their Aadhaar card, without an admin
 * (28 Dec 2026). Works on the text our own server read off the photo
 * ({@see DocumentReader}); the photo goes to nobody else.
 *
 * Only a card read without any doubt is approved. Everything else stays in KYC
 * Review with the reason. A photo cannot prove the card is genuine the way
 * DigiLocker does: this checks what an admin would compare by eye.
 */
final class AadhaarPhotoApproval
{
    /** Admin → Settings: "Approve clear Aadhaar photos". */
    public const ENABLED_KEY = 'kyc_photo_auto_approve_enabled';

    /** Nothing in the way: approved, or it would be with the switch on. */
    public const CLEAR = 'clear';

    public const NO_NUMBER = 'no_number';

    public const NOT_A_CARD = 'not_a_card';

    public const NAME_DIFFERS = 'name_differs';

    public const USED_BY_ANOTHER = 'used_by_another';

    public const UNDER_18 = 'under_18';

    private const CARD = '/aa?dh?aa?r\b|unique identification|uidai|government of india|आधार/iu';

    /** Someone else's name on the card: father, husband, guardian. */
    private const RELATIVE = '#\b[SDWC]\s*[/\\\\]\s*[O0]\b|father|husband|mother|guardian#i';

    public static function enabled(): bool
    {
        return Setting::bool(self::ENABLED_KEY, false);
    }

    /** Whether this submission is one the photo alone can settle. */
    public static function applies(KycDocument $kyc): bool
    {
        return $kyc->status === KycStatus::Pending
            && $kyc->user?->isWorker() === true
            && filled($kyc->aadhaar_doc_path)
            && blank($kyc->missing_documents);
    }

    /** What the text read off the card says: {@see CLEAR}, or why an admin has to look. */
    public static function verdict(KycDocument $kyc, string $text): string
    {
        $number = (string) $kyc->aadhaar_number;

        // Every digit, not "all but one": the check digit rules out a misread.
        if (! DocumentPhotoCheck::validAadhaar($number) || ! in_array($number, DocumentPhotoCheck::aadhaarsOn($text), true)) {
            return self::NO_NUMBER;
        }

        $born = self::bornIn($text);

        // The number written on a paper is not a card: the front also says
        // whose it is and when they were born.
        if (preg_match(self::CARD, $text) !== 1 || $born === null) {
            return self::NOT_A_CARD;
        }

        if ($born->addYears(18)->isFuture()) {
            return self::UNDER_18;
        }

        if (! self::carriesName($text, $kyc->user?->name)) {
            return self::NAME_DIFFERS;
        }

        $used = KycDocument::where('aadhaar_hash', hash('sha256', $number))->where('user_id', '!=', $kyc->user_id)->exists();

        return $used ? self::USED_BY_ANOTHER : self::CLEAR;
    }

    /** The date of birth; the last day of the year when only the year is printed. */
    private static function bornIn(string $text): ?CarbonImmutable
    {
        if (preg_match('#(?:DOB|D[O0]B|Date of Birth|Birth)\D{0,12}(\d{2})\s?[/\-.]\s?(\d{2})\s?[/\-.]\s?(\d{4})#i', $text, $m) === 1) {
            [$day, $month, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/(?:Year of Birth|YOB|Birth)\D{0,12}(\d{4})\b/i', $text, $m) === 1) {
            [$day, $month, $year] = [31, 12, (int) $m[1]];
        } else {
            return null;
        }

        try {
            return checkdate($month, $day, $year) && $year >= 1920 && $year <= (int) now()->format('Y')
                ? CarbonImmutable::create($year, $month, $day)
                : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Whether one line of the card carries every word of the account's name. */
    private static function carriesName(string $text, ?string $name): bool
    {
        $words = NameMatcher::tokens($name);

        // A name in Hindi, or initials alone, is for an admin to compare.
        if ($words === [] || max(array_map('strlen', $words)) < 3 || preg_match('/[^\x00-\x7F]/', (string) $name) === 1) {
            return false;
        }

        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            if (preg_match(self::RELATIVE, $line) === 1) {
                continue;
            }

            $onCard = NameMatcher::tokens($line);

            if (count($onCard) >= count($words) && NameMatcher::matches($name, $line)) {
                return true;
            }
        }

        return false;
    }
}
