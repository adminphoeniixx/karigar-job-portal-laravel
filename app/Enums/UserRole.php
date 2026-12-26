<?php

namespace App\Enums;

enum UserRole: string
{
    case Worker = 'worker';
    case Employer = 'employer';
    case Admin = 'admin';

    /**
     * Roles a visitor is allowed to self-register as.
     *
     * @return array<int, string>
     */
    public static function registerable(): array
    {
        return [self::Worker->value, self::Employer->value];
    }

    public function label(): string
    {
        return match ($this) {
            self::Worker => 'Karigar',
            self::Employer => 'Employer',
            self::Admin => 'Admin',
        };
    }

    /**
     * The name an account gets when it signs up with only a phone number, until
     * the person types their own: "Karigar 0873". The website and the apps both use it.
     */
    public function autoName(string $phone): string
    {
        return $this->label().' '.substr($phone, -4);
    }
}
