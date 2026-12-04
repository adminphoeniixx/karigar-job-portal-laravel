<?php

namespace App\Http\Resources\Api;

use App\Enums\ApplicationStatus;
use App\Models\JobApplication;
use App\Services\AiMatcher;
use App\Support\ApplicantSignals;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One applicant as the employer sees them, number included: applicants are
 * never unlocked, only Worker Database karigars are. `stage` collapses status,
 * shortlist and interview into the app's pipeline tabs:
 * pending / shortlisted / interview / hired / rejected.
 *
 * @mixin JobApplication
 */
class ApplicantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $worker = $this->worker;
        $profile = $worker?->workerProfile;
        $signals = $worker ? ApplicantSignals::of($this->resource, $request->user()) : null;

        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'stage' => $this->stage(),
            // Still in the running: a rejected or withdrawn one no longer is
            // (QA 4 Dec 2026: rejected applicants counted as shortlisted).
            'shortlisted' => $this->shortlisted_at !== null && $this->status === ApplicationStatus::Pending,
            // Rejected only: by "ai" or "employer", the reason code + label
            // and a note ("AI match 28%: …"). The karigar never sees this.
            'rejection' => $this->rejectionInfo(),
            'cover_note' => $this->cover_note,
            'expected_wage' => $this->expected_wage,
            // Always true: an applicant's number shows without an unlock.
            // Kept for app builds that still check it.
            'contact_unlocked' => true,
            // Hire sheet: what was offered when the applicant was accepted.
            'offer' => $this->offered_wage !== null || $this->start_date !== null || $this->offer_message !== null ? [
                'wage' => $this->offered_wage,
                'start_date' => $this->start_date?->toDateString(),
                'message' => $this->offer_message,
            ] : null,
            // Interview sheet: the scheduled slot, if any.
            'interview' => $this->interview_at !== null ? [
                'at' => $this->interview_at->toIso8601String(),
                'at_label' => $this->interview_at->format('d M Y, g:i A'),
                'mode' => $this->interview_mode,
                'note' => $this->interview_note,
            ] : null,
            // Uploaded resume, when the worker has one. The PDF is private, so
            // only the filename and upload time travel in the payload;
            // `download_url` is token-authenticated, so the app can open it
            // with the same Bearer token it uses everywhere else.
            'resume' => $profile?->resume_path !== null ? [
                'name' => $profile->resume_name,
                'uploaded_at' => $profile->resume_uploaded_at?->toIso8601String(),
                'download_url' => route('api.employer.applicants.resume', $this->id),
            ] : null,
            // AI match scoring (null until the ScoreApplication job has run).
            'ai' => $this->ai_scored_at !== null ? [
                'score' => $this->ai_score,
                'recommendation' => $this->ai_recommendation,
                // Show this, not `recommendation`: "Strong match", not "strong_match".
                'recommendation_label' => AiMatcher::recommendationLabel($this->ai_recommendation),
                'summary' => $this->ai_summary,
                'matched_skills' => $this->ai_matched_skills ?? [],
                'red_flags' => $this->ai_red_flags ?? [],
            ] : null,
            // The newest AI screening call, for the card: what the karigar
            // said, in short. The full conversation is on
            // GET /employer/applicants/{id}/screening-calls?with_transcript=1.
            // null when no call has been placed.
            'screening_call' => $this->whenLoaded('latestScreeningCall', fn () => $this->latestScreeningCall === null ? null : [
                'id' => $this->latestScreeningCall->id,
                'status' => $this->latestScreeningCall->status->value,
                'status_label' => $this->latestScreeningCall->status->label(),
                'outcome' => $this->latestScreeningCall->outcome?->value,
                'outcome_label' => $this->latestScreeningCall->outcome?->label(),
                'summary' => $this->latestScreeningCall->summary,
                'has_conversation' => $this->latestScreeningCall->hasConversation(),
                'created_ago' => $this->latestScreeningCall->created_at?->diffForHumans(),
            ]),
            // The interview-day reminder call for the booked interview, once
            // it exists: status, then outcome (will_come | reschedule |
            // not_coming | callback_later | unclear) with the time the karigar
            // asked for instead. null before the morning of the interview.
            'interview_reminder_call' => $this->whenLoaded('latestInterviewReminderCall', fn () => $this->latestInterviewReminderCall === null
                || $this->interview_at === null
                || ! $this->latestInterviewReminderCall->interview_at->equalTo($this->interview_at)
                ? null
                : $this->latestInterviewReminderCall->toRow()),
            'created_ago' => $this->created_at?->diffForHumans(),
            'created_at' => $this->created_at?->toIso8601String(),
            'tracking_steps' => $this->trackingSteps(),
            'job' => $this->whenLoaded('job', fn () => [
                'id' => $this->job->id,
                'title' => $this->job->title,
            ]),
            'worker' => $worker ? [
                // `id` is the karigar's user id. The profile screen,
                // GET /employer/workers/{worker}, takes `profile_id`.
                'id' => $worker->id,
                'profile_id' => $profile?->id,
                'name' => $worker->name,
                'rating' => $worker->averageRating(),
                'reviews_count' => $worker->reviewsReceived()->count(),
                'avatar_url' => $profile?->avatar_url,
                'bio' => $profile?->bio,
                'skills' => $profile?->skills ?? [],
                'spoken_languages' => $profile?->spoken_languages ?? [],
                'experience_years' => $profile?->experience_years,
                'city' => $profile?->city,
                'state' => $profile?->state,
                // From the job's site: "2.3 km" / "~4 km" (only the city
                // known), with the karigar's area: "Sanganer, Jaipur".
                ...$signals['location'],
                // Other employers who unlocked this karigar in the Worker Database.
                'unlocked_by_count' => $signals['unlocked_by_count'],
                'expected_wage' => $profile?->expected_wage,
                'wage_type' => $profile?->wage_type,
                'available' => (bool) ($profile?->available ?? false),
                'verified' => $worker->isKycVerified(),
                'phone' => $profile?->phone ?? $worker->phone,
                'email' => $worker->contactEmail(),
            ] : null,
        ];
    }

    /**
     * Collapse status + shortlist flag into the app's three-tab model.
     */
    protected function stage(): string
    {
        return $this->resource->stage();
    }
}
