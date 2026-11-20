<?php

namespace App\Http\Controllers;

use App\Services\Geocoder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Where a form's map pin goes for what was typed: the job form and both
 * profiles ask as the city and address are filled in. Answers
 * `{pin: {latitude, longitude, precision}}`, or `{pin: null}` when nothing
 * matched and the pin should stay where it is.
 */
class MapPinController extends Controller
{
    public function __invoke(Request $request, Geocoder $geocoder): JsonResponse
    {
        // Checked by hand: outside /api a failed validate() redirects.
        $validator = Validator::make($request->query(), [
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $place = $validator->validated();

        return response()->json([
            'pin' => $geocoder->pin($place['address'] ?? null, $place['city'] ?? null, $place['state'] ?? null),
        ]);
    }
}
