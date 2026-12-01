<?php

namespace App\Support;

/**
 * The areas (localities) of each city, for "State → City → Area": the post
 * offices of India Post's All India Pincode Directory (data.gov.in),
 * one gzipped file per state in resources/data/areas, built by
 * `areas:build`.
 *
 * A city's areas are the post offices around its centre — further out the
 * bigger the city — and, where too few are mapped, the rest of the district
 * that carries the city's name. An area not listed is typed by the employer.
 */
final class IndiaAreas
{
    /** A city with fewer areas than this around it also takes its district's. */
    private const ENOUGH = 8;

    /** How many areas a city with no known centre takes from its district. */
    private const LIMIT = 1000;

    /** @var array<string, list<array{0: string, 1: string, 2: string, 3: float|null, 4: float|null}>> */
    private static array $states = [];

    /**
     * The areas of one city, A–Z, each name once. State and city match
     * regardless of case; an unknown one gives none.
     *
     * @return list<array{name: string, pincode: string, latitude: float|null, longitude: float|null}>
     */
    public static function for(?string $state, ?string $city): array
    {
        $state = self::stateName($state);
        $city = trim((string) $city);

        if ($state === null || $city === '') {
            return [];
        }

        $rows = self::rows($state);
        $place = self::place($state, $city);
        $district = self::key($city);
        $found = [];

        if ($place !== null && $place[0] !== null && $place[1] !== null) {
            // Delhi and Chandigarh are one city each: every area belongs.
            $radius = in_array($state, ['Delhi', 'Chandigarh'], true) ? 60.0 : self::radiusKm((int) ($place[2] ?? 0));

            foreach ($rows as $row) {
                if ($row[3] === null) {
                    continue;
                }

                $km = self::km((float) $place[0], (float) $place[1], $row[3], $row[4]);

                if ($km <= $radius) {
                    $found[] = [...$row, $km];
                }
            }
        }

        if (count($found) < self::ENOUGH) {
            foreach ($rows as $row) {
                if (self::key($row[2]) === $district && count($found) < self::LIMIT) {
                    $found[] = [...$row, PHP_FLOAT_MAX];
                }
            }
        }

        // Nearest first, so a name used twice keeps the one closer to town.
        usort($found, fn (array $a, array $b) => $a[5] <=> $b[5]);

        $areas = [];

        foreach ($found as $row) {
            $areas[mb_strtolower($row[0])] ??= [
                'name' => $row[0],
                'pincode' => $row[1],
                'latitude' => $row[3],
                'longitude' => $row[4],
            ];
        }

        ksort($areas, SORT_NATURAL);

        return array_values($areas);
    }

    /**
     * One listed area of a city by name, regardless of case.
     *
     * @return array{name: string, pincode: string, latitude: float|null, longitude: float|null}|null
     */
    public static function find(?string $area, ?string $city, ?string $state): ?array
    {
        $wanted = mb_strtolower(trim((string) $area));

        if ($wanted === '') {
            return null;
        }

        foreach (self::for($state, $city) as $known) {
            if (mb_strtolower($known['name']) === $wanted) {
                return $known;
            }
        }

        return null;
    }

    /** Where one state's areas are kept. */
    public static function path(string $state): string
    {
        return resource_path('data/areas/'.str_replace(' ', '-', mb_strtolower($state)).'.json.gz');
    }

    private static function stateName(?string $state): ?string
    {
        $wanted = mb_strtolower(trim((string) $state));

        foreach (IndianCities::states() as $known) {
            if (mb_strtolower($known) === $wanted) {
                return $known;
            }
        }

        return null;
    }

    /**
     * @return array{0: float|null, 1: float|null, 2: int}|null
     */
    private static function place(string $state, string $city): ?array
    {
        $wanted = mb_strtolower($city);

        foreach (IndianCities::all()[$state] ?? [] as $name => $place) {
            if (mb_strtolower((string) $name) === $wanted) {
                return $place;
            }
        }

        return null;
    }

    /**
     * @return list<array{0: string, 1: string, 2: string, 3: float|null, 4: float|null}> name, pincode, district, latitude, longitude
     */
    private static function rows(string $state): array
    {
        return self::$states[$state] ??= is_file(self::path($state))
            ? json_decode((string) gzdecode((string) file_get_contents(self::path($state))), true)
            : [];
    }

    private static function radiusKm(int $population): float
    {
        return match (true) {
            $population >= 4_000_000 => 25.0,
            $population >= 1_000_000 => 18.0,
            $population >= 300_000 => 12.0,
            default => 8.0,
        };
    }

    private static function km(float $lat, float $lng, float $toLat, float $toLng): float
    {
        $x = ($toLng - $lng) * 111.32 * cos(deg2rad($lat));
        $y = ($toLat - $lat) * 111.32;

        return sqrt($x * $x + $y * $y);
    }

    private static function key(string $name): string
    {
        return preg_replace('/[^a-z0-9]+/', '', mb_strtolower($name)) ?? '';
    }
}
