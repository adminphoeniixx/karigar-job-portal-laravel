<?php

namespace App\Http\Controllers\Employer;

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Enums\ScreeningCallStatus;
use App\Http\Controllers\Controller;
use App\Jobs\ScoreApplication;
use App\Models\JobApplication;
use App\Models\JobListing;
use App\Notifications\ApplicationStatusNotification;
use App\Notifications\ShortlistedNotification;
use App\Services\ApplicantAccess;
use App\Services\InterviewScheduling;
use App\Services\PayoutService;
use App\Services\Screening\ScreeningService;
use App\Support\ApplicantSignals;
use App\Support\ReferenceData;
use App\Support\Rupees;
use App\Support\TemplatedMailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ApplicantController extends Controller
{
    /**
     * Applicants for one of the employer's jobs.
     */
    public function index(Request $request, JobListing $job, ScreeningService $screening): Response
    {
        $this->authorize('view', $job);

        // Best match first by default — the whole point of AI scoring is that
        // the employer does not have to read every application. Unscored
        // applicants fall to the bottom rather than to the top.
        $sort = $request->string('sort')->toString() === 'recent' ? 'recent' : 'best_match';

        // Only the released batch, or the kept ones without a job plan.
        $access = ApplicantAccess::for($request->user());

        $applications = tap($job->applications(), fn ($q) => $access->constrain($q, $job))
            // `phone` is in the whitelist because a worker's number can live
            // on either row: the profile if they filled one in, the user row
            // if they only ever signed in with it. Without it here the user
            // column came back null, ScreeningService::phoneFor() fell through
            // to nothing, and every such applicant showed "This worker has no
            // phone number on file" with the call button greyed out — a number
            // we hold and the mobile API dials perfectly well.
            ->with('worker:id,name,email,phone', 'worker.workerProfile', 'escrow', 'screeningCalls', 'latestInterviewReminderCall')
            ->when($sort === 'best_match', fn ($q) => $q->orderByRaw('ai_score DESC NULLS LAST'))
            ->latest()
            ->get();

        // Distance from the job and "unlocked by N HRs", for the page at once.
        ApplicantSignals::attach($applications, $request->user());

        $applications = $applications
            ->map(fn (JobApplication $a) => [
                'id' => $a->id,
                'status' => $a->status->value,
                'cover_note' => $a->cover_note,
                'expected_wage' => $a->expected_wage,
                // The hire offer the karigar sees (pay, joining date, note).
                'offer' => $a->status === ApplicationStatus::Accepted ? [
                    'wage' => $a->offered_wage,
                    'start_date' => $a->start_date?->format('Y-m-d'),
                    'start_label' => $a->start_date?->format('d M Y'),
                    'message' => $a->offer_message,
                ] : null,
                'shortlisted' => $a->shortlisted_at !== null && $a->status === ApplicationStatus::Pending,
                'created_at' => $a->created_at?->diffForHumans(),
                'tracking_steps' => $a->trackingSteps(),
                // AI match scoring — null until the ScoreApplication job ran.
                'ai' => $a->ai_scored_at !== null ? [
                    'score' => $a->ai_score,
                    'recommendation' => $a->ai_recommendation,
                    'summary' => $a->ai_summary,
                    'matched_skills' => $a->ai_matched_skills ?? [],
                    'red_flags' => $a->ai_red_flags ?? [],
                ] : null,
                // The PDF itself is private; only its name travels in the page.
                'resume' => $a->worker?->workerProfile?->resume_path !== null ? [
                    'name' => $a->worker->workerProfile->resume_name,
                    'uploaded_at' => $a->worker->workerProfile->resume_uploaded_at?->diffForHumans(),
                ] : null,
                // Automated screening call: the latest one and whether another
                // is allowed. Absent entirely when calling is not switched on.
                'screening' => $this->screeningPayload($a, $screening),
                // Rejected only: who (ai / employer) and why. Employer-only.
                'rejection' => $a->rejectionInfo(),
                'interview' => $a->interview_at !== null ? [
                    'at' => $a->interview_at->format('d M Y, g:i A'),
                    // For the reschedule form: the wall-clock time as typed.
                    'at_input' => $a->interview_at->format('Y-m-d\\TH:i'),
                    'mode' => $a->interview_mode,
                    'note' => $a->interview_note,
                    // The morning-of reminder call, once one exists for this
                    // interview time: did the karigar confirm?
                    'reminder' => $a->latestInterviewReminderCall !== null && $a->latestInterviewReminderCall->interview_at->equalTo($a->interview_at)
                        ? $a->latestInterviewReminderCall->toRow()
                        : null,
                ] : null,
                'escrow' => $a->escrow ? [
                    'id' => $a->escrow->id,
                    'status' => $a->escrow->status->value,
                    'status_label' => $a->escrow->status->label(),
                    'amount' => $a->escrow->amount,
                    'payout_amount' => $a->escrow->payout_amount,
                ] : null,
                'worker' => [
                    'id' => $a->worker->id,
                    'name' => $a->worker->name,
                    'rating' => $a->worker->averageRating(),
                    'skills' => $a->worker->workerProfile?->skills ?? [],
                    'city' => $a->worker->workerProfile?->city,
                    'state' => $a->worker->workerProfile?->state,
                    ...ApplicantSignals::of($a, $request->user())['location'],
                    'unlocked_by_count' => ApplicantSignals::of($a, $request->user())['unlocked_by_count'],
                    'experience_years' => $a->worker->workerProfile?->experience_years,
                    'email' => $a->worker->contactEmail(),
                    'phone' => $a->worker->workerProfile?->phone ?: $a->worker->phone,
                ],
            ]);

        return Inertia::render('applicants/Index', [
            // interview_mode: what the confirm-interview modal starts from.
            // open: a closed job offers no actions (QA 4 Dec 2026).
            'job' => [...$job->only('id', 'title'), 'interview_mode' => $job->bookedInterviewMode(), 'open' => $job->status === JobStatus::Active, 'wage_max' => $job->wage_max, 'wage_min' => $job->wage_min],
            'applications' => $applications,
            'sort' => $sort,
            'access' => $access->summary($job),
            // Escrow is offered only once payouts can release it to the worker.
            'escrowEnabled' => app(PayoutService::class)->configured(),
        ]);
    }

    /**
     * What the applicants page shows about automated screening calls for one
     * applicant: the latest call, and whether the employer may place another.
     *
     * Null while the provider has no credentials — there is no point offering
     * a button that can only ever say "not configured".
     *
     * @return array<string, mixed>|null
     */
    private function screeningPayload(JobApplication $application, ScreeningService $screening): ?array
    {
        $blocker = $screening->blocker($application);

        if (in_array($blocker, ['provider_not_configured', 'no_caller_id'], true)) {
            return null;
        }

        $call = $application->screeningCalls->sortByDesc('id')->first();

        return [
            'can_call' => $blocker === null,
            'blocked_because' => $blocker !== null ? ScreeningService::blockerLabel($blocker) : null,
            'call' => $call === null ? null : [
                'id' => $call->id,
                'status' => $call->status->value,
                'status_label' => $call->status->label(),
                'outcome' => $call->outcome?->value,
                'outcome_label' => $call->outcome?->label(),
                'summary' => $call->summary,
                'has_conversation' => $call->hasConversation(),
                'attempt' => $call->attempt,
                'proposed_interview_at' => $call->proposed_interview_at?->format('Y-m-d\TH:i'),
                'proposed_interview_label' => $call->proposed_interview_at?->format('d M Y, g:i A'),
                'proposed_mode' => $call->proposed_mode,
                'awaiting_confirmation' => $call->awaitingConfirmation(),
                'created_ago' => $call->created_at?->diffForHumans(),
                // A booked call: when it will ring (IST), and it can be taken back.
                'scheduled_label' => $call->scheduled_at?->timezone(config('app.display_timezone'))->format('d M, g:i A'),
                'can_cancel' => $call->status === ScreeningCallStatus::Scheduled,
            ],
        ];
    }

    /**
     * (Re)run AI scoring for this job's applicants. Only unscored ones are
     * queued unless the employer asks for a full re-run — mirrors the app's
     * {@see \App\Http\Controllers\Api\Employer\ApplicantController::rescore()}.
     */
    public function rescore(Request $request, JobListing $job): RedirectResponse
    {
        $this->authorize('update', $job);

        $ids = $job->applications()
            ->when(! $request->boolean('force'), fn ($q) => $q->whereNull('ai_scored_at'))
            ->pluck('id');

        foreach ($ids as $id) {
            ScoreApplication::dispatch((int) $id);
        }

        return back()->with('toast', [
            'type' => 'success',
            'message' => trans_choice(':count applicant queued for AI scoring.|:count applicants queued for AI scoring.', $ids->count(), ['count' => $ids->count()]),
        ]);
    }

    /**
     * Accept or reject an applicant.
     */
    public function updateStatus(Request $request, JobApplication $application): RedirectResponse
    {
        $this->authorize('update', $application->job);

        $data = $request->validate([
            'status' => ['required', 'in:accepted,rejected'],
            // Hire sheet, as in the app (QA 17 Dec 2026): pay, joining date, note.
            'offered_wage' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'start_date' => ['nullable', 'date'],
            'message' => ['nullable', 'string', 'max:1000'],
            // Reject: why, for the employer only (the karigar is not told).
            'reason' => ['nullable', 'string', 'in:'.implode(',', array_keys(ReferenceData::EMPLOYER_REJECTION_REASONS))],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $status = ApplicationStatus::from($data['status']);
        $offer = $status === ApplicationStatus::Accepted ? [
            'offered_wage' => $data['offered_wage'] ?? $application->offered_wage,
            'start_date' => $data['start_date'] ?? $application->start_date,
            'offer_message' => $data['message'] ?? $application->offer_message,
        ] : [];

        // Already in that state: nothing to tell the karigar again (a new
        // reason on a rejection is still kept). A changed offer is sent again.
        if ($application->status === $status && $offer !== []) {
            $application->update($offer);
        }
        if ($application->status === $status && ! $application->wasChanged(['offered_wage', 'start_date', 'offer_message'])) {
            if ($status === ApplicationStatus::Rejected && isset($data['reason'])) {
                $application->update([
                    'rejection_reason' => $data['reason'],
                    'rejection_note' => JobApplication::rejectionFields(JobApplication::REJECTED_BY_EMPLOYER, null, $data['note'] ?? null)['rejection_note'],
                ]);
            }

            return back()->with('toast', [
                'type' => 'success',
                'message' => $status->employerMessage(),
            ]);
        }

        if ($application->status !== $status) {
            $application->update($status === ApplicationStatus::Rejected
                ? JobApplication::rejectionFields(JobApplication::REJECTED_BY_EMPLOYER, $data['reason'] ?? null, $data['note'] ?? null)
                : ['status' => $status, 'status_changed_at' => now(), ...$offer]);
        }
        $application->loadMissing('job.employer', 'worker');
        $application->worker->notify(new ApplicationStatusNotification($application));

        // Transactional email to the worker (template admin-editable at /admin/email-templates).
        $job = $application->job;
        $key = $application->status === ApplicationStatus::Accepted
            ? 'application_accepted'
            : 'application_rejected';

        TemplatedMailer::send($key, $application->worker->alertEmail(), [
            'worker_name' => $application->worker->name,
            'employer_name' => $job->employer->name,
            'job_title' => $job->title,
            'job_location' => trim(implode(', ', array_filter([$job->city, $job->state]))),
            'expected_wage' => $application->expected_wage !== null ? Rupees::format((float) $application->expected_wage) : '—',
            'cover_note' => $application->cover_note ?: '—',
            'action_url' => $application->status === ApplicationStatus::Accepted
                ? url('/worker/applications')
                : url('/worker/jobs'),
        ]);

        return back()->with('toast', [
            'type' => 'success',
            'message' => $application->status->employerMessage(),
        ]);
    }

    /**
     * All shortlisted applicants across the employer's jobs.
     */
    public function shortlisted(Request $request): Response
    {
        $applications = JobApplication::whereNotNull('shortlisted_at')
            // Open ones only: a rejected or hired applicant is out of the list.
            ->where('status', ApplicationStatus::Pending)
            ->whereHas('job', fn ($q) => $q->where('employer_id', $request->user()->employerAccount()->id))
            ->with('worker:id,name,email,phone', 'worker.workerProfile', 'job:id,title,city,state')
            ->orderByDesc('shortlisted_at')
            ->get();

        ApplicantSignals::attach($applications, $request->user());

        $applications = $applications
            ->map(fn (JobApplication $a) => [
                'id' => $a->id,
                'status' => $a->status->value,
                'expected_wage' => $a->expected_wage,
                'shortlisted_at' => $a->shortlisted_at?->diffForHumans(),
                'applied_at' => $a->created_at?->diffForHumans(),
                'job' => [
                    'id' => $a->job->id,
                    'title' => $a->job->title,
                    'location' => trim(implode(', ', array_filter([$a->job->city, $a->job->state]))),
                ],
                'worker' => [
                    'id' => $a->worker->id,
                    'name' => $a->worker->name,
                    'rating' => $a->worker->averageRating(),
                    'skills' => $a->worker->workerProfile?->skills ?? [],
                    'city' => $a->worker->workerProfile?->city,
                    'state' => $a->worker->workerProfile?->state,
                    ...ApplicantSignals::of($a, $request->user())['location'],
                    'unlocked_by_count' => ApplicantSignals::of($a, $request->user())['unlocked_by_count'],
                    'experience_years' => $a->worker->workerProfile?->experience_years,
                    'email' => $a->worker->contactEmail(),
                    'phone' => $a->worker->workerProfile?->phone ?: $a->worker->phone,
                ],
            ]);

        return Inertia::render('employer/Shortlisted', [
            'applications' => $applications,
        ]);
    }

    /**
     * Book an interview, or move the booked one: the karigar is told the new
     * time (and the old one when it moved).
     */
    public function scheduleInterview(Request $request, JobApplication $application): RedirectResponse
    {
        $this->authorize('update', $application->job);

        $data = $request->validate([
            'interview_at' => ['required', 'date', 'after:now'],
            'mode' => ['required', 'string', 'in:'.implode(',', ReferenceData::INTERVIEW_MODES)],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($refusal = InterviewScheduling::refusal($application)) {
            return back()->with('toast', ['type' => 'error', 'message' => $refusal]);
        }

        $rescheduled = InterviewScheduling::schedule($application, $data['interview_at'], $data['mode'], $data['note'] ?? null);

        return back()->with('toast', [
            'type' => 'success',
            'message' => $rescheduled ? __('Interview rescheduled. The karigar has been told the new time.') : __('Interview invite sent.'),
        ]);
    }

    /**
     * Cancel the booked interview (back to shortlisted).
     */
    public function cancelInterview(JobApplication $application): RedirectResponse
    {
        $this->authorize('update', $application->job);

        InterviewScheduling::cancel($application);

        return back()->with('toast', ['type' => 'success', 'message' => __('Interview cancelled.')]);
    }

    /**
     * Shortlist (or un-shortlist) an applicant. Shortlisting notifies the
     * worker in-app and by email.
     */
    public function toggleShortlist(Request $request, JobApplication $application, ScreeningService $screening): RedirectResponse
    {
        // Recruiters can shortlist too.
        $this->authorize('view', $application->job);

        // On a rejected application this always shortlists (and takes the
        // rejection back), even if it was shortlisted before the rejection.
        if ($application->shortlisted_at !== null && $application->status !== ApplicationStatus::Rejected) {
            $application->update(['shortlisted_at' => null]);

            return back()->with('toast', [
                'type' => 'success',
                'message' => __('Removed from shortlist.'),
            ]);
        }

        // Shortlisting a rejected applicant takes the rejection back (the AI
        // auto-reject included): the employer overruled it. Once shortlisted,
        // the auto-reject never touches the application again.
        $application->update([
            'shortlisted_at' => now(),
            ...($application->status === ApplicationStatus::Rejected ? [
                'status' => ApplicationStatus::Pending,
                'status_changed_at' => now(),
            ] : []),
        ]);
        $application->loadMissing('job.employer', 'worker');

        $application->worker->notify(new ShortlistedNotification($application));

        $job = $application->job;
        TemplatedMailer::send('application_shortlisted', $application->worker->alertEmail(), [
            'worker_name' => $application->worker->name,
            'employer_name' => $job->employer->name,
            'job_title' => $job->title,
            'job_location' => trim(implode(', ', array_filter([$job->city, $job->state]))),
            'expected_wage' => $application->expected_wage !== null ? Rupees::format((float) $application->expected_wage) : '—',
            'cover_note' => $application->cover_note ?: '—',
            'action_url' => url('/worker/applications'),
        ]);

        // The AI rings them to ask if they're still keen and when they could
        // interview, just as it does after an auto-shortlist.
        $call = $screening->onShortlisted($application, $request->user());

        return back()->with('toast', [
            'type' => 'success',
            'message' => ScreeningService::shortlistMessage($call),
        ]);
    }
}
