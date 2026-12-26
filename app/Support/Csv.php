<?php

namespace App\Support;

/**
 * Cells for the CSV files admins download.
 */
class Csv
{
    /**
     * Spreadsheets run a text cell that starts with = + - @ as a formula. Names and
     * job titles are typed by users, so a leading quote keeps such a cell as text.
     */
    public static function cell(mixed $value): mixed
    {
        return is_string($value) && $value !== '' && str_contains("=+-@\t\r", $value[0])
            ? "'".$value
            : $value;
    }

    /**
     * @param  array<int, mixed>  $cells
     * @return array<int, mixed>
     */
    public static function row(array $cells): array
    {
        return array_map(self::cell(...), $cells);
    }
}
