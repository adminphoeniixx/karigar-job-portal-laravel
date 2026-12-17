<?php

namespace App\Http\Resources\Api;

use App\Models\JobListing;
use App\Support\JobDetailLabels;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin JobListing
 */
class JobResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'category' => $this->category,
            'skills' => $this->skills ?? [],
            'city' => $this->city,
            'state' => $this->state,
            'location_label' => collect([$this->city, $this->state])->filter()->join(', ') ?: null,
            'wage_min' => $this->wage_min,
            'wage_max' => $this->wage_max,
            'wage_type' => $this->wage_type,
            'wage_label' => $this->resource->wageLabel(),
            'experience_label' => $this->resource->experienceLabel(),
            // on_site | remote | both: a "Work from home" chip on the card.
            'work_mode' => $this->work_mode,
            'work_mode_label' => $this->resource->workModeLabel(),
            // Bonus on top of the pay, for a line under the wage: "Up to ₹2,000 a month · Per-piece rate".
            'incentive_label' => JobDetailLabels::incentive($this->incentive_max, $this->incentive_type, $this->incentive_min),
            // An "Urgent" chip when the employer is hiring immediately.
            // The "Urgent" tag comes only with plans that include it, and none
            // does yet: when the karigar should join is not a tag.
            'urgent' => false,
            'vacancies' => $this->vacancies,
            'created_at' => $this->created_at?->toIso8601String(),
            'created_ago' => $this->created_at?->diffForHumans(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            // km from the karigar, when the list was sorted by distance (JobFeed).
            'distance_km' => array_key_exists('distance_km', $this->resource->getAttributes()) && $this->resource->getAttribute('distance_km') !== null
                ? round((float) $this->resource->getAttribute('distance_km'), 1)
                : null,
            'employer' => $this->whenLoaded('employer', fn () => [
                'id' => $this->employer->id,
                'name' => $this->employer->businessName(),
                'logo_url' => $this->employer->employerProfile?->logo_url,
                // Business verified by the admin; false while verification is switched off.
                'verified' => $this->employer->isKycVerified(),
            ]),
        ];
    }
}
