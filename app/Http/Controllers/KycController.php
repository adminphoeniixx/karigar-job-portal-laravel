<?php

namespace App\Http\Controllers;

use App\Enums\KycStatus;
use App\Http\Requests\KycSubmitRequest;
use App\Http\Resources\Api\KycResource;
use App\Services\Kyc\KycAutoVerifier;
use App\Services\KycSubmission;
use App\Support\EmployerSetup;
use App\Support\EmployerVerification;
use App\Support\Gstin;
use App\Support\KycRequirements;
use App\Support\WorkerSetup;
use App\Support\WorkerVerification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Verification on the web: Aadhaar alone for a worker, business details and
 * the documents for its business type for an employer. Aadhaar can come from
 * DigiLocker (which on its own verifies a worker); any document can be
 * swapped for an alternate ID the admin checks by hand.
 */
class KycController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();
        $account = $user->isEmployer() ? $user->employerAccount() : $user;
        $profile = $user->isEmployer() ? $account->employerProfile : null;
        $kyc = $account->kyc;
        // Hiring for their own home: the type and the name are known already.
        $household = $profile?->hiring_as === 'individual';
        $signingUp = WorkerSetup::kycNeeded($user) || EmployerSetup::kycNeeded($user);
        $reference = KycRequirements::reference();

        if ($signingUp) {
            $reference['photo_required']['worker'] = true;
        }

        return Inertia::render('kyc/Submit', [
            'role' => $user->isEmployer() ? 'employer' : 'worker',
            // Masked values only; raw numbers and file paths never leave the server.
            'kyc' => $kyc ? (new KycResource($kyc))->resolve($request) : null,
            'business' => $profile ? [
                'business_type' => $profile->business_type ?? ($household ? 'individual' : null),
                'legal_name' => $profile->legal_name ?? $profile->company_name ?? ($household ? $account->name : null),
                'registered_address' => $profile->registered_address ?? $profile->address,
                // The GST / PAN typed on sign-up step 5, so the proofs page
                // asks only for the photos. The GST stays filled in on a
                // resubmission too, since an empty box means "no GST". The PAN
                // only before the first one (then it is shown masked); typed
                // without a PAN, a GSTIN carries it in characters 3-12.
                'gstin' => $profile->gstin,
                'pan_number' => $kyc ? null : ($profile->pan_number ?? Gstin::pan($profile->gstin)),
            ] : null,
            'verification' => $user->isEmployer() ? EmployerVerification::summary($account) : null,
            'applyVerification' => $user->isWorker() ? WorkerVerification::summary($account) : null,
            'digilocker' => KycAutoVerifier::digilockerSummary($account),
            'digilockerGst' => $user->isEmployer() ? KycAutoVerifier::gstSummary($account) : null,
            'autoVerify' => KycAutoVerifier::enabled(),
            'reference' => $reference,
            // The last step of sign-up: nothing else opens before it.
            'signingUp' => $signingUp,
        ]);
    }

    public function store(KycSubmitRequest $request): RedirectResponse
    {
        $user = $request->user();
        $signingUp = WorkerSetup::kycNeeded($user) || EmployerSetup::kycNeeded($user);
        $kyc = KycSubmission::save($request, $user->isEmployer() ? $user->employerAccount() : $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => $kyc->status === KycStatus::Verified
            ? __('You are verified.')
            : __('Submitted for review.')]);

        return $signingUp
            ? redirect($user->isEmployer() ? '/dashboard' : '/worker/jobs')
            : to_route('kyc.show');
    }
}
