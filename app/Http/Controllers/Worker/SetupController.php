<?php

namespace App\Http\Controllers\Worker;

use App\Http\Controllers\Controller;
use App\Http\Requests\WorkerSetupRequest;
use App\Services\Geocoder;
use App\Support\EmployerSetup;
use App\Support\KarigarArea;
use App\Support\Verification;
use App\Support\Wage;
use App\Support\WorkerSetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Set up your profile" for a karigar who signed up on the website: the
 * app's six registration steps (QA 17 Dec 2026). See {@see WorkerSetup}.
 */
class SetupController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if (! WorkerSetup::needed($user)) {
            return redirect('/worker/jobs');
        }

        $profile = $user->workerProfile;
        $email = (string) $user->email;
        $skills = $profile?->skills ?? [];

        return Inertia::render('worker/Setup', [
            'phone' => $user->phone,
            // Whatever is already on the profile, so nothing is typed twice.
            'saved' => [
                'name' => EmployerSetup::isPlaceholderName($user->name) ? '' : $user->name,
                'email' => str_ends_with($email, '@phone.karigar') ? '' : $email,
                'gender' => $profile?->gender,
                'state' => $profile?->state,
                'city' => $profile?->city,
                'area' => $profile?->area,
                'latitude' => $profile?->latitude,
                'longitude' => $profile?->longitude,
                'travel_radius_km' => $profile?->travel_radius_km ?? 15,
                'spoken_languages' => $profile?->spoken_languages ?? [],
                'education' => $profile?->education,
                'category' => $skills[0] ?? null,
                'skills' => array_values(array_slice($skills, 1)),
                'experience_years' => $profile?->experience_years,
                'expected_wage' => $profile?->expected_wage,
            ],
            'options' => WorkerSetup::options(),
        ]);
    }

    public function store(WorkerSetupRequest $request, Geocoder $geocoder): RedirectResponse
    {
        $user = $request->user();
        abort_unless(WorkerSetup::needed($user), 404);

        $data = $request->validated();

        $user->name = trim($data['name']);
        if (filled($data['email'] ?? null)) {
            $user->email = $data['email'];
        }
        $user->save();

        $profile = $user->workerProfile()->firstOrCreate([]);
        $profile->fill([
            'gender' => $data['gender'],
            'state' => $data['state'],
            'city' => $data['city'],
            'area' => $data['area'] ?? null,
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'travel_radius_km' => $data['travel_radius_km'] ?? 15,
            'spoken_languages' => array_values(array_unique($data['spoken_languages'])),
            'education' => $data['education'],
            // The main craft first: the feed and the employer search match on it.
            'skills' => collect([$data['category'], ...($data['skills'] ?? [])])
                ->map(fn ($s) => trim((string) $s))->filter()
                ->unique(fn (string $s) => mb_strtolower($s))->values()->all(),
            'experience_years' => $data['experience_years'] ?? 0,
            'available' => true,
        ]);

        if (isset($data['expected_wage'])) {
            $profile->expected_wage = $data['expected_wage'];
            $profile->wage_type = Wage::MONTHLY;
        }

        KarigarArea::apply($profile, $data, $geocoder);
        $profile->save();
        $user->setRelation('workerProfile', $profile);

        if (($request->boolean('verify') && Verification::forWorkers()) || WorkerSetup::kycNeeded($user)) {
            return redirect('/kyc');
        }

        return redirect()->intended('/worker/jobs')->with('toast', [
            'type' => 'success',
            'message' => __('Profile created. Here are jobs for you.'),
        ]);
    }
}
