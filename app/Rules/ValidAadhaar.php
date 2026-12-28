<?php

namespace App\Rules;

use App\Services\Kyc\DocumentPhotoCheck;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An Aadhaar number that could be real: twelve digits that do not start with
 * 0 or 1, ending in the check digit the rest call for. Stops one made up on
 * the spot; whose it is, only the photo or DigiLocker can show.
 */
class ValidAadhaar implements ValidationRule
{
    /** @param string|null $locale the language to answer in */
    public function __construct(private ?string $locale = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^\d{12}$/', $value) !== 1) {
            $fail('Aadhaar must be exactly 12 digits.');

            return;
        }

        if ($value[0] < '2' || ! DocumentPhotoCheck::validAadhaar($value)) {
            $fail(trans('kyc.aadhaar_wrong', [], $this->locale));
        }
    }
}
