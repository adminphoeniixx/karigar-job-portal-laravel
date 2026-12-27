<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A business or legal name that is a name: not an email address, a web link
 * or a phone number (27 Dec 2026: an employer's company was saved as their
 * email, and that is what karigars saw on the jobs). An empty value is left
 * to `required`.
 */
class BusinessName implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::looksLikeName($value)) {
            $fail(__('Enter the name of the business, not an email, phone number or link.'));
        }
    }

    public static function looksLikeName(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/\p{L}/u', $value) === 1
            && preg_match('/\S+@\S+\.\S+|https?:\/\/|\bwww\./iu', $value) !== 1;
    }
}
