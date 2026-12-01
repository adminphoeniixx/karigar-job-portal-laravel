<?php

namespace App\Console\Commands;

use App\Support\IndiaAreas;
use App\Support\IndianCities;
use Illuminate\Console\Command;

/**
 * Builds the area lists {@see IndiaAreas} reads from India Post's All India
 * Pincode Directory (data.gov.in, "OfficeName, Pincode, District, StateName,
 * Latitude, Longitude" CSV). Run it again when a newer directory is out.
 */
class BuildIndiaAreas extends Command
{
    protected $signature = 'areas:build {csv : path to the pincode directory CSV}';

    protected $description = 'Build the State → City → Area lists from the India Post pincode CSV';

    /** A post office further than this from its district's middle is mapped wrong. */
    private const OUTLIER_KM = 150;

    public function handle(): int
    {
        $handle = is_file((string) $this->argument('csv')) ? fopen((string) $this->argument('csv'), 'r') : false;

        if ($handle === false) {
            $this->error('CSV not found.');

            return self::FAILURE;
        }

        $head = array_flip(array_map('strtolower', (array) fgetcsv($handle, escape: '')));
        $states = [];

        foreach (IndianCities::states() as $state) {
            $states[$this->key($state)] = $state;
        }

        // The directory's longer or older spellings.
        $states[$this->key('The Dadra And Nagar Haveli And Daman And Diu')] = 'Dadra and Nagar Haveli and Daman and Diu';

        $rows = [];

        while (($line = fgetcsv($handle, escape: '')) !== false) {
            $state = $states[$this->key((string) ($line[$head['statename']] ?? ''))] ?? null;
            $name = $this->areaName((string) ($line[$head['officename']] ?? ''));

            if ($state === null || $name === '') {
                continue;
            }

            [$lat, $lng] = [$line[$head['latitude']] ?? null, $line[$head['longitude']] ?? null];
            // Anything outside India (blank, "NA", swapped) counts as unmapped.
            $mapped = is_numeric($lat) && is_numeric($lng) && $lat > 6 && $lat < 37.6 && $lng > 68 && $lng < 97.5;

            $rows[$state][] = [
                $name,
                (string) $line[$head['pincode']],
                ucwords(strtolower((string) $line[$head['district']])),
                $mapped ? round((float) $lat, 5) : null,
                $mapped ? round((float) $lng, 5) : null,
            ];
        }

        fclose($handle);

        if (! is_dir(dirname(IndiaAreas::path('Goa')))) {
            mkdir(dirname(IndiaAreas::path('Goa')), 0755, true);
        }

        foreach ($rows as $state => $list) {
            $list = $this->dropOutliers($list);
            usort($list, fn (array $a, array $b) => [$a[2], $a[0], $a[1]] <=> [$b[2], $b[0], $b[1]]);
            file_put_contents(IndiaAreas::path($state), gzencode((string) json_encode($list, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 9));
            $this->line($state.': '.count($list));
        }

        $missing = array_diff(IndianCities::states(), array_keys($rows));

        if ($missing !== []) {
            $this->warn('No areas for: '.implode(', ', $missing));
        }

        return self::SUCCESS;
    }

    /**
     * Unmaps the coordinates that sit far from the rest of their district, so
     * one wrong row does not put an area into another city.
     *
     * @param  list<array{0: string, 1: string, 2: string, 3: float|null, 4: float|null}>  $rows
     * @return list<array{0: string, 1: string, 2: string, 3: float|null, 4: float|null}>
     */
    private function dropOutliers(array $rows): array
    {
        $points = [];

        foreach ($rows as $row) {
            if ($row[3] !== null) {
                $points[$row[2]][0][] = $row[3];
                $points[$row[2]][1][] = $row[4];
            }
        }

        $median = function (array $values): float {
            sort($values);

            return $values[intdiv(count($values), 2)];
        };
        $middle = array_map(fn (array $p) => [$median($p[0]), $median($p[1])], $points);

        foreach ($rows as &$row) {
            if ($row[3] === null) {
                continue;
            }

            [$lat, $lng] = $middle[$row[2]];
            $km = sqrt((($row[3] - $lat) * 111.32) ** 2 + (($row[4] - $lng) * 111.32 * cos(deg2rad($lat))) ** 2);

            if ($km > self::OUTLIER_KM) {
                $row[3] = $row[4] = null;
            }
        }

        return $rows;
    }

    /** "Sanganer S.O (Jaipur)" → "Sanganer". */
    private function areaName(string $office): string
    {
        $name = preg_replace('/\([^)]*\)/u', ' ', $office) ?? '';
        $name = preg_replace('/\b(?:G\.?P\.?O|B\.?O|S\.?O|H\.?O|P\.?O|MDG)\b\.?/i', ' ', $name) ?? '';
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '', " \t.,-");

        // All capitals or all small letters read badly in a list.
        return $name !== '' && ($name === strtoupper($name) || $name === strtolower($name))
            ? ucwords(strtolower($name))
            : $name;
    }

    private function key(string $name): string
    {
        return preg_replace('/[^a-z]+/', '', strtolower(str_replace('&', 'and', $name))) ?? '';
    }
}
