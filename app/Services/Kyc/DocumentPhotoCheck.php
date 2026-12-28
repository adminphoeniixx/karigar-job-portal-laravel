<?php

namespace App\Services\Kyc;

use App\Support\Gstin;

/**
 * Whether the text read off a photo belongs to the document it was sent as,
 * and carries the number that was typed. Works on text alone, so it can be
 * tested without a photo.
 *
 * A camera misreads letters, so a doubt is never called wrong: a number is
 * "another one" only when a complete, valid number far from the typed one is
 * on the photo.
 */
final class DocumentPhotoCheck
{
    /** Waiting in the queue. */
    public const QUEUED = 'queued';

    /** The right document, with the typed number on it. */
    public const OK = 'ok';

    /** The right document (or a readable one), but the number has to be compared by eye. */
    public const NUMBER_UNREAD = 'number_unread';

    public const WRONG_NUMBER = 'wrong_number';

    public const WRONG_DOCUMENT = 'wrong_document';

    /** Not recognised: something else entirely, or too blurred. */
    public const UNREADABLE = 'unreadable';

    public const LOCKED = 'locked';

    /** The check itself did not work; nothing is known about the photo. */
    public const ERROR = 'error';

    /** Results a submission can be sent back for. */
    public const PROBLEMS = [self::WRONG_NUMBER, self::WRONG_DOCUMENT, self::UNREADABLE, self::LOCKED];

    private const MARKS = [
        'aadhaar' => '/aa?dh?aa?r\b|unique identification|uidai|आधार/iu',
        'pan' => '/income\s*tax|permanent account|आयकर/iu',
        'gst' => '/goods and services tax|\bgstin\b|form gst|registration certificate/iu',
    ];

    /** A photo with fewer letters than this has nothing written on it. */
    private const LETTERS = 40;

    /**
     * @param  string  $document  aadhaar | pan | gst, or anything else for a paper with no fixed look
     * @param  string|null  $number  the number typed, or the last four digits of an Aadhaar
     */
    public static function judge(string $document, string $text, ?string $number): string
    {
        $number = $number !== null ? strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $number)) : null;
        $hasNumber = $number !== null && $number !== '' && self::carries($text, $number);

        if (! isset(self::MARKS[$document])) {
            if ($hasNumber) {
                return self::OK;
            }

            return preg_match_all('/\p{L}/u', $text) >= self::LETTERS ? self::NUMBER_UNREAD : self::UNREADABLE;
        }

        // Four digits alone could be anything: they count beside the document's own words.
        $long = strlen((string) $number) >= 10;
        $marked = preg_match(self::MARKS[$document], $text) === 1;

        if ($hasNumber && ($long || $marked)) {
            return self::OK;
        }

        $others = self::numbersOn($document, $text);

        if ($long && $others !== [] && min(array_map(fn (string $other) => self::distance($other, (string) $number), $others)) >= 4) {
            return self::WRONG_NUMBER;
        }

        if ($marked || $others !== []) {
            return self::NUMBER_UNREAD;
        }

        foreach (array_diff_key(self::MARKS, [$document => true]) as $other => $marks) {
            if (preg_match($marks, $text) === 1 || self::numbersOn($other, $text) !== []) {
                return self::WRONG_DOCUMENT;
            }
        }

        return self::UNREADABLE;
    }

    /** Whether one reading says more than another of the same photo. */
    public static function surer(string $result, string $than): bool
    {
        $order = [self::UNREADABLE, self::WRONG_DOCUMENT, self::NUMBER_UNREAD, self::WRONG_NUMBER, self::OK];

        return array_search($result, $order, true) > array_search($than, $order, true);
    }

    /** Whether the number is on the photo, one misread character allowed in a long one. */
    private static function carries(string $text, string $number): bool
    {
        if (strlen($number) < 6) {
            return preg_match('/(?<!\d)'.preg_quote($number, '/').'(?!\s?\d)/', $text) === 1;
        }

        $text = self::plain($text);
        $number = self::plain($number);
        $slack = strlen($number) >= 10 ? 1 : 0;

        for ($i = 0, $last = strlen($text) - strlen($number); $i <= $last; $i++) {
            if (self::distance(substr($text, $i, strlen($number)), $number) <= $slack) {
                return true;
            }
        }

        return false;
    }

    /**
     * Complete numbers of this kind on the photo. An Aadhaar and a GSTIN carry
     * a check digit, so a misread one does not count.
     *
     * @return list<string>
     */
    private static function numbersOn(string $document, string $text): array
    {
        $upper = strtoupper($text);

        return match ($document) {
            'aadhaar' => collect(self::matches('/(?<!\d)(?<!\d )[2-9]\d{3}[ ]?\d{4}[ ]?\d{4}(?![ ]?\d)/', $upper))
                ->map(fn (string $n) => str_replace(' ', '', $n))->filter(self::validAadhaar(...))->values()->all(),
            'pan' => self::matches('/(?<![A-Z0-9])[A-Z]{3}[ABCFGHJLPT][A-Z]\d{4}[A-Z](?![A-Z0-9])/', $upper),
            'gst' => array_values(array_filter(self::matches('/(?<![A-Z0-9])\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z](?![A-Z0-9])/', $upper), Gstin::isValid(...))),
            default => [],
        };
    }

    /**
     * The complete Aadhaar numbers on the photo, exactly as printed.
     *
     * @return list<string>
     */
    public static function aadhaarsOn(string $text): array
    {
        return self::numbersOn('aadhaar', $text);
    }

    /** @return list<string> */
    private static function matches(string $pattern, string $text): array
    {
        preg_match_all($pattern, $text, $found);

        return $found[0];
    }

    /** Letters and digits only, with the ones a camera mixes up made the same. */
    private static function plain(string $text): string
    {
        return strtr((string) preg_replace('/[^A-Z0-9]/', '', strtoupper($text)), 'OQDILSBZG', '000115826');
    }

    private static function distance(string $a, string $b): int
    {
        if (strlen($a) !== strlen($b)) {
            return max(strlen($a), strlen($b));
        }

        return count(array_diff_assoc(str_split($a), str_split($b)));
    }

    /** The Verhoeff check digit every Aadhaar number ends in. */
    public static function validAadhaar(string $number): bool
    {
        $multiply = ['0123456789', '1234067895', '2340178956', '3401289567', '4012395678', '5987604321', '6598710432', '7659821043', '8765932104', '9876543210'];
        $permute = ['0123456789', '1576283094', '5803796142', '8916043527', '9453126870', '4286573901', '2793806415', '7046913258'];
        $check = 0;

        foreach (array_reverse(str_split($number)) as $i => $digit) {
            $check = (int) $multiply[$check][(int) $permute[$i % 8][(int) $digit]];
        }

        return $check === 0;
    }
}
