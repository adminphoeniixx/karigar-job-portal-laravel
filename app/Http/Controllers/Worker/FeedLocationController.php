<?php

namespace App\Http\Controllers\Worker;

use App\Http\Controllers\Controller;
use App\Services\Geocoder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * The app's "Jobs near …" picker on the website (QA 17 Dec 2026): the feed
 * on Browse Jobs looks around a place the karigar picks (a town they are
 * moving to, a pin on the map) until they go back to their profile location.
 * Same columns as Api\Worker\FeedLocationController.
 */
class FeedLocationController extends Controller
{
    /**
     * Places for the picker's search box. JSON, validated by hand: outside
     * /api a failed validate() redirects.
     */
    public function places(Request $request, Geocoder $geocoder): JsonResponse
    {
        $validator = Validator::make($request->query(), ['q' => ['required', 'string', 'min:2', 'max:120']]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        return response()->json(['places' => $geocoder->search($validator->validated()['q'])]);
    }

    /** A place from the search, or a pin dropped on the map (its name is looked up). */
    public function update(Request $request, Geocoder $geocoder): RedirectResponse
    {
        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'label' => ['nullable', 'string', 'max:150'],
        ]);

        $label = trim((string) ($data['label'] ?? ''))
            ?: ($geocoder->reverse((float) $data['latitude'], (float) $data['longitude'])['label'] ?? __('Pinned location'));

        $profile = $request->user()->workerProfile()->firstOrCreate([]);
        $profile->update([
            'feed_location_label' => $label,
            'feed_latitude' => $data['latitude'],
            'feed_longitude' => $data['longitude'],
        ]);
        $request->user()->setRelation('workerProfile', $profile);

        return back()->with('toast', ['type' => 'success', 'message' => __('Showing jobs near :place.', ['place' => $label])]);
    }

    /** Back to the profile location. */
    public function destroy(Request $request): RedirectResponse
    {
        $profile = $request->user()->workerProfile()->firstOrCreate([]);
        $profile->update(['feed_location_label' => null, 'feed_latitude' => null, 'feed_longitude' => null]);
        $request->user()->setRelation('workerProfile', $profile);

        $message = $profile->latitude !== null && $profile->longitude !== null
            ? __('Showing jobs near your profile location.')
            : __('Showing jobs near your city.');

        return back()->with('toast', ['type' => 'success', 'message' => $message]);
    }
}
