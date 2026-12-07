<?php

namespace App\Http\Resources\Api;

use App\Enums\ApplicationStatus;
use App\Models\JobListing;
use App\Services\ContactEmails;
use App\Support\JobModeration;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A job as its owner (the employer) sees it — includes applicant counts and
 * the full editable field set. Counts are eager-loaded by the controller via
 * withCount(); missing counts fall back to a query.
 *
 * @mixin JobListing
 */
class EmployerJobResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'category' => $this->category,
            'skills' => $this->skills ?? [],
            'wage_min' => $this->wage_min,
            'wage_max' => $this->wage_max,
            'wage_type' => $this->wage_type,
            // Same wording as the worker app and the web: "₹23,400 – ₹28,600 / month".
            'wage_label' => $this->resource->wageLabel(),
            // The street address the map pin is placed from.
            'address' => $this->address,
            'city' => $this->city,
            'state' => $this->state,
            'location_label' => collect([$this->city, $this->state])->filter()->join(', ') ?: null,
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
            'contact_phone' => $this->contact_phone,
            // Who picks up when a karigar calls.
            'contact_name' => $this->contact_name,
            'contact_designation' => $this->contact_designation,
            'contact_company' => $this->contact_company,
            'contact_email' => $this->contact_email,
            // Proved with a code already: the app asks no second one.
            'contact_email_verified' => $this->contact_email !== null && ContactEmails::isVerified($request->user(), $this->contact_email),
            'contact_address' => $this->contact_address,
            // Set on a repost: the job it was copied from.
            'reposted_from_id' => $this->reposted_from_id,
            'requires_worker_fee' => $this->requires_worker_fee,
            'worker_fee_amount' => $this->worker_fee_amount,
            // Who it is for, reach, bonus, days, interview hours and place,
            // urgency, other requirements, with labels (2026-11-19, 2026-11-22).
            ...$this->resource->detailFields(),
            // Once the job has been live its title is fixed: show it read-only
            // ("To change the title, post a new job"). A changed title gets 422.
            'title_locked' => $this->published_at !== null,
            // The employer's AI switches; `ai` in form-options says whether the
            // admin has the features on at all.
            'ai_shortlist_enabled' => (bool) ($this->ai_shortlist_enabled ?? true),
            'ai_call_enabled' => (bool) ($this->ai_call_enabled ?? true),
            'status' => $this->status->value,
            // Held by the safety check: { status: pending|rejected, reasons, note }.
            // A held job is a draft until an admin approves it.
            'moderation' => JobModeration::summary($this->resource),
            // Never been live. Publishing it (status → active) is checked against
            // the plan's job posts; saving it as a draft never is.
            'is_draft' => $this->published_at === null,
            'published_at' => $this->published_at?->toIso8601String(),
            'status_label' => $this->status->label(),
            'stats' => [
                'views' => (int) $this->views_count,
                'applicants' => (int) ($this->applications_count ?? $this->applications()->count()),
                'shortlisted' => (int) ($this->shortlisted_count ?? $this->applications()->whereNotNull('shortlisted_at')->whereIn('status', [ApplicationStatus::Pending, ApplicationStatus::Accepted])->count()),
                'interview' => (int) ($this->interview_count ?? $this->applications()->whereNotNull('interview_at')->whereNotIn('status', ['accepted', 'rejected'])->count()),
                'hired' => (int) ($this->hired_count ?? $this->applications()->where('status', 'accepted')->count()),
            ],
            'boost' => [
                'active' => $this->isBoosted(),
                'tier' => $this->boost_tier,
                'until' => $this->boosted_until?->toIso8601String(),
            ],
            'share_url' => url("/jobs/{$this->id}"),
            'created_at' => $this->created_at?->toIso8601String(),
            'created_ago' => $this->created_at?->diffForHumans(),
            'expires_at' => $this->expires_at?->toIso8601String(),
        ];
    }
}
