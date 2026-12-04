<?php

namespace App\Http\Controllers\Api\Employer;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\ApplicantResource;
use App\Jobs\ScoreApplication;
use App\Models\JobApplication;
use App\Models\JobListing;
use App\Notifications\ApplicationStatusNotification;
use App\Notifications\ShortlistedNotification;
use App\Services\ApplicantAccess;
use App\Services\InterviewScheduling;
use App\Services\Screening\ScreeningService;
use App\Support\ApplicantSignals;
use App\Support\ReferenceData;
use App\Support\Rupees;
use App\Support\TemplatedMailer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Applicant management for the employer app's "Manage Job" screen — listing,
 * shortlisting and hiring/rejecting. Notifications and
 * transactional emails mirror the web Employer\ApplicantController exactly.
 */
class ApplicantController extends Controller
{
    private const CONTACT_FIELDS = 'worker:id,name,email,phone';

    /**
     * Applicants for one of the employer's jobs, filtered by stage tab.
     */
    public function index(Request $request, JobListing $job): AnonymousResourceCollection
    {
        $this->authorize('view', $job);

        $filters = $request->validate([
            'stage' => ['nullable', 'string', 'in:all,pending,shortlisted,interview,hired,rejected'],
            'sort' => ['nullable', 'string', 'in:best_match,recent'],
        ]);
        $stage = $filters['stage'] ?? 'all';
        $sort = $filters['sort'] ?? 'best_match';

        // Only the released batch, or the kept ones without a job plan.
        $access = ApplicantAccess::for($request->user());

        $applications = tap($job->applications(), fn ($q) => $access->constrain($q, $job))
            ->with(self::CONTACT_FIELDS, 'worker.workerProfile', 'worker.kyc', 'latestScreeningCall', 'latestInterviewReminderCall')
            ->when($stage !== 'all', fn ($q) => $this->scopeStage($q, $stage))
            // Best-match sorts by AI score (unscored applicants fall to the bottom).
            ->when($sort === 'best_match', fn ($q) => $q->orderByRaw('ai_score DESC NULLS LAST'))
            ->latest()
            ->paginate(20);

        ApplicantSignals::attach($applications->getCollection(), $request->user());

        return ApplicantResource::collection($applications)->additional([
            'counts' => $this->stageCounts($job, $access),
            'access' => $access->summary($job),
        ]);
    }

    /**
     * Everyone the employer has shortlisted, across all of their jobs — the
     * app's standalone "Shortlisted" screen. The per-job tab is
     * {@see index()} with stage=shortlisted; this one is not scoped to a job,
     * and keeps hired/rejected people out of the way.
     */
    public function shortlisted(Request $request): AnonymousResourceCollection
    {
        $applications = JobApplication::whereNotNull('shortlisted_at')
            // Open ones only: a rejected or hired applicant is out of the list.
            ->where('status', ApplicationStatus::Pending)
            ->whereHas('job', fn ($q) => $q->where('employer_id', $request->user()->employerAccount()->id))
            ->with(self::CONTACT_FIELDS, 'worker.workerProfile', 'worker.kyc', 'job:id,title,city,state', 'latestScreeningCall', 'latestInterviewReminderCall')
            ->orderByDesc('shortlisted_at')
            ->paginate(20);

        ApplicantSignals::attach($applications->getCollection(), $request->user());

        return ApplicantResource::collection($applications);
    }

    /**
     * A single applicant's full profile for the employer.
     */
    public function show(JobApplication $application): ApplicantResource
    {
        $this->authorize('view', $application->job);

        $application->load(self::CONTACT_FIELDS, 'worker.workerProfile', 'worker.kyc', 'job:id,title', 'latestScreeningCall', 'latestInterviewReminderCall');

        return new ApplicantResource($application);
    }

    /**
     * Hire (accept) or reject an applicant. Notifies the worker in-app + email.
     */
    public function updateStatus(Request $request, JobApplication $application): JsonResponse
    {
        $this->authorize('update', $application->job);

        $data = $request->validate([
            'status' => ['required', 'in:accepted,rejected'],
            // Hire-sheet fields, only meaningful on an accept.
            'offered_wage' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'start_date' => ['nullable', 'date'],
            'message' => ['nullable', 'string', 'max:1000'],
            // Reject: why, for the employer's own record (the karigar is not
            // told). Optional so older app builds keep working.
            'reason' => ['nullable', 'string', 'in:'.implode(',', array_keys(ReferenceData::EMPLOYER_REJECTION_REASONS))],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $status = ApplicationStatus::from($data['status']);
        $wasStatus = $application->status;

        $application->update(match ($status) {
            ApplicationStatus::Rejected => [
                ...JobApplication::rejectionFields(JobApplication::REJECTED_BY_EMPLOYER, $data['reason'] ?? null, $data['note'] ?? null),
                'status_changed_at' => $wasStatus === $status ? $application->status_changed_at : now(),
            ],
            default => [
                'status' => $status,
                'status_changed_at' => $wasStatus === $status ? $application->status_changed_at : now(),
                'offered_wage' => $data['offered_wage'] ?? $application->offered_wage,
                'start_date' => $data['start_date'] ?? $application->start_date,
                'offer_message' => $data['message'] ?? $application->offer_message,
            ],
        });
        $application->loadMissing('job.employer', 'worker.workerProfile', 'worker.kyc');

        // A second tap on Hire (or Reject) with nothing new must not send the
        // karigar the same notification and email again. A changed offer
        // still does.
        if (! $application->wasChanged(['status', 'offered_wage', 'start_date', 'offer_message'])) {
            return response()->json([
                'message' => $application->status->employerMessage(),
                'applicant' => new ApplicantResource($application),
            ]);
        }

        $application->worker->notify(new ApplicationStatusNotification($application));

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

        return response()->json([
            'message' => $application->status->employerMessage(),
            'applicant' => new ApplicantResource($application),
        ]);
    }

    /**
     * Shortlist / un-shortlist an applicant. Shortlisting notifies the worker.
     */
    public function toggleShortlist(Request $request, JobApplication $application, ScreeningService $screening): JsonResponse
    {
        $this->authorize('view', $application->job);

        // On a rejected application this always shortlists (and takes the
        // rejection back), even if it was shortlisted before the rejection.
        if ($application->shortlisted_at !== null && $application->status !== ApplicationStatus::Rejected) {
            $application->update(['shortlisted_at' => null]);
            $application->loadMissing(self::CONTACT_FIELDS, 'worker.workerProfile', 'worker.kyc', 'job:id,title');

            return response()->json([
                'message' => __('Removed from shortlist.'),
                'applicant' => new ApplicantResource($application),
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
        $application->loadMissing('job.employer', 'worker.workerProfile', 'worker.kyc');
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
        $application->load('latestScreeningCall');

        return response()->json([
            'message' => ScreeningService::shortlistMessage($call),
            'applicant' => new ApplicantResource($application),
        ]);
    }

    /**
     * Schedule (or reschedule) an interview — moves the applicant into the
     * Interview stage and invites the worker.
     */
    public function scheduleInterview(Request $request, JobApplication $application): JsonResponse
    {
        $this->authorize('update', $application->job);

        $data = $request->validate([
            'interview_at' => ['required', 'date', 'after:now'],
            'mode' => ['required', 'string', 'in:'.implode(',', ReferenceData::INTERVIEW_MODES)],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($refusal = InterviewScheduling::refusal($application)) {
            return response()->json(['message' => $refusal, 'code' => 'interview_not_allowed'], 422);
        }

        $rescheduled = InterviewScheduling::schedule($application, $data['interview_at'], $data['mode'], $data['note'] ?? null);
        $application->loadMissing(self::CONTACT_FIELDS, 'worker.workerProfile', 'worker.kyc');

        return response()->json([
            'message' => $rescheduled ? __('Interview rescheduled. The karigar has been told the new time.') : __('Interview invite sent.'),
            'applicant' => new ApplicantResource($application),
        ]);
    }

    /**
     * Cancel a scheduled interview (back to the shortlisted stage).
     */
    public function cancelInterview(JobApplication $application): JsonResponse
    {
        $this->authorize('update', $application->job);

        InterviewScheduling::cancel($application);

        $application->loadMissing(self::CONTACT_FIELDS, 'worker.workerProfile', 'worker.kyc', 'job:id,title');

        return response()->json([
            'message' => __('Interview cancelled.'),
            'applicant' => new ApplicantResource($application),
        ]);
    }

    /**
     * Kept for app builds that still show an "Unlock contact" button. An
     * applicant's number is no longer unlocked: it is in every applicant
     * payload already, so this spends nothing and returns the applicant.
     */
    public function unlockContact(JobApplication $application): JsonResponse
    {
        $this->authorize('update', $application->job);

        $application->loadMissing(self::CONTACT_FIELDS, 'worker.workerProfile', 'worker.kyc', 'job:id,title');

        return response()->json(['applicant' => new ApplicantResource($application)]);
    }

    /**
     * (Re)run AI scoring for a job's applicants. By default only unscored ones
     * are queued; pass force=1 to re-score everyone.
     */
    public function rescore(Request $request, JobListing $job): JsonResponse
    {
        $this->authorize('update', $job);

        $force = $request->boolean('force');

        $ids = $job->applications()
            ->when(! $force, fn ($q) => $q->whereNull('ai_scored_at'))
            ->pluck('id');

        foreach ($ids as $id) {
            ScoreApplication::dispatch((int) $id);
        }

        return response()->json([
            'message' => trans_choice(':count applicant queued for AI scoring.|:count applicants queued for AI scoring.', $ids->count(), ['count' => $ids->count()]),
            'queued' => $ids->count(),
        ]);
    }

    /**
     * Per-stage counts of the applicants the employer can see, for the segmented tabs.
     *
     * @return array<string, int>
     */
    private function stageCounts(JobListing $job, ApplicantAccess $access): array
    {
        $visible = fn () => tap($job->applications(), fn ($q) => $access->constrain($q, $job));

        $counts = ['all' => $visible()->count()];

        foreach (JobApplication::STAGES as $stage) {
            $counts[$stage] = $this->scopeStage($visible(), $stage)->count();
        }

        return $counts;
    }

    /**
     * Constrain a query to one pipeline stage ({@see JobApplication::scopeInStage()}).
     *
     * @template TQuery of \Illuminate\Database\Eloquent\Builder<JobApplication>
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    private function scopeStage($query, string $stage)
    {
        return $query->inStage($stage);
    }
}
