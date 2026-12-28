<?php

namespace App\Http\Controllers\Api\Worker;

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\ApplicationResource;
use App\Jobs\ScoreApplication;
use App\Models\JobApplication;
use App\Models\JobListing;
use App\Models\Review;
use App\Notifications\NewApplicationNotification;
use App\Rules\PersonName;
use App\Services\DatabaseShortlist;
use App\Services\Screening\ScreeningService;
use App\Support\RequiredLocation;
use App\Support\Rupees;
use App\Support\TemplatedMailer;
use App\Support\WorkerVerification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class ApplicationController extends Controller
{
    /**
     * The worker's own applications, newest first. Optionally filter by status.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['nullable', 'in:pending,accepted,rejected,withdrawn'],
        ]);

        $applications = $request->user()->applications()
            ->with(
                'job:id,title,address,city,state,employer_id,contact_phone,contact_name,created_at,expires_at,wage_min,wage_max,wage_type,status',
                'job.employer:id,name,phone',
                'job.employer.employerProfile:id,user_id,company_name,phone',
            )
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest()
            ->paginate(15);

        // Which of this page's jobs has the worker already rated? One query
        // for the page, so `can_review` on each row costs nothing extra.
        $reviewedJobIds = Review::where('reviewer_id', $request->user()->id)
            ->whereIn('job_listing_id', $applications->pluck('job_listing_id')->filter())
            ->pluck('job_listing_id')
            ->all();

        $applications->each(fn (JobApplication $application) => $application->setAttribute(
            'has_reviewed',
            in_array($application->job_listing_id, $reviewedJobIds),
        ));

        return ApplicationResource::collection($applications);
    }

    /**
     * Apply to a job. Mirrors the web flow: notifies the employer and sends
     * both transactional emails. A karigar without a verified KYC gets a 422
     * with code `verification_required` while the admin rule is on.
     */
    public function store(Request $request, JobListing $job): JsonResponse
    {
        abort_unless($job->status === JobStatus::Active, 404);

        // Live, but its employer's plan ran out: paused until renewed.
        if (! $job->isOpenForApplications()) {
            return response()->json([
                'message' => __('This job is not taking applications right now.'),
                'code' => 'job_not_hiring',
            ], 422);
        }

        $worker = $request->user();

        if (! PersonName::isReal($worker->name)) {
            return response()->json(['message' => PersonName::askMessage(), 'code' => 'name_required'], 422);
        }

        if (RequiredLocation::missing($worker->workerProfile)) {
            return response()->json(['message' => RequiredLocation::askMessage(), 'code' => 'location_required'], 422);
        }

        // No application without a verified KYC (Admin → Settings can lift it).
        if ($blocked = WorkerVerification::blockMessage($worker)) {
            return response()->json([
                'message' => $blocked,
                'code' => 'verification_required',
                'verification' => WorkerVerification::summary($worker),
            ], 422);
        }

        $data = $request->validate([
            'cover_note' => ['nullable', 'string', 'max:1000'],
            'expected_wage' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ]);

        if ($job->applications()->where('worker_id', $worker->id)->exists()) {
            throw ValidationException::withMessages([
                'job' => __('You have already applied to this job.'),
            ]);
        }

        $application = $job->applications()->create([
            'worker_id' => $worker->id,
            'cover_note' => $data['cover_note'] ?? null,
            'expected_wage' => $data['expected_wage'] ?? null,
            'status' => ApplicationStatus::Pending,
        ]);

        // Invited by the AI from the Worker Database: shortlisted, and the AI
        // call the employer asked for is booked. Before scoring, so the
        // employer's chosen time is the call that stands.
        DatabaseShortlist::onApplied($application);

        // Employers who chose "call as soon as they apply" in their AI call
        // settings get the call booked here, by their delay and hours.
        app(ScreeningService::class)->onApplied($application);

        ScoreApplication::dispatch($application->id);

        $job->loadMissing('employer');
        $job->employer->notify(new NewApplicationNotification($application));

        $mailData = [
            'worker_name' => $worker->name,
            'employer_name' => $job->employer->name,
            'job_title' => $job->title,
            'job_location' => trim(implode(', ', array_filter([$job->city, $job->state]))),
            'expected_wage' => $application->expected_wage !== null ? Rupees::format((float) $application->expected_wage) : '—',
            'cover_note' => $application->cover_note ?: '—',
        ];

        TemplatedMailer::send('application_received', $job->employer->email, $mailData + [
            'action_url' => url("/employer/jobs/{$job->id}/applicants"),
        ]);
        TemplatedMailer::send('application_submitted', $worker->email, $mailData + [
            'action_url' => url('/worker/applications'),
        ]);

        return response()->json([
            'message' => __('Application submitted.'),
            'application' => new ApplicationResource($application->load('job.employer')),
        ], 201);
    }

    /**
     * Withdraw one of the worker's own applications.
     */
    public function withdraw(Request $request, JobApplication $application): JsonResponse
    {
        abort_unless($application->worker_id === $request->user()->id, 403);

        $application->update(['status' => ApplicationStatus::Withdrawn, 'status_changed_at' => now()]);

        return response()->json(['message' => __('Application withdrawn.')]);
    }
}
