<?php

namespace App\Support;

/**
 * How many rows an admin list shows on one page. The admin picks it under any
 * list, and the choice stays for every list until they sign out.
 */
class AdminList
{
    /** @var list<int> The first one is the default. */
    public const SIZES = [50, 100, 200];

    private const SESSION_KEY = 'admin_rows_per_page';

    public static function perPage(): int
    {
        $asked = (int) request()->query('per_page');

        if (in_array($asked, self::SIZES, true)) {
            session()->put(self::SESSION_KEY, $asked);

            return $asked;
        }

        $saved = (int) session(self::SESSION_KEY);

        return in_array($saved, self::SIZES, true) ? $saved : self::SIZES[0];
    }
}
