<?php

namespace App\Http\Controllers\Employer;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ReviewController;
use App\Models\JobListing;
use App\Models\User;
use App\Models\WorkerProfile;
use App\Services\ContactList;
use App\Services\ContactUnlocks;
use App\Services\SimilarJobApplicants;
use App\Services\WorkerRejections;
use App\Support\EmployerVerification;
use App\Support\KarigarLocation;
use App\Support\MatchingSkills;
use App\Support\ReferenceData;
use App\Support\WorkerDirectorySearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

class WorkerDirectoryController extends Controller
{
    /**
     * Employer-facing worker directory, powered by Typesense.
     */
    public function index(Request $request): Response
    {
        // The same filters and sorts as the app ({@see WorkerDirectorySearch}).
        $filters = $request->validate(WorkerDirectorySearch::rules());

        // Rejected karigars leave the list, so the next ones move up into the
        // plan's reach, and wait under the "Rejected" tab.
        $rejections = WorkerRejections::for($request->user());
        $onlyRejected = (bool) ($filters['rejected'] ?? false);
        $similar = SimilarJobApplicants::for($request->user());
        $matchJobs = MatchingSkills::jobs($request->user());
        $matchCrafts = MatchingSkills::crafts($matchJobs, $filters['match_job'] ?? null);
        $search = WorkerProfile::search(trim($filters['q'] ?? '') ?: '*')
            ->query(fn ($query) => $query->with('user:id,name,email,phone'));

        // A job picked under "Matching skills" (or the newest live job) is
        // where distances are measured from, as in the app.
        $matchJobId = ctype_digit((string) ($filters['match_job'] ?? '')) ? (int) $filters['match_job'] : null;
        $origin = KarigarLocation::directoryOrigin($request->user(), null, isset($filters['job_id']) ? (int) $filters['job_id'] : $matchJobId);
        $point = $origin['point'];
        $where = $point === null ? $filters : ['latitude' => $point[0], 'longitude' => $point[1]] + $filters;
        if ($matchCrafts !== null) {
            $where['match_crafts'] = $matchCrafts;
        }

        $filterBy = collect([
            WorkerDirectorySearch::filterBy($where, $similar),
            $rejections->searchFilter($onlyRejected),
        ])->filter()->join(' && ');
        $sortBy = WorkerDirectorySearch::sortBy($where);

        $options = array_filter(['filter_by' => $filterBy, 'sort_by' => $sortBy], fn ($v) => $v !== '');
        if ($options !== []) {
            $search->options($options);
        }

        // The plan (+ admin bonus) decides how far down the results the
        // employer may reach. Numbers stay hidden until the karigar is
        // unlocked, which spends from the same pool as applicant unlocks.
        $quota = $request->user()->contactDatabaseQuota();
        $wallet = ContactUnlocks::for($request->user());
        $unlockedIds = array_flip($wallet->unlockedWorkerIds());
        $perPage = 15;
        $page = max(1, (int) $request->query('page', 1));
        $offset = ($page - 1) * $perPage;

        $workers = $onlyRejected && $rejections->count() === 0
            ? new LengthAwarePaginator([], 0, $perPage, $page, ['path' => $request->url()])
            : $search->paginate($perPage)->withQueryString();

        $othersUnlocked = $wallet->othersUnlockCounts($workers->getCollection()->pluck('user_id')->all());

        $index = 0;
        // One query for the page's ratings, not one per karigar.
        $ratings = User::averageRatings($workers->getCollection()->pluck('user_id')->all());

        $workers->getCollection()->transform(function (WorkerProfile $w) use (&$index, $offset, $quota, $unlockedIds, $point, $othersUnlocked, $rejections, $ratings) {
            $inQuota = $quota > 0 && ($offset + $index) < $quota;
            // A number shows while the database is open to the employer.
            $paidFor = isset($unlockedIds[$w->user_id]);
            $unlocked = $paidFor && $quota > 0;
            $index++;

            return [
                'id' => $w->id,
                'user_id' => $w->user_id,
                'name' => $w->user?->name,
                'avatar_url' => $w->avatar_url,
                'bio' => $w->bio,
                'skills' => $w->skills ?? [],
                'city' => $w->city,
                'state' => $w->state,
                'experience_years' => $w->experience_years,
                'expected_wage' => $w->expected_wage,
                'wage_type' => $w->wage_type,
                'rating' => $ratings[$w->user_id] ?? 0.0,
                ...KarigarLocation::for($w, $point),
                'unlocked_by_count' => $othersUnlocked[$w->user_id] ?? 0,
                'rejected' => $rejections->has($w->user_id),
                'phone' => $unlocked ? ($w->phone ?: $w->user?->phone) : null,
                'email' => $unlocked ? $w->user?->contactEmail() : null,
                'locked' => ! $unlocked,
                'can_unlock' => ! $paidFor && $inQuota,
            ];
        });

        return Inertia::render('workers/Index', [
            'workers' => $workers,
            'filters' => (object) $filters,
            'access' => [
                'quota' => $quota,
                'accessible' => min($workers->total(), $quota),
                'total' => $workers->total(),
                // A job or database plan that opens the Worker Database.
                'has_plan' => $quota > 0,
            ],
            'unlocks' => $this->unlocks($wallet),
            'contactCounts' => ContactList::for($request->user())->counts(),
            'rejectedCount' => $rejections->count(),
            // The "Matching skills" choices: this employer's live jobs.
            'matchJobs' => MatchingSkills::choices($matchJobs),
            // The filter sheet's choices.
            'options' => [
                'wage_types' => ReferenceData::options(ReferenceData::WORKER_WAGE_TYPES),
                'english_levels' => ReferenceData::options(ReferenceData::WORKER_ENGLISH_LEVELS),
                'resources' => ReferenceData::options(ReferenceData::WORKER_RESOURCES),
                'shifts' => ReferenceData::options(ReferenceData::SHIFT_LABELS),
                'sorts' => ReferenceData::options(ReferenceData::WORKER_SORT_LABELS),
                'education_levels' => ReferenceData::EDUCATION_LEVELS,
                'languages' => ReferenceData::SPOKEN_LANGUAGES,
                'states' => ReferenceData::states(),
            ],
            'originLabel' => $origin['label'],
        ]);
    }

    public function show(Request $request, WorkerProfile $worker): Response
    {
        $worker->load('user:id,name,email,phone');

        $wallet = ContactUnlocks::for($request->user());
        $unlocked = $worker->user !== null && $wallet->contactVisible($worker->user_id);
        $point = KarigarLocation::directoryOrigin($request->user())['point'];

        return Inertia::render('workers/Show', [
            'worker' => [
                'id' => $worker->id,
                'user_id' => $worker->user_id,
                'name' => $worker->user?->name,
                'avatar_url' => $worker->avatar_url,
                'bio' => $worker->bio,
                'skills' => $worker->skills ?? [],
                'city' => $worker->city,
                'state' => $worker->state,
                'experience_years' => $worker->experience_years,
                'expected_wage' => $worker->expected_wage,
                'wage_type' => $worker->wage_type,
                'available' => $worker->available,
                'gender' => $worker->gender,
                'age' => $worker->age(),
                'education' => $worker->education,
                'spoken_languages' => $worker->spoken_languages ?? [],
                'english_level' => $worker->english_level,
                'skill_certificate' => $worker->skill_certificate,
                'resources' => $worker->resources ?? [],
                'shift_preferences' => $worker->shift_preferences ?? [],
                ...KarigarLocation::for($worker, $point),
                'unlocked_by_count' => $wallet->othersUnlockCounts([$worker->user_id])[$worker->user_id] ?? 0,
                'rejected' => WorkerRejections::for($request->user())->has($worker->user_id),
                'phone' => $unlocked ? ($worker->phone ?: $worker->user?->phone) : null,
                'email' => $unlocked ? $worker->user?->contactEmail() : null,
                'contact_unlocked' => $unlocked,
                'can_unlock' => $worker->user !== null && ! $wallet->hasUnlocked($worker->user_id) && $request->user()->contactDatabaseQuota() > 0,
            ],
            'unlocks' => $this->unlocks($wallet),
            'reviews' => $worker->user ? ReviewController::summaryFor($worker->user) : null,
            // "Invite to a job", as in the app: the employer's live jobs.
            'inviteJobs' => $this->inviteJobs($request, $worker),
        ]);
    }

    /**
     * Reveal a karigar's number from the Worker Database, spending one contact
     * unlock (the same pool applicant unlocks use). Already unlocked is free.
     */
    public function unlock(Request $request, WorkerProfile $worker): RedirectResponse
    {
        if ($worker->user === null) {
            abort(404);
        }

        $wallet = ContactUnlocks::for($request->user());

        // Said before the plan: nobody should pay first and hear it afterwards.
        if (! $wallet->hasUnlocked($worker->user->id)
            && $blocked = EmployerVerification::unlockBlockMessage($request->user()->employerAccount())) {
            return back()->with('toast', ['type' => 'error', 'message' => $blocked]);
        }

        if ($request->user()->contactDatabaseQuota() <= 0) {
            return back()->with('toast', [
                'type' => 'error',
                'message' => __('Subscribe to a plan to unlock karigar contacts.'),
            ]);
        }

        if (! $wallet->unlockWorker($worker->user, $request->user())) {
            return back()->with('toast', [
                'type' => 'error',
                'message' => __('You have reached your plan\'s contact unlock limit.'),
            ]);
        }

        return back()->with('toast', [
            'type' => 'success',
            'message' => __('Contact unlocked.'),
        ]);
    }

    /**
     * Not interested: the karigar leaves this employer's searches. Free,
     * the number stays hidden and no unlock is spent.
     */
    public function reject(Request $request, WorkerProfile $worker): RedirectResponse
    {
        abort_if($worker->user === null, 404);

        WorkerRejections::for($request->user())->reject($worker->user, $request->user());

        return back()->with('toast', [
            'type' => 'success',
            'message' => __('Karigar rejected. They won\'t show in your search any more.'),
        ]);
    }

    public function restore(Request $request, WorkerProfile $worker): RedirectResponse
    {
        abort_if($worker->user === null, 404);

        WorkerRejections::for($request->user())->restore($worker->user);

        return back()->with('toast', [
            'type' => 'success',
            'message' => __('Karigar is back in your search.'),
        ]);
    }

    /**
     * The unlock counter the directory pages show.
     *
     * @return array{used: int, limit: int, remaining: int|null}
     */
    private function unlocks(ContactUnlocks $wallet): array
    {
        return [
            'used' => $wallet->unlocksUsed(),
            'limit' => $wallet->planLimit(),
            'remaining' => $wallet->planRemaining(),
        ];
    }

    /**
     * @return list<array{id: int, title: string, city: ?string, invited: bool, applied: bool}>
     */
    private function inviteJobs(Request $request, WorkerProfile $worker): array
    {
        return $request->user()->employerAccount()->jobListings()
            ->active()
            ->latest()
            ->limit(30)
            ->get(['id', 'title', 'city', 'status', 'expires_at', 'employer_id'])
            ->filter(fn (JobListing $job) => $job->isOpenForApplications())
            ->map(fn (JobListing $job) => [
                'id' => $job->id,
                'title' => $job->title,
                'city' => $job->city,
                'invited' => $job->invites()->where('worker_id', $worker->user_id)->exists(),
                'applied' => $job->applications()->where('worker_id', $worker->user_id)->exists(),
            ])->values()->all();
    }
}
