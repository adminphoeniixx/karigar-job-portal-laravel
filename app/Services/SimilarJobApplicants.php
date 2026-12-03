<?php

namespace App\Services;

use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Karigars who applied to another employer's job of a craft: they are
 * interested in that work even when their own profile lists other skills,
 * so the Worker Database shows them to every employer hiring that craft, with
 * "Applied to 2 similar jobs" on their card.
 */
final class SimilarJobApplicants
{
    /** The most applicants one craft brings into a search. */
    private const LIMIT = 2000;

    private function __construct(private readonly User $employer) {}

    public static function for(User $employer): self
    {
        return new self($employer);
    }

    /**
     * Users who applied to another employer's job in this craft, newest
     * applications first.
     *
     * @return list<int>
     */
    public function userIds(string $category): array
    {
        return $this->applications([$category])
            ->orderByDesc('job_applications.id')
            ->limit(self::LIMIT * 3)
            ->pluck('job_applications.worker_id')
            ->unique()
            ->take(self::LIMIT)
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * How many of another employer's jobs each user applied to, in the given
     * craft, or else in the crafts this employer hires for.
     *
     * @param  list<int>  $userIds
     * @return array<int, int> user id => count
     */
    public function counts(array $userIds, ?string $category = null): array
    {
        $crafts = $category !== null && trim($category) !== '' ? [$category] : $this->employerCrafts();

        if ($userIds === [] || $crafts === []) {
            return [];
        }

        return $this->applications($crafts)
            ->whereIn('job_applications.worker_id', $userIds)
            ->groupBy('job_applications.worker_id')
            ->selectRaw('job_applications.worker_id as user_id, count(distinct job_applications.job_listing_id) as jobs')
            ->toBase()
            ->get()
            ->mapWithKeys(fn ($row) => [(int) $row->user_id => (int) $row->jobs])
            ->all();
    }

    /**
     * The crafts of this employer's jobs plus the ones on their profile.
     *
     * @return list<string>
     */
    public function employerCrafts(): array
    {
        $account = $this->employer->employerAccount();

        return collect($account->jobListings()->whereNotNull('category')->distinct()->pluck('category'))
            ->merge((array) ($account->employerProfile?->hiring_categories ?? []))
            ->map(fn ($c) => trim((string) $c))
            ->filter()
            ->unique(fn ($c) => mb_strtolower($c))
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $crafts
     */
    private function applications(array $crafts)
    {
        $account = $this->employer->employerAccount();

        return JobApplication::query()
            ->join('job_listings', 'job_listings.id', '=', 'job_applications.job_listing_id')
            ->where('job_listings.employer_id', '!=', $account->id)
            ->whereIn(DB::raw('lower(job_listings.category)'), array_map('mb_strtolower', $crafts));
    }
}
