<?php

namespace App\Http\Resources\Api;

use App\Models\EmployerProfile;
use App\Support\ReferenceData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EmployerProfile
 */
class EmployerProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->user?->name,
            // Null until the employer adds a real one; tax invoices go here.
            'email' => $this->user?->contactEmail(),
            'company_name' => $this->company_name,
            'hiring_as' => $this->hiring_as,
            // A business's industry, or an individual's type of work.
            'industry' => $this->industry,
            // What they typed after picking "Other".
            'industry_other' => $this->industry_other,
            'hiring_frequency' => $this->hiring_frequency,
            'hiring_frequency_label' => ReferenceData::HIRING_FREQUENCIES[(string) $this->hiring_frequency] ?? null,
            'company_size' => $this->company_size,
            'hiring_categories' => $this->hiring_categories ?? [],
            'gstin' => $this->gstin,
            // The business PAN from sign-up step 5. Only in this answer, to the employer.
            'pan_number' => $this->pan_number,
            'business_type' => $this->business_type,
            'legal_name' => $this->legal_name,
            'registered_address' => $this->registered_address,
            'phone' => $this->phone ?? $this->user?->phone,
            'about' => $this->about,
            'address' => $this->address,
            // The locality picked under the city.
            'area' => $this->area,
            'city' => $this->city,
            'state' => $this->state,
            'location_label' => collect([$this->city, $this->state])->filter()->join(', ') ?: null,
            'latitude' => $this->latitude !== null ? (float) $this->latitude : null,
            'longitude' => $this->longitude !== null ? (float) $this->longitude : null,
            'logo_url' => $this->logo_url,
            'verified' => (bool) $this->user?->isKycVerified(),
            'rating' => [
                'average' => $this->user?->averageRating() ?? 0.0,
                'count' => $this->user ? $this->user->reviewsReceived()->count() : 0,
            ],
            'completion' => $this->completionPercent(),
        ];
    }

    /**
     * Rough profile-completeness score for the dashboard nudge.
     */
    protected function completionPercent(): int
    {
        $fields = [
            $this->phone ?? $this->user?->phone, $this->about,
            $this->address, $this->city, $this->state, $this->latitude,
            $this->industry, $this->hiring_categories ?: null,
        ];

        // Someone hiring for their own home has no business name or GSTIN.
        // A business without GST counts its PAN instead.
        if ($this->hiring_as !== 'individual') {
            array_push($fields, $this->company_name, $this->gstin ?: $this->pan_number);
        }

        $filled = collect($fields)->filter(fn ($v) => $v !== null && $v !== '')->count();

        return (int) round($filled / count($fields) * 100);
    }
}
