<?php

namespace App\Support;

use App\Models\JobInvite;
use App\Models\JobListing;
use App\Models\User;
use App\Models\WorkerProfile;
use App\Notifications\JobInviteNotification;
use App\Services\ContactUnlocks;
use App\Services\WorkerRejections;

/**
 * "Invite to apply" and the karigars matched to a job: one set of rules for
 * the employer app (Api\Employer\JobController) and the web panel.
 */
class JobInvites
{
    public const SENT = 'sent';

    public const ALREADY = 'already';

    public const JOB_NOT_HIRING = 'job_not_hiring';

    public const WORKER_UNAVAILABLE = 'worker_unavailable';

    /**
     * Invites a karigar to apply. Idempotent per job and karigar.
     *
     * @return self::* one of the constants above
     */
    public static function send(JobListing $job, User $worker, ?string $message = null): string
    {
        // Paused by a lapsed plan, closed or expired: the invite would lead
        // the karigar to a job page they cannot open.
        if (! $job->isOpenForApplications()) {
            return self::JOB_NOT_HIRING;
        }

        if ($worker->isUnavailableWorker()) {
            return self::WORKER_UNAVAILABLE;
        }

        $invite = JobInvite::firstOrCreate(
            ['job_listing_id' => $job->id, 'worker_id' => $worker->id],
            ['employer_id' => $job->employer_id, 'message' => $message],
        );

        if (! $invite->wasRecentlyCreated) {
            return self::ALREADY;
        }

        $job->loadMissing('employer:id,name');
        $worker->notify(new JobInviteNotification($job, $message));

        return self::SENT;
    }

    /** What the employer is told for each result. */
    public static function message(string $result, User $worker): string
    {
        return match ($result) {
            self::SENT => __('Invite sent to :name.', ['name' => $worker->name]),
            self::ALREADY => __('This karigar has already been invited.'),
            self::JOB_NOT_HIRING => __('This job is not taking applications, so nobody can be invited to it.'),
            default => __('This karigar is not available for work right now.'),
        };
    }

    /**
     * Up to 20 available karigars who fit the job (its skills or category,
     * city and minimum experience) and have not applied yet.
     *
     * @return list<array<string, mixed>>
     */
    public static function matches(JobListing $job, User $employer): array
    {
        $applied = $job->applications()->pluck('worker_id');
        $invited = $job->invites()->pluck('worker_id');
        $skills = collect($job->skills ?? [])->filter()->values();
        // Karigars this employer turned down in the Worker Database.
        $rejected = WorkerRejections::for($employer)->ids();

        $profiles = WorkerProfile::query()
            ->with('user:id,name', 'user.kyc')
            ->whereHas('user', fn ($q) => $q->where('role', 'worker')->whereNotIn('id', $applied))
            ->whereNotIn('user_id', $rejected)
            ->where('available', true)
            ->when($skills->isNotEmpty() || $job->category, function ($q) use ($skills, $job) {
                $q->where(function ($q) use ($skills, $job) {
                    foreach ($skills as $skill) {
                        $q->orWhereJsonContains('skills', $skill);
                    }

                    if ($job->category) {
                        $q->orWhereJsonContains('skills', $job->category);
                    }
                });
            })
            ->when($job->city, fn ($q) => $q->where('city', $job->city))
            ->when($job->experience_min, fn ($q, $min) => $q->where('experience_years', '>=', $min))
            ->orderByDesc('experience_years')
            ->limit(20)
            ->get();

        $origin = KarigarLocation::jobOrigin($job, $employer);
        $othersUnlocked = ContactUnlocks::for($employer)->othersUnlockCounts($profiles->pluck('user_id')->all());

        return $profiles->map(fn (WorkerProfile $w) => [
            'id' => $w->id,
            'user_id' => $w->user_id,
            'name' => $w->user?->name,
            'avatar_url' => $w->avatar_url,
            'skills' => $w->skills ?? [],
            'city' => $w->city,
            'state' => $w->state,
            'experience_years' => $w->experience_years,
            'expected_wage' => $w->expected_wage,
            'wage_type' => $w->wage_type,
            'available' => (bool) $w->available,
            'verified' => (bool) $w->user?->isKycVerified(),
            'rating' => $w->user?->averageRating() ?? 0.0,
            // Measured from the job's site.
            ...KarigarLocation::for($w, $origin),
            'unlocked_by_count' => $othersUnlocked[$w->user_id] ?? 0,
            'invited' => $invited->contains($w->user_id),
        ])->values()->all();
    }
}
