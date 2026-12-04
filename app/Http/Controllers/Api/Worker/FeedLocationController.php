<?php

namespace App\Http\Controllers\Api\Worker;

use App\Http\Controllers\Controller;
use App\Services\Geocoder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Where the job feed looks around. By default it is wherever the phone is;
 * the karigar can pick another place instead (a town they are moving to, the
 * area of a site), and go back to "my current location" any time. The choice
 * is kept on the profile, so the feed stays on it until they change it.
 */
class FeedLocationController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'location' => $request->user()->workerProfile()->firstOrCreate([])->feedLocation(),
        ]);
    }

    /**
     * Places for the picker's search box. Call it when the karigar stops
     * typing (or presses search), not on every key: the map service behind it
     * allows about one request a second.
     */
    public function places(Request $request, Geocoder $geocoder): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:120']]);

        return response()->json(['places' => $geocoder->search($data['q'])]);
    }

    /**
     * Pick a place: one from `places` (send its latitude, longitude and
     * label), or a pin dropped on the map (latitude and longitude; the label
     * is looked up). The answer carries the feed's first page around the new
     * place in `jobs`, the same as `GET /jobs` returns, so the app can show
     * it without a second call.
     */
    public function update(Request $request, Geocoder $geocoder): JsonResponse
    {
        $data = $request->validate([
            // profile=true: the pin on the karigar's profile. A karigar who
            // had picked another town had no way back to it (QA 4 Dec 2026).
            'profile' => ['nullable', 'boolean'],
            'latitude' => ['exclude_if:profile,true', 'required', 'numeric', 'between:-90,90'],
            'longitude' => ['exclude_if:profile,true', 'required', 'numeric', 'between:-180,180'],
            'label' => ['nullable', 'string', 'max:150'],
            'all' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $profile = $user->workerProfile()->firstOrCreate([]);

        if ($request->boolean('profile')) {
            if ($profile->latitude === null || $profile->longitude === null) {
                return response()->json([
                    'message' => __('Your profile has no location yet. Add it in Edit Profile.'),
                    'errors' => ['profile' => [__('Your profile has no location yet. Add it in Edit Profile.')]],
                ], 422);
            }
            $data['latitude'] = (float) $profile->latitude;
            $data['longitude'] = (float) $profile->longitude;
            $data['label'] = collect([$profile->area ?? null, $profile->city])->filter()->unique()->join(', ') ?: __('Your profile location');
        }

        $label = trim((string) ($data['label'] ?? ''))
            ?: ($geocoder->reverse((float) $data['latitude'], (float) $data['longitude'])['label'] ?? __('Pinned location'));

        $profile->update([
            'feed_location_label' => $label,
            'feed_latitude' => $data['latitude'],
            'feed_longitude' => $data['longitude'],
        ]);
        $user->setRelation('workerProfile', $profile);

        return response()->json([
            'message' => __('Showing jobs near :place.', ['place' => $label]),
            'location' => $profile->feedLocation(),
            'jobs' => $this->jobs($request, null, null, (bool) ($data['all'] ?? false)),
        ]);
    }

    /**
     * Back to "my current location". Send the phone's `lat` / `lng` to get
     * the feed's first page around it back in `jobs`.
     */
    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'all' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $profile = $user->workerProfile()->firstOrCreate([]);
        $profile->update(['feed_location_label' => null, 'feed_latitude' => null, 'feed_longitude' => null]);
        $user->setRelation('workerProfile', $profile);

        // Without the phone's position the feed falls back to the profile
        // pin; the message said "current location" either way.
        $message = isset($data['lat'])
            ? __('Showing jobs near your current location.')
            : ($profile->latitude !== null && $profile->longitude !== null
                ? __('Showing jobs near your profile location.')
                : __('Showing jobs near your city.'));

        return response()->json([
            'message' => $message,
            'location' => $profile->feedLocation(),
            'jobs' => $this->jobs(
                $request,
                isset($data['lat']) ? (float) $data['lat'] : null,
                isset($data['lng']) ? (float) $data['lng'] : null,
                (bool) ($data['all'] ?? false),
            ),
        ]);
    }

    /**
     * The feed's first page, shaped exactly like `GET /jobs`.
     *
     * @return array<string, mixed>
     */
    private function jobs(Request $request, ?float $lat, ?float $lng, bool $all): array
    {
        return JobController::feed($request->user(), $lat, $lng, $all)
            ->response($request)
            ->getData(true);
    }
}
