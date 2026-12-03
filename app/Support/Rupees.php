<?php

namespace App\Support;

/**
 * "₹2,08,000": rupees with Indian digit grouping (lakhs, crores), not the
 * "₹208,000" that number_format() gives.
 */
final class Rupees
{
    public static function format(float|int|string|null $amount, int $decimals = 0): string
    {
        $amount = (float) $amount;
        $negative = $amount < 0;
        $fixed = number_format(abs($amount), $decimals, '.', '');
        [$whole, $fraction] = array_pad(explode('.', $fixed, 2), 2, null);

        if (strlen($whole) > 3) {
            $last3 = substr($whole, -3);
            $rest = substr($whole, 0, -3);
            $whole = implode(',', str_split(strrev($rest), 2));
            $whole = strrev($whole).','.$last3;
        }

        return ($negative ? '-' : '').'₹'.$whole.($fraction !== null ? '.'.$fraction : '');
    }
}
