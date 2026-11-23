<?php

namespace App\Support;

/**
 * Every city and town of India by state, with its centre and population:
 * resources/data/indian-cities.php (~8,900 places, every district included).
 *
 * The list is generated, not hand-written: the old curated major cities
 * (centres from Nominatim), every district and every city/town on Wikidata,
 * and the GeoNames towns with a census population, merged and de-duplicated
 * per state. The web dropdowns read the same names from
 * resources/js/data/indianCities.json, generated alongside it.
 */
final class IndianCities
{
    /** @var array<string, array<string, array{0: float|null, 1: float|null, 2: int}>>|null */
    private static ?array $data = null;

    /**
     * @return array<string, array<string, array{0: float|null, 1: float|null, 2: int}>> state => city => [latitude, longitude, population]
     */
    public static function all(): array
    {
        return self::$data ??= require resource_path('data/indian-cities.php');
    }

    /**
     * @return list<string>
     */
    public static function states(): array
    {
        return array_keys(self::all());
    }

    /**
     * The cities of one state, A–Z. The state matches regardless of case.
     *
     * @return list<string>
     */
    public static function citiesFor(?string $state): array
    {
        $cities = self::citiesOf($state);

        return $cities === null ? [] : array_map('strval', array_keys($cities));
    }

    /**
     * Cities of any state whose name matches the text, for a search box over
     * the whole country ("Get karigars from → From a city"): the exact name
     * first, then names starting with it, then a word starting with it, then
     * names holding it; within each, bigger places first.
     *
     * @return list<array{city: string, state: string}>
     */
    public static function search(string $text, int $limit = 8): array
    {
        $normal = fn (string $s) => trim(preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower($s)));
        $q = $normal($text);

        if ($q === '') {
            return [];
        }

        $found = [];

        foreach (self::all() as $state => $cities) {
            foreach ($cities as $city => $place) {
                $name = $normal((string) $city);
                $rank = match (true) {
                    $name === $q => 0,
                    str_starts_with($name, $q) => 1,
                    str_contains(' '.$name, ' '.$q) => 2,
                    str_contains($name, $q) => 3,
                    default => null,
                };

                if ($rank !== null) {
                    $found[] = ['city' => (string) $city, 'state' => (string) $state, 'rank' => $rank, 'population' => (int) ($place[2] ?? 0)];
                }
            }
        }

        usort($found, fn (array $a, array $b) => [$a['rank'], -$a['population'], $a['city']] <=> [$b['rank'], -$b['population'], $b['city']]);

        return array_map(fn (array $f) => ['city' => $f['city'], 'state' => $f['state']], array_slice($found, 0, $limit));
    }

    /**
     * @return array<string, array{0: float|null, 1: float|null, 2: int}>|null
     */
    private static function citiesOf(?string $state): ?array
    {
        $state = trim((string) $state);

        if ($state === '') {
            return null;
        }

        $all = self::all();

        if (isset($all[$state])) {
            return $all[$state];
        }

        foreach ($all as $name => $cities) {
            if (strcasecmp($name, $state) === 0) {
                return $cities;
            }
        }

        return null;
    }
}
