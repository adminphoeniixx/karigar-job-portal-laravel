<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The search box above the admin lists, so one word finds the same accounts on
 * every page. LOWER(...) LIKE runs on Postgres and on the SQLite test database
 * alike, where ILIKE does not.
 */
final class AdminSearch
{
    /**
     * Accounts by part of their name, email or company, or by a phone number, with
     * or without +91 and spaces. The number on the profile counts too: it is the one
     * the AI rings and employers see.
     *
     * @param  Builder<User>  $query
     */
    public static function accounts(Builder $query, string $term): void
    {
        $like = self::like($term);
        $digits = self::phoneDigits($term);

        $query->where(function (Builder $w) use ($like, $digits) {
            $w->whereRaw('LOWER(users.name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(users.email) LIKE ?', [$like])
                ->orWhereHas('employerProfile', fn (Builder $p) => $p->whereRaw('LOWER(company_name) LIKE ?', [$like]));

            if ($digits !== null) {
                $w->orWhere('users.phone', 'like', "%{$digits}%")
                    ->orWhereHas('workerProfile', fn (Builder $p) => $p->where('phone', 'like', "%{$digits}%"))
                    ->orWhereHas('employerProfile', fn (Builder $p) => $p->where('phone', 'like', "%{$digits}%"));
            }
        });
    }

    /**
     * A case-insensitive "contains" pattern for LOWER(column) LIKE ?.
     */
    public static function like(string $term): string
    {
        return '%'.mb_strtolower(trim($term)).'%';
    }

    /**
     * The digits to look for in phone numbers, or null when the term is not one.
     */
    private static function phoneDigits(string $term): ?string
    {
        $digits = (string) preg_replace('/\D/', '', $term);

        // "+91 98765 43210" and "098765 43210" are the same ten digits.
        if (strlen($digits) > 10) {
            $digits = substr($digits, -10);
        }

        // "Karigar 2" must not find every number with a 2 in it.
        return $digits !== '' && (strlen($digits) >= 4 || ! preg_match('/\pL/u', $term)) ? $digits : null;
    }
}
