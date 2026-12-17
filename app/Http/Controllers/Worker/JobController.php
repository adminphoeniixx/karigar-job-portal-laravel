<?php

namespace App\Http\Controllers\Worker;

use App\Http\Controllers\Controller;
use App\Http\Controllers\JobBrowseController;
use App\Models\JobListing;
use App\Support\CompanyProfile;
use App\Support\JobFeed;
use App\Support\JobSearch;
use App\Support\WorkerVerification;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * In-app (sidebar) job browsing & detail for logged-in workers. Mirrors the
 * public JobBrowseController but renders inside the authenticated AppLayout.
 */
class JobController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = JobBrowseController::validateFilters($request);

        // Not available for work: no jobs, just the switch to come back.
        $unavailable = $request->user()->isUnavailableWorker();

        // Nearest first from the karigar's point, as in the app.
        $user = $request->user();
        $origin = $unavailable ? null : JobFeed::for($user)->point();

        // No search typed: the app's feed (own crafts, nearest first, jobs
        // already applied to left out), with a link to every job. The web
        // listed all crafts and applied jobs with no mark, while the
        // dashboard counted 16 (QA 4 Dec 2026).
        $forYou = ! $unavailable && collect($filters)->filter(fn ($value) => filled($value))->isEmpty() && ! $request->boolean('all');

        $jobs = match (true) {
            $unavailable => new LengthAwarePaginator([], 0, 15),
            $forYou => JobFeed::for($user)->query()->paginate(15)->withQueryString(),
            default => JobSearch::paginate($filters, origin: $origin),
        };

        // Jobs the karigar applied to say so ("Applied", "Selected"...).
        $mine = $jobs->isEmpty() ? collect() : $user->applications()
            ->whereIn('job_listing_id', collect($jobs->items())->pluck('id'))
            ->get(['job_listing_id', 'status'])
            ->mapWithKeys(fn ($application) => [$application->job_listing_id => $application->status->workerLabel()]);

        return Inertia::render('worker/Jobs', [
            'jobs' => $jobs->through(fn (JobListing $job) => $job
                ->setAttribute('distance_km', JobSearch::distanceTo($origin, $job))
                ->setAttribute('my_status', $mine[$job->id] ?? null)
                ->forPublicPage()),
            'filters' => $filters,
            'unavailable' => $unavailable,
            'forYou' => $forYou,
            // Where the feed is measured from, for the "Jobs near …" bar:
            // source chosen | profile | city | none (QA 17 Dec 2026).
            'feedLocation' => $unavailable ? null : (function () use ($user) {
                $meta = JobFeed::for($user)->meta();
                $profile = $user->workerProfile;

                return [
                    'source' => $meta['location'],
                    'label' => $meta['location'] === 'chosen'
                        ? $meta['location_label']
                        : (collect([$profile?->area, $profile?->city])->filter()->unique()->join(', ') ?: null),
                    'latitude' => $meta['latitude'],
                    'longitude' => $meta['longitude'],
                    'has_profile_pin' => $profile?->latitude !== null && $profile?->longitude !== null,
                ];
            })(),
            'showingAll' => $request->boolean('all'),
        ]);
    }

    public function show(Request $request, JobListing $job): Response
    {
        $user = $request->user();
        // Paused, expired or closed jobs are gone except for workers who applied.
        abort_unless($job->isViewableBy($user), 404);

        $job->load('employer:id,name,created_at', 'employer.kyc', 'employer.employerProfile');

        // "About the company", with a link to its page (QA 17 Dec 2026).
        $company = $job->employer ? CompanyProfile::full($job->employer) : null;

        $application = $job->applications()->where('worker_id', $user->id)->first();

        return Inertia::render('worker/JobShow', [
            'company' => $company,
            'job' => $job->setAttribute('distance_km', JobSearch::distanceTo(JobFeed::for($user)->point(), $job))->forPublicPage(),
            'employerRating' => $job->employer ? [
                'average' => $job->employer->averageRating(),
                'count' => $job->employer->reviewsReceived()->count(),
            ] : null,
            'application' => $application ? [
                'status' => $application->status->value,
                'created_at' => $application->created_at?->diffForHumans(),
                'tracking_steps' => $application->trackingSteps(),
            ] : null,
            'isOpen' => $job->isOpenForApplications(),
            'isSaved' => $user->savedJobs()->where('job_listing_id', $job->id)->exists(),
            // Offered right inside the apply panel: applying is when a worker
            // cares that the employer's AI will read their resume.
            'resume' => $user->workerProfile?->resumeSummary(),
            // can_apply false: show the message and a "Complete KYC" link instead of Apply.
            'verification' => WorkerVerification::summary($user),
        ]);
    }
}
