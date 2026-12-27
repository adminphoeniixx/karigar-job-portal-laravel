<?php

namespace App\Http\Controllers;

use App\Http\Requests\EmployerProfileUpdateRequest;
use App\Services\BunnyCdn;
use App\Support\EmployerSetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class EmployerProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        $profile = $request->user()->employerProfile()->firstOrCreate([]);
        $email = $request->user()->email;

        return Inertia::render('profile/Employer', [
            'profile' => $profile,
            // Hide the phone-OTP placeholder so the field reads as "not set yet".
            'email' => str_ends_with((string) $email, '@phone.karigar') ? null : $email,
            // Contact person, industry, size and "usually hiring", as the
            // app's profile edit has them (QA 17 Dec 2026).
            'contactName' => EmployerSetup::isPlaceholderName($request->user()->name) ? '' : $request->user()->name,
            // Checked against the documents, so it no longer changes here.
            'legalNameLocked' => filled($profile->legal_name) && $request->user()->employerAccount()->isKycVerified(),
            'options' => EmployerSetup::options(),
        ]);
    }

    public function update(EmployerProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $profile = $user->employerProfile()->firstOrCreate([]);

        // A business or contractor keeps a company name: it is what karigars
        // see on its jobs (QA 17 Dec 2026). Someone hiring for their home has none.
        if ($profile->hiring_as !== 'individual' && $request->exists('company_name') && blank($request->validated('company_name'))) {
            throw ValidationException::withMessages(['company_name' => __('Enter your business or company name.')]);
        }

        if ($profile->hiring_as !== 'individual' && $request->exists('legal_name') && blank($request->validated('legal_name'))) {
            throw ValidationException::withMessages(['legal_name' => __('Enter the legal name, as on your GST certificate or PAN card.')]);
        }

        $profile->fill($request->safe()->except('logo', 'email', 'finish', 'name'));
        if ($profile->industry !== 'Other') {
            $profile->industry_other = null;
        }

        if ($request->filled('name')) {
            $name = trim((string) $request->validated('name'));
            if (mb_strlen($name) < 2 || EmployerSetup::isPlaceholderName($name)) {
                throw ValidationException::withMessages(['name' => __('Enter your name.')]);
            }
            $user->name = $name;
            $user->save();
        }

        if ($request->filled('email')) {
            $user->email = $request->validated('email');
            $user->save();
        }

        if ($request->hasFile('logo')) {
            if ($profile->logo_path) {
                BunnyCdn::delete($profile->logo_path);
            }
            $profile->logo_path = BunnyCdn::upload($request->file('logo'), 'logos');
        }

        $profile->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('employer.profile.edit');
    }
}
