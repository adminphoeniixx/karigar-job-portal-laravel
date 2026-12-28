<?php

namespace App\Http\Controllers;

use App\Services\Geocoder;
use App\Support\IndianCities;
use App\Support\KarigarLocation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Where a form's map pin goes for what was typed: the job form and both
 * profiles ask as the city and address are filled in. Answers
 * `{pin: {latitude, longitude, precision}}`, or `{pin: null}` when nothing
 * matched and the pin should stay where it is.
 *
 * The other way round, `latitude` and `longitude` ("Use my location") answer
 * `{place: {state, city, area}}`, spelled as in our own lists so the form's
 * dropdowns can pick them.
 */
class MapPinController extends Controller
{
    /** What the map adds to a city's name: "Jaipur Municipal Corporation". */
    private const CITY_WORDS = '/\s+(municipal\s+corporation|nagar\s+(nigam|palika|parishad|panchayat)|tehsil|district|cantonment|city)$/i';

    public function __invoke(Request $request, Geocoder $geocoder): JsonResponse
    {
        // Checked by hand: outside /api a failed validate() redirects.
        $validator = Validator::make($request->query(), [
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $place = $validator->validated();

        if (isset($place['latitude'], $place['longitude'])) {
            return response()->json(['place' => $this->placeAt((float) $place['latitude'], (float) $place['longitude'], $geocoder)]);
        }

        return response()->json([
            'pin' => $geocoder->pin($place['address'] ?? null, $place['city'] ?? null, $place['state'] ?? null),
        ]);
    }

    /**
     * @return array{state: string, city: string|null, area: string|null}|null
     */
    private function placeAt(float $latitude, float $longitude, Geocoder $geocoder): ?array
    {
        $found = $geocoder->reverse($latitude, $longitude);
        $state = $this->listed(IndianCities::states(), $found['state'] ?? null);

        if ($found === null || $state === null) {
            return null;
        }

        $cities = IndianCities::all()[$state] ?? [];

        return [
            'state' => $state,
            // The map names villages our list does not have: the closest
            // listed town then, when there is one around.
            'city' => $this->listed($names = array_map(strval(...), array_keys($cities)), $found['city'])
                ?? $this->listed($names, preg_replace(self::CITY_WORDS, '', (string) $found['city']))
                ?? $this->closest($cities, $latitude, $longitude),
            'area' => $found['area'],
        ];
    }

    /**
     * @param  list<string>  $names
     */
    private function listed(array $names, ?string $name): ?string
    {
        $wanted = mb_strtolower(trim((string) $name));

        return collect($names)->first(fn (string $known) => mb_strtolower($known) === $wanted);
    }

    /**
     * @param  array<string, array{0: float|null, 1: float|null, 2: int}>  $cities
     */
    private function closest(array $cities, float $latitude, float $longitude): ?string
    {
        $best = null;
        $least = 30.0;

        foreach ($cities as $name => $city) {
            if ($city[0] === null || $city[1] === null) {
                continue;
            }

            $km = KarigarLocation::km([$latitude, $longitude], [(float) $city[0], (float) $city[1]]);

            if ($km < $least) {
                [$best, $least] = [(string) $name, $km];
            }
        }

        return $best;
    }
}
