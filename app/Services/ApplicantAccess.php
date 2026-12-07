<?php

namespace App\Services;

use App\Models\JobApplication;
use App\Models\JobListing;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Which of a job's applicants the employer may see.
 *
 * - Applicants arrive in batches, oldest first: the first 20, and 15 more
 *   each time the employer has decided on every one shown so far
 *   (shortlisted, interviewed, hired or rejected). Both sizes are admin
 *   settings. A batch once shown stays shown.
 * - Only with an active job plan. Without one (the plan ran out, or the
 *   free first post) the employer sees how many applied, not who.
 * - Shortlisted, interviewed and hired applicants are always visible: they
 *   are the employer's own picks and stay with it when the plan runs out.
 */
class ApplicantAccess
{
    public const FIRST_BATCH_KEY = 'applicant_first_batch';

    public const NEXT_BATCH_KEY = 'applicant_next_batch';

    private User $account;

    private ?bool $hasJobPlan = null;

    /** @var array<int, array{released: int, cutoff: int}> per job: count released, id of the last one */
    private array $batches = [];

    public function __construct(User $user)
    {
        $this->account = $user->employerAccount();
    }

    public static function for(User $user): self
    {
        return new self($user);
    }

    public static function firstBatch(): int
    {
        return max(1, Setting::int(self::FIRST_BATCH_KEY, 20));
    }

    public static function nextBatch(): int
    {
        return max(1, Setting::int(self::NEXT_BATCH_KEY, 15));
    }

    public function hasJobPlan(): bool
    {
        return $this->hasJobPlan ??= $this->account->hasActiveSubscription(Plan::TYPE_JOB);
    }

    /**
     * How many of the job's applicants, oldest first, have been released to
     * the employer. Grows by a batch whenever every released applicant has
     * been decided, and is stored so it never shrinks.
     */
    public function released(JobListing $job, ?Collection $applications = null): int
    {
        if (isset($this->batches[$job->id])) {
            return $this->batches[$job->id]['released'];
        }

        $applications ??= $job->applications()->orderBy('id')->get(['id', 'status', 'shortlisted_at', 'interview_at']);
        $total = $applications->count();
        $released = min($total, max($job->applicants_released, self::firstBatch()));

        while ($released < $total && $applications->take($released)->every->isDecided()) {
            $released = min($total, $released + self::nextBatch());
        }

        if ($released > $job->applicants_released) {
            // A plain update: no timestamps, no search sync for a counter.
            JobListing::whereKey($job->id)->update(['applicants_released' => $released]);
            $job->applicants_released = $released;
        }

        $this->batches[$job->id] = [
            'released' => $released,
            'cutoff' => $released > 0 ? (int) $applications[$released - 1]->id : 0,
        ];

        return $released;
    }

    /**
     * Narrow a query of one job's applications to the ones the employer may see.
     *
     * @param  Builder<JobApplication>|HasMany<JobApplication, JobListing>  $query
     */
    public function constrain(Builder|HasMany $query, JobListing $job): void
    {
        $cutoff = $this->hasJobPlan() ? $this->cutoff($job) : 0;

        $query->where(fn (Builder $q) => $q
            ->where('job_applications.id', '<=', $cutoff)
            ->orWhere(fn (Builder $kept) => $kept->kept()));
    }

    /**
     * The applications to all of the account's jobs that the employer may
     * see. A visible applicant's number shows without an unlock.
     *
     * @return Builder<JobApplication>
     */
    public function visibleApplications(): Builder
    {
        $query = JobApplication::query()
            ->whereHas('job', fn (Builder $q) => $q->where('employer_id', $this->account->id));

        if (! $this->hasJobPlan()) {
            return $query->kept();
        }

        $jobs = JobListing::where('employer_id', $this->account->id)
            ->whereHas('applications')
            ->get();

        // Every job's applications in one query, not one per job: the
        // Karigar Database ran 30 of these per page (QA 7 Dec 2026).
        $byJob = JobApplication::whereIn('job_listing_id', $jobs->pluck('id'))
            ->orderBy('id')
            ->get(['id', 'job_listing_id', 'status', 'shortlisted_at', 'interview_at'])
            ->groupBy('job_listing_id');

        $cutoffs = $jobs->mapWithKeys(function (JobListing $job) use ($byJob) {
            $this->released($job, ($byJob[$job->id] ?? new Collection)->values());

            return [$job->id => $this->batches[$job->id]['cutoff']];
        });

        return $query->where(function (Builder $q) use ($cutoffs) {
            $q->kept();

            foreach ($cutoffs as $jobId => $cutoff) {
                $q->orWhere(fn (Builder $released) => $released
                    ->where('job_applications.job_listing_id', $jobId)
                    ->where('job_applications.id', '<=', $cutoff));
            }
        });
    }

    /**
     * Whether the karigar applied to one of the account's jobs and the
     * employer can see that application.
     */
    public function isVisibleApplicant(int $workerId): bool
    {
        return $this->visibleApplications()->where('worker_id', $workerId)->exists();
    }

    public function isVisible(JobApplication $application): bool
    {
        if ($application->isKept()) {
            return true;
        }

        return $this->hasJobPlan() && $application->id <= $this->cutoff($application->job);
    }

    /**
     * What the applicants screen tells the employer about the ones it cannot
     * see yet, and why.
     *
     * @return array{total: int, visible: int, hidden: int, reason: string|null, undecided: int, next_batch: int}
     */
    public function summary(JobListing $job): array
    {
        $total = $job->applications()->count();
        $visible = tap($job->applications(), fn ($q) => $this->constrain($q, $job))->count();
        $hidden = $total - $visible;

        $reason = match (true) {
            $hidden === 0 => null,
            $this->hasJobPlan() => 'batch',
            $this->account->jobPlanLapsed() => 'plan_expired',
            default => 'no_plan',
        };

        $undecided = 0;
        $next = 0;

        if ($reason === 'batch') {
            $released = $this->released($job);
            $undecided = $job->applications()->orderBy('id')->limit($released)->get()->reject->isDecided()->count();
            $next = min(self::nextBatch(), $total - $released);
        }

        return [
            'total' => $total,
            'visible' => $visible,
            'hidden' => $hidden,
            // null (nothing hidden) | batch | plan_expired | no_plan
            'reason' => $reason,
            // In a batch: how many shown applicants still need a decision
            // before the next `next_batch` open.
            'undecided' => $undecided,
            'next_batch' => $next,
        ];
    }

    private function cutoff(JobListing $job): int
    {
        $this->released($job);

        return $this->batches[$job->id]['cutoff'];
    }
}
