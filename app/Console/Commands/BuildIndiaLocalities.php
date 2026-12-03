<?php

namespace App\Console\Commands;

use App\Support\IndiaAreas;
use App\Support\IndianCities;
use Illuminate\Console\Command;

/**
 * Adds OpenStreetMap's localities (suburb, neighbourhood, quarter: the
 * mohallas) and villages to the area lists, for the places India Post has no
 * office of its own. Each place takes the state, district and PIN code of
 * the nearest mapped post office; one further than NEAR_KM from any is
 * dropped. Reads a TSV of "name, place, latitude, longitude", made from
 * Geofabrik's india-latest.osm.pbf by scripts/osm-localities.py
 * (pip install osmium; python scripts/osm-localities.py in.pbf out.tsv).
 * Run it after `areas:build`.
 */
class BuildIndiaLocalities extends Command
{
    protected $signature = 'areas:localities {tsv : name, place, lat, lng per line (from OpenStreetMap)}';

    protected $description = 'Add OpenStreetMap localities and villages to the State → City → Area lists';

    /** A place further than this from every mapped post office is left out. */
    private const NEAR_KM = 20.0;

    /** Grid cell size in degrees for the nearest-office search. */
    private const CELL = 0.1;

    public function handle(): int
    {
        $file = (string) $this->argument('tsv');
        $handle = is_file($file) ? fopen($file, 'r') : false;

        if ($handle === false) {
            $this->error('TSV not found.');

            return self::FAILURE;
        }

        // Every mapped post office of every state, bucketed by grid cell.
        $grid = [];
        $known = [];

        foreach (IndianCities::states() as $state) {
            $path = IndiaAreas::path($state);

            if (! is_file($path)) {
                continue;
            }

            foreach (json_decode((string) gzdecode((string) file_get_contents($path)), true) as $row) {
                $known[$state][$this->key($row[0]).'|'.$row[2]] = true;

                if ($row[3] !== null) {
                    $grid[$this->cell($row[3], $row[4])][] = [$row[3], $row[4], $state, $row[1], $row[2]];
                }
            }
        }

        $out = [];
        $seen = [];
        [$read, $far, $dupes] = [0, 0, 0];

        while (($line = fgets($handle)) !== false) {
            $parts = explode("\t", rtrim($line, "\r\n"));

            if (count($parts) < 4 || ! is_numeric($parts[2]) || ! is_numeric($parts[3])) {
                continue;
            }

            $read++;
            [$name, , $lat, $lng] = [$this->clean($parts[0]), $parts[1], (float) $parts[2], (float) $parts[3]];

            if ($name === '') {
                continue;
            }

            $office = $this->nearest($grid, $lat, $lng);

            if ($office === null) {
                $far++;

                continue;
            }

            [, , $state, $pincode, $district] = $office;
            $id = $this->key($name).'|'.$district;

            // A post office of the same name in the district already lists it.
            if (isset($known[$state][$id]) || isset($seen[$state][$id])) {
                $dupes++;

                continue;
            }

            $seen[$state][$id] = true;
            $out[$state][] = [$name, $pincode, $district, round($lat, 5), round($lng, 5)];
        }

        fclose($handle);

        if (! is_dir(dirname(IndiaAreas::localitiesPath('Goa')))) {
            mkdir(dirname(IndiaAreas::localitiesPath('Goa')), 0755, true);
        }

        foreach ($out as $state => $list) {
            usort($list, fn (array $a, array $b) => [$a[2], $a[0]] <=> [$b[2], $b[0]]);
            file_put_contents(IndiaAreas::localitiesPath($state), gzencode((string) json_encode($list, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 9));
            $this->line($state.': '.count($list));
        }

        $this->info("Read {$read}, added ".array_sum(array_map('count', $out)).", already a post office {$dupes}, too far {$far}.");

        return self::SUCCESS;
    }

    /**
     * The nearest mapped post office within NEAR_KM.
     *
     * @param  array<string, list<array{0: float, 1: float, 2: string, 3: string, 4: string}>>  $grid
     * @return array{0: float, 1: float, 2: string, 3: string, 4: string}|null
     */
    private function nearest(array $grid, float $lat, float $lng): ?array
    {
        $best = null;
        $bestKm = self::NEAR_KM;
        $reach = (int) ceil(self::NEAR_KM / 111.32 / self::CELL) + 1;
        [$cy, $cx] = [(int) floor($lat / self::CELL), (int) floor($lng / self::CELL)];

        for ($dy = -$reach; $dy <= $reach; $dy++) {
            for ($dx = -$reach; $dx <= $reach; $dx++) {
                foreach ($grid[($cy + $dy).':'.($cx + $dx)] ?? [] as $office) {
                    $x = ($office[1] - $lng) * 111.32 * cos(deg2rad($lat));
                    $y = ($office[0] - $lat) * 111.32;
                    $km = sqrt($x * $x + $y * $y);

                    if ($km < $bestKm) {
                        [$best, $bestKm] = [$office, $km];
                    }
                }
            }
        }

        return $best;
    }

    private function cell(float $lat, float $lng): string
    {
        return (int) floor($lat / self::CELL).':'.(int) floor($lng / self::CELL);
    }

    /** Trims, and turns ALL CAPS or all small letters into Title Case. */
    private function clean(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '', " \t.,-");

        return $name !== '' && ($name === strtoupper($name) || $name === strtolower($name))
            ? ucwords(strtolower($name))
            : $name;
    }

    private function key(string $name): string
    {
        return preg_replace('/[^a-z0-9]+/', '', mb_strtolower($name)) ?? '';
    }
}
