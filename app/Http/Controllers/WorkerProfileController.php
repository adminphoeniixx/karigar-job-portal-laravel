<?php

namespace App\Http\Controllers;

use App\Http\Requests\WorkerProfileUpdateRequest;
use App\Services\BunnyCdn;
use App\Services\Geocoder;
use App\Support\EmployerSetup;
use App\Support\KarigarArea;
use App\Support\ReferenceData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WorkerProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        $profile = $request->user()->workerProfile()->firstOrCreate([]);
        $email = $request->user()->email;

        return Inertia::render('profile/Worker', [
            'profile' => $profile,
            // Hide the phone-OTP placeholder so the field reads as "not set yet".
            'email' => str_ends_with((string) $email, '@phone.karigar') ? null : $email,
            // Resume lives on its own routes (own upload form), so it travels
            // as its own prop rather than as part of the profile payload.
            'resume' => $profile->resumeSummary(),
            // Choices for pay mode and the questions employers filter on (QA 7 Dec 2026).
            'name' => EmployerSetup::isPlaceholderName($request->user()->name) ? '' : $request->user()->name,
            'options' => [
                'spoken_languages' => ReferenceData::SPOKEN_LANGUAGES,
                'education_levels' => ReferenceData::EDUCATION_LEVELS,
                'wage_types' => ReferenceData::options(ReferenceData::WORKER_WAGE_TYPES),
                'english_levels' => ReferenceData::options(ReferenceData::WORKER_ENGLISH_LEVELS),
                'resources' => ReferenceData::options(ReferenceData::WORKER_RESOURCES),
                'shifts' => ReferenceData::options(ReferenceData::SHIFT_LABELS),
            ],
        ]);
    }

    /**
     * The "Available for work" switch, on its own (the Browse Jobs banner).
     */
    public function availability(Request $request): RedirectResponse
    {
        $data = $request->validate(['available' => ['required', 'boolean']]);

        $request->user()->workerProfile()->firstOrCreate([])->update(['available' => $data['available']]);

        return back();
    }

    public function update(WorkerProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $profile = $user->workerProfile()->firstOrCreate([]);
        $profile->fill($request->safe()->except('avatar', 'email', 'location_source', 'name'));

        if ($request->filled('name')) {
            $name = trim((string) $request->validated('name'));
            if (EmployerSetup::isPlaceholderName($name)) {
                throw ValidationException::withMessages(['name' => __('Enter your name.')]);
            }
            $user->name = $name;
            $user->save();
        }
        KarigarArea::apply($profile, $request->validated(), app(Geocoder::class));

        if ($request->filled('email')) {
            $user->email = $request->validated('email');
            $user->save();
        }

        if ($request->hasFile('avatar')) {
            if ($profile->avatar_path) {
                BunnyCdn::delete($profile->avatar_path);
            }
            $profile->avatar_path = BunnyCdn::upload($request->file('avatar'), 'avatars');
        }

        $profile->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('worker.profile.edit');
    }
}
