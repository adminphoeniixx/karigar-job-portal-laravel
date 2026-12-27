<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\BusinessName;
use App\Rules\SafeUpload;
use App\Rules\ValidGstin;
use App\Services\BunnyCdn;
use App\Support\Gstin;
use App\Support\ReferenceData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin → Employers → Edit (QA 17 Dec 2026): the admin corrects an
 * employer's business profile — company name, contact person, location,
 * GSTIN, logo and the rest — for an employer who cannot, or got it wrong.
 */
class EmployerProfileController extends Controller
{
    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isEmployer() && $user->employerAccount()->is($user), 404);

        if (is_string($request->input('gstin'))) {
            $request->merge(['gstin' => Gstin::normalize($request->input('gstin')) ?: null]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'hiring_as' => ['nullable', 'string', Rule::in(ReferenceData::HIRING_AS)],
            'company_name' => ['required_unless:hiring_as,individual', 'nullable', 'string', 'max:255', new BusinessName],
            'legal_name' => ['required_unless:hiring_as,individual', 'nullable', 'string', 'min:2', 'max:150', new BusinessName],
            'industry' => ['nullable', 'string', 'max:120'],
            'industry_other' => ['nullable', 'string', 'max:100'],
            'company_size' => ['nullable', 'string', Rule::in(ReferenceData::COMPANY_SIZES)],
            'hiring_categories' => ['nullable', 'array', 'max:20'],
            'hiring_categories.*' => ['string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20'],
            'gstin' => ['nullable', 'string', new ValidGstin],
            'address' => ['nullable', 'string', 'max:500'],
            'area' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'about' => ['nullable', 'string', 'max:2000'],
            'logo' => ['nullable', 'image', 'max:2048', new SafeUpload],
            'remove_logo' => ['nullable', 'boolean'],
        ], [
            'company_name.required_unless' => __('Enter the business or company name.'),
            'legal_name.required_unless' => __('Enter the legal name, as on the GST certificate or PAN card.'),
        ]);

        $user->name = trim($data['name']);
        // An OTP account's placeholder email stays until a real one is given.
        if (filled($data['email'] ?? null)) {
            $user->email = $data['email'];
        }
        $user->save();

        $profile = $user->employerProfile()->firstOrCreate([]);
        // An individual's legal name is the one on their Aadhaar, from KYC: left as it is.
        $individual = ($data['hiring_as'] ?? null) === 'individual';
        $profile->fill(collect($data)->except('name', 'email', 'logo', 'remove_logo', ...($individual ? ['legal_name'] : []))->all());

        if ($profile->hiring_as === 'individual') {
            $profile->company_name = null;
            $profile->company_size = null;
        }
        if ($profile->industry !== 'Other') {
            $profile->industry_other = null;
        }

        if ($request->hasFile('logo') || $request->boolean('remove_logo')) {
            if ($profile->logo_path) {
                BunnyCdn::delete($profile->logo_path);
            }
            $profile->logo_path = $request->hasFile('logo') ? BunnyCdn::upload($request->file('logo'), 'logos') : null;
        }

        $profile->save();

        return back()->with('toast', ['type' => 'success', 'message' => __('Profile of :name saved.', ['name' => $profile->company_name ?: $user->name])]);
    }
}
