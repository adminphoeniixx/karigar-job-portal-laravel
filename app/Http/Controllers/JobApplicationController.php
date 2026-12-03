<?php

namespace App\Http\Controllers;

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Jobs\ScoreApplication;
use App\Models\JobApplication;
use App\Models\JobListing;
use App\Notifications\NewApplicationNotification;
use App\Services\DatabaseShortlist;
use App\Services\Screening\ScreeningService;
use App\Support\Rupees;
use App\Support\TemplatedMailer;
use App\Support\WorkerVerification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class JobApplicationController extends Controller
{
    /**
     * The worker's own applications.
     */
    public function index(Request $request): Response
    {
        $applications = $request->user()->applications()
            ->with('job:id,title,city,state,employer_id,created_at,expires_at', 'job.employer:id,name')
            ->latest()
            ->paginate(15);

        $applications->getCollection()->each->append('tracking_steps');

        return Inertia::render('applications/Index', [
            'applications' => $applications,
        ]);
    }

    /**
     * Worker applies to a job.
     */
    public function store(Request $request, JobListing $job): RedirectResponse
    {
        abort_unless($job->status === JobStatus::Active, 404);

        // Live, but its employer's plan ran out: paused until renewed.
        if (! $job->isOpenForApplications()) {
            return back()->with('toast', [
                'type' => 'error',
                'message' => __('This job is not taking applications right now.'),
            ]);
        }

        $worker = $request->user();

        // No application without a verified KYC (Admin → Settings can lift it).
        if ($blocked = WorkerVerification::blockMessage($worker)) {
            return to_route('kyc.show')->with('toast', ['type' => 'error', 'message' => $blocked]);
        }

        $data = $request->validate([
            'cover_note' => ['nullable', 'string', 'max:1000'],
            'expected_wage' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ]);

        if ($job->applications()->where('worker_id', $worker->id)->exists()) {
            return back()->with('toast', [
                'type' => 'error',
                'message' => __('You have already applied to this job.'),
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

        $job->employer->notify(new NewApplicationNotification($application));

        // Transactional emails (templates are admin-editable at /admin/email-templates).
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

        return back()->with('toast', [
            'type' => 'success',
            'message' => __('Application submitted.'),
        ]);
    }

    /**
     * Worker withdraws a pending/accepted application.
     */
    public function withdraw(Request $request, JobApplication $application): RedirectResponse
    {
        abort_unless($application->worker_id === $request->user()->id, 403);

        $application->update(['status' => ApplicationStatus::Withdrawn, 'status_changed_at' => now()]);

        return back()->with('toast', [
            'type' => 'success',
            'message' => __('Application withdrawn.'),
        ]);
    }
}
