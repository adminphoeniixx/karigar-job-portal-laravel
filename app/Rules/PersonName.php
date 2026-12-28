<?php

namespace App\Rules;

use App\Support\EmployerSetup;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A karigar's own name (28 Dec 2026): not the "Karigar 8379" the system gives
 * at sign-up, not a phone number, an email or a single letter.
 */
class PersonName implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::isReal($value)) {
            $fail(__('Enter your full name.'));
        }
    }

    public static function isReal(mixed $value): bool
    {
        return BusinessName::looksLikeName($value)
            && mb_strlen(trim($value)) >= 2
            && ! EmployerSetup::isPlaceholderName($value);
    }

    public static function askMessage(): string
    {
        return __('Add your name to your profile first, then apply.');
    }
}
