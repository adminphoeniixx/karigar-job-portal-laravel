<?php

namespace App\Http\Controllers\Employer;

use App\Http\Controllers\Controller;
use App\Http\Requests\EmployerSetupRequest;
use App\Rules\BusinessName;
use App\Support\EmployerSetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Set up your profile": the employer app's sign-up steps on the website
 * (QA 17 Dec 2026). {@see EmployerSetup}
 */
class SetupController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if (! EmployerSetup::needed($user)) {
            return redirect('/dashboard');
        }

        $profile = $user->employerProfile()->firstOrCreate([]);

        return Inertia::render('employer/Setup', [
            'phone' => $user->phone,
            // What is already saved (an older half-filled profile), so nothing is asked twice.
            'saved' => [
                'name' => EmployerSetup::isPlaceholderName($user->name) ? '' : $user->name,
                'hiring_as' => $profile->hiring_as,
                'company_name' => BusinessName::looksLikeName($profile->company_name) ? $profile->company_name : '',
                'legal_name' => $profile->legal_name ?? '',
                'industry' => $profile->industry,
                'industry_other' => $profile->industry_other ?? '',
                'company_size' => $profile->company_size,
                'hiring_frequency' => $profile->hiring_frequency,
                'hiring_categories' => $profile->hiring_categories ?? [],
                'state' => $profile->state ?? '',
                'city' => $profile->city ?? '',
                'area' => $profile->area ?? '',
                'address' => $profile->address ?? '',
                'latitude' => $profile->latitude,
                'longitude' => $profile->longitude,
                'gstin' => $profile->gstin ?? '',
                'pan_number' => $profile->pan_number ?? '',
            ],
            // Step 5 is the KYC: only for who still owes it. An older account
            // here for its legal name alone is not asked.
            'options' => ['verification' => EmployerSetup::kycNeeded($user)] + EmployerSetup::options(),
        ]);
    }

    public function store(EmployerSetupRequest $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless(EmployerSetup::needed($user), 404);

        $kycNeeded = EmployerSetup::kycNeeded($user);

        $user->update(['name' => trim($request->validated('name'))]);

        $data = $request->safe()->except('name', 'logo', 'email', 'finish');

        // Someone hiring for their own home has no business, nor its size.
        if ($data['hiring_as'] === 'individual') {
            $data['company_name'] = null;
            $data['company_size'] = null;
            // Theirs is the name on their Aadhaar, from the KYC page.
            unset($data['legal_name']);
        } else {
            $data['hiring_frequency'] = null;
        }

        // GST and PAN are only for step 5.
        if (! $kycNeeded) {
            unset($data['gstin'], $data['pan_number']);
        }

        $user->employerProfile()->firstOrCreate([])->fill($data)->save();

        // On to the document photos, the end of sign-up.
        if ($kycNeeded) {
            if ($data['hiring_as'] !== 'individual') {
                Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile saved. Now add a photo of your PAN card, and of your GST certificate if you have a GST.')]);
            }

            return redirect('/kyc');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Your profile is ready. Post your first job!')]);

        return redirect('/dashboard');
    }
}
