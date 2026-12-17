<?php

namespace App\Http\Resources\Api;

use App\Models\JobListing;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Full job detail for the job-show screen. The controller attaches
 * `employer_rating`, `application` and `is_saved` via ->additional().
 *
 * @mixin JobListing
 */
class JobDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $canCall = $this->contact_mode !== 'apply';

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'category' => $this->category,
            'skills' => $this->skills ?? [],
            'wage_min' => $this->wage_min,
            'wage_max' => $this->wage_max,
            'wage_type' => $this->wage_type,
            // Pre-formatted so every client renders the same string without
            // re-deriving it from min/max/type. "Not disclosed" when unset.
            'wage_label' => $this->resource->wageLabel(),
            'address' => $this->address,
            'city' => $this->city,
            'state' => $this->state,
            'location_label' => collect([
                $this->address,
                // Not twice when the address already names the area.
                $this->area !== null && ! str_contains(mb_strtolower((string) $this->address), mb_strtolower($this->area)) ? $this->area : null,
                $this->city,
                $this->state,
            ])->filter()->join(', ') ?: null,
            // km from the karigar, as on the job card (null without a point).
            'distance_km' => $this->resource->getAttribute('distance_km'),
            'latitude' => $this->latitude !== null ? (float) $this->latitude : null,
            'longitude' => $this->longitude !== null ? (float) $this->longitude : null,
            // Where the work is done (on_site | remote | both) and how the
            // interview is held (on_site | remote), with labels to show.
            'work_mode' => $this->work_mode,
            'work_mode_label' => $this->resource->workModeLabel(),
            'interview_mode' => $this->interview_mode,
            'interview_mode_label' => $this->resource->interviewModeLabel(),
            'vacancies' => $this->vacancies,
            'experience_min' => $this->experience_min,
            'experience_max' => $this->experience_max,
            'experience_label' => $this->resource->experienceLabel(),
            'shift' => $this->shift,
            // Every shift offered (QA 7 Dec 2026), with their names.
            'shifts' => $this->resource->shiftList(),
            'shift_labels' => $this->resource->shiftLabels(),
            'shift_start' => $this->shift_start,
            'shift_end' => $this->shift_end,
            // Rotational: each shift ("1st shift", start, end, label).
            'shift_timings' => $this->resource->shiftTimingsList(),
            // Flexible: hours per day / week and the core window.
            'work_hours' => $this->shift === 'flexible' ? $this->work_hours : null,
            'work_hours_period' => $this->shift === 'flexible' ? $this->work_hours_period : null,
            'core_start' => $this->shift === 'flexible' ? $this->core_start : null,
            'core_end' => $this->shift === 'flexible' ? $this->core_end : null,
            // Every shift type in one line: what to show when space is short.
            'shift_hours_label' => $this->resource->shiftHoursLabel(),
            // male | female | both, or null when the job does not say.
            'gender' => $this->gender,
            'gender_label' => $this->resource->genderLabel(),
            'perks' => $this->perks ?? [],
            'contact_mode' => $this->contact_mode,
            // Only exposed when the employer allows calling: the number, and
            // who picks up.
            'contact_phone' => $this->when($canCall, $this->contact_phone),
            'contact_name' => $this->when($canCall, $this->contact_name),
            'contact_designation' => $this->when($canCall, $this->contact_designation),
            'contact_company' => $this->when($canCall, $this->contact_company),
            'contact_email' => $this->when($canCall, $this->contact_email),
            'contact_address' => $this->when($canCall, $this->contact_address),
            'requires_worker_fee' => $this->requires_worker_fee,
            'worker_fee_amount' => $this->worker_fee_amount,
            // Who it is for, reach, bonus, days, interview hours and place,
            // urgency, other requirements, with labels (2026-11-19, 2026-11-22).
            ...$this->resource->detailFields(),
            'created_at' => $this->created_at?->toIso8601String(),
            'created_ago' => $this->created_at?->diffForHumans(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'employer' => [
                'id' => $this->employer->id,
                'name' => $this->employer->businessName(),
                'logo_url' => $this->employer->employerProfile?->logo_url,
                // Business verified by the admin; false while verification is switched off.
                'verified' => $this->employer->isKycVerified(),
            ],
        ];
    }
}
