<?php

namespace App\Http\Resources\Api;

use App\Models\User;
use App\Support\EmployerSetup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Team members work under the owner's company. Their own empty profile
        // sent them into the app's sign-up form.
        $staff = $this->isEmployer() && $this->teamMembership !== null;
        $company = ($staff ? $this->employerAccount() : $this->resource)->employerProfile;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'role' => $this->role->value,
            'locale' => $this->locale,
            'avatar_url' => $this->workerProfile?->avatar_url ?? $company?->logo_url,
            'company_name' => $company?->company_name,
            // Set once the employer finishes sign-up. Null
            // means sign-up is not done: the app sends them back to it. An
            // individual has no company name, so that could not tell.
            'hiring_as' => $company?->hiring_as ?? ($staff ? 'business' : null),
            // Compulsory for a business (27 Dec 2026): the app asks an owner
            // who has none. Team members are not asked, so it is not sent.
            ...($this->isEmployer() && ! $staff ? [
                'legal_name' => $company?->legal_name,
                // True until the sign-up documents are sent: the app opens
                // sign-up on its last step.
                'kyc_needed' => EmployerSetup::kycNeeded($this->resource),
            ] : []),
            'rating' => [
                'average' => $this->averageRating(),
                'count' => $this->reviewsReceived()->count(),
            ],
        ];
    }
}
