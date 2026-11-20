<?php

namespace App\Rules;

use App\Support\Gstin;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A GST number that could be real: 15 characters, the right shape, a state
 * code that exists and the check character its first 14 characters call for.
 * Only runs on a GST number that was given; an empty one is left to `nullable`.
 */
class ValidGstin implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $problem = is_string($value) ? Gstin::problem($value) : 'format';

        if ($problem !== null) {
            $fail(self::message($problem));
        }
    }

    public static function message(string $problem): string
    {
        return match ($problem) {
            'length' => 'A GST number has 15 characters, like '.Gstin::EXAMPLE.'.',
            'state' => 'A GST number starts with a state code (01–38). Check the first two digits.',
            'check' => 'This GST number is not valid. Check it for a typing mistake.',
            default => 'Enter the GST number in the format '.Gstin::EXAMPLE.'.',
        };
    }
}
