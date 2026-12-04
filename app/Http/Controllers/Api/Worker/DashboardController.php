<?php

namespace App\Http\Controllers\Api\Worker;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\JobResource;
use App\Http\Resources\Api\WorkerProfileResource;
use App\Services\Kyc\KycAutoVerifier;
use App\Support\JobFeed;
use App\Support\Verification;
use App\Support\WorkerVerification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Everything the worker home screen needs in one call.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $profile = $user->workerProfile()->firstOrCreate([]);
        $profile->setRelation('user', $user);
        // The feed below reads the profile too; no second query for it.
        $user->setRelation('workerProfile', $profile);
        $profileData = (new WorkerProfileResource($profile))->toArray($request);
        $verificationEnabled = Verification::forWorkers();
        $kyc = $verificationEnabled ? $user->kyc : null;

        // The top of the karigar's own feed: their categories, nearest first
        // from the phone's position when the app sends it.
        $point = $request->validate([
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
        ]);
        // Not available for work: no jobs on the home screen either.
        $jobFeed = $profile->available === false ? null : JobFeed::for(
            $user,
            isset($point['lat']) ? (float) $point['lat'] : null,
            isset($point['lng']) ? (float) $point['lng'] : null,
        );
        $feed = $jobFeed?->query();
        $latest = $feed ? (clone $feed)->limit(5)->get() : collect();

        return response()->json([
            'greeting' => $user->name,
            'profile' => $profileData,
            'stats' => [
                // The karigar's own feed, as the web dashboard counts it: their
                // categories, minus jobs they already applied to.
                'available_jobs' => $feed ? (clone $feed)->reorder()->count() : 0,
                // Withdrawn ones don't count as applied (QA 4 Dec 2026: the
                // tile said 22 with one taken back).
                'applications' => $user->applications()->where('status', '!=', ApplicationStatus::Withdrawn)->count(),
                'saved_jobs' => $user->savedJobs()->count(),
                // null while verification is switched off, so the app shows no
                // KYC prompt at all rather than a misleading "Not submitted".
                'kyc_status' => $verificationEnabled ? ($kyc?->status->value ?? 'not_submitted') : null,
                'kyc_status_label' => $verificationEnabled ? ($kyc?->status->label() ?? 'Not submitted') : null,
                'profile_completion' => $profileData['completion'],
                'unread_notifications' => $user->unreadNotifications()->count(),
            ],
            // Admin-controlled feature flags; the app hides its KYC screens when
            // verification_enabled is false.
            'features' => [
                'verification_enabled' => $verificationEnabled,
                // Applying needs a verified KYC; see `verification` below.
                'verification_required_to_apply' => WorkerVerification::required(),
                // DigiLocker + registry checks are live; offer "Verify with DigiLocker".
                'auto_verification_enabled' => $verificationEnabled && KycAutoVerifier::enabled(),
            ],
            // can_apply false = show `message` and send the karigar to KYC.
            'verification' => WorkerVerification::summary($user),
            'latest_jobs' => JobResource::collection($latest),
            // What "Latest jobs near you" is near: the phone, or a place the
            // karigar picked (see /worker/feed-location).
            // `mode` says what the distances are measured from: chosen |
            // current | profile | city | none. It said "current" even when
            // the phone sent no position and the profile pin was used.
            'feed_location' => [
                ...$profile->feedLocation(),
                // And the point itself, so the map picker opens there.
                ...($jobFeed ? array_filter([
                    'mode' => $jobFeed->meta()['location'],
                    'latitude' => $jobFeed->meta()['latitude'],
                    'longitude' => $jobFeed->meta()['longitude'],
                ], fn ($value) => $value !== null) : []),
            ],
        ]);
    }
}
