<?php

namespace App\Support;

/**
 * A GSTIN, the 15-character GST number: a 2-digit state code, the holder's
 * PAN, which registration this is for that PAN (1–9, then A–Z), "Z", and a
 * check character GSTN works out from the first 14. The check character is
 * what catches a mistyped character; the shape alone does not.
 */
final class Gstin
{
    /** Shape of a GSTIN. The apps get it from `GET /reference` for their own check. */
    public const PATTERN = '^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$';

    /** A made-up GSTIN that passes every check, for messages and placeholders. */
    public const EXAMPLE = '22ABCDE1234F1ZA';

    private const CHARACTERS = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    /** Without spaces, dots or dashes, in capitals: "22abcde 1234-f1za" → "22ABCDE1234F1ZA". */
    public static function normalize(string $value): string
    {
        return strtoupper(preg_replace('/[\s.\-]+/u', '', $value) ?? $value);
    }

    /**
     * What is wrong with a GSTIN, or null when nothing is: 'length', 'format',
     * 'state' (no state has that code) or 'check' (a character is mistyped).
     */
    public static function problem(string $gstin): ?string
    {
        $gstin = self::normalize($gstin);

        return match (true) {
            mb_strlen($gstin) !== 15 => 'length',
            ! preg_match('/'.self::PATTERN.'/', $gstin) => 'format',
            ! self::isStateCode(substr($gstin, 0, 2)) => 'state',
            self::checkCharacter(substr($gstin, 0, 14)) !== $gstin[14] => 'check',
            default => null,
        };
    }

    /** The holder's PAN, characters 3-12; null when this is not a whole GSTIN. */
    public static function pan(?string $gstin): ?string
    {
        $gstin = self::normalize((string) $gstin);

        return preg_match('/'.self::PATTERN.'/', $gstin) ? substr($gstin, 2, 10) : null;
    }

    public static function isValid(string $gstin): bool
    {
        return self::problem($gstin) === null;
    }

    /**
     * The 15th character for the first 14: each character's value (0–9, then
     * A–Z as 10–35) is multiplied by 1 and 2 in turn, the quotient and the
     * remainder of each product by 36 are added up, and the check character
     * brings that sum to a multiple of 36.
     */
    public static function checkCharacter(string $first14): string
    {
        $sum = 0;

        foreach (str_split(strtoupper($first14)) as $i => $character) {
            $value = (int) strpos(self::CHARACTERS, $character) * ($i % 2 === 0 ? 1 : 2);
            $sum += intdiv($value, 36) + $value % 36;
        }

        return self::CHARACTERS[(36 - $sum % 36) % 36];
    }

    /** A state or union territory's code, or 97 ("Other Territory"). */
    private static function isStateCode(string $code): bool
    {
        return isset(GstStates::CODES[$code]) || $code === '97';
    }
}
