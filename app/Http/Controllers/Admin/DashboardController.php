<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Enums\KycStatus;
use App\Enums\ScreeningCallStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Controllers\RazorpayWebhookController;
use App\Models\Invoice;
use App\Models\JobApplication;
use App\Models\JobListing;
use App\Models\KycDocument;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\User;
use App\Models\VerificationCall;
use App\Services\RazorpayService;
use App\Support\CityGrowth;
use App\Support\JobModeration;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Admin overview: platform-wide counts, revenue, and recent signups.
     */
    public function index(Request $request, RazorpayService $razorpay): Response
    {
        // Plans being used right now. A row can still say "active" long after
        // its period ended, so the status alone is not enough: entitled() also
        // looks at ends_at, the same rule that decides what an employer can do.
        $live = Subscription::query()->entitled()->with('plan:id,price,duration_days')->get();

        // What those plans bring in per 30 days, before GST. A 15-day plan
        // counts double and a 90-day plan a third, so the plans compare.
        $mrr = $live->sum(fn (Subscription $sub) => (float) $sub->plan?->price * 30 / max(1, (int) ($sub->plan?->duration_days ?: 30)));

        $weekAgo = now()->subDays(7);
        $thisMonth = LocalTime::now()->startOfMonth();

        return Inertia::render('admin/Dashboard', [
            'stats' => [
                'workers' => User::where('role', UserRole::Worker->value)->count(),
                'employers' => User::where('role', UserRole::Employer->value)->count(),
                'suspended' => User::whereNotNull('suspended_at')->count(),
                'activeJobs' => JobListing::where('status', JobStatus::Active->value)->count(),
                // Active and open to applications: the employer's plan has not run out.
                'hiringJobs' => JobListing::active()->hiring()->count(),
                'totalJobs' => JobListing::count(),
                'applications' => JobApplication::count(),
                'activeSubscriptions' => $live->count(),
                'pendingKyc' => KycDocument::where('status', KycStatus::Pending->value)->count(),
                'jobsInReview' => JobListing::where('moderation_status', JobModeration::PENDING)->count(),
                'mrr' => round($mrr, 2),
                // Money that actually came in: every invoice, renewals and AI
                // credit packs included, GST included.
                'collectedThisMonth' => (float) Invoice::where('issued_at', '>=', $thisMonth->utc())->sum('total_amount'),
                'collectedLastMonth' => (float) Invoice::where('issued_at', '>=', $thisMonth->subMonth()->utc())
                    ->where('issued_at', '<', $thisMonth->utc())->sum('total_amount'),
            ],
            // Real "new in the last 7 days" deltas shown as trend chips on the tiles.
            'deltas' => [
                'workers' => User::where('role', UserRole::Worker->value)->where('created_at', '>=', $weekAgo)->count(),
                'employers' => User::where('role', UserRole::Employer->value)->where('created_at', '>=', $weekAgo)->count(),
                'activeJobs' => JobListing::where('status', JobStatus::Active->value)->where('created_at', '>=', $weekAgo)->count(),
                'applications' => JobApplication::where('created_at', '>=', $weekAgo)->count(),
            ],
            // Application funnel breakdown for the composition bar.
            'applicationBreakdown' => [
                'pending' => JobApplication::where('status', ApplicationStatus::Pending->value)->count(),
                'accepted' => JobApplication::where('status', ApplicationStatus::Accepted->value)->count(),
                'rejected' => JobApplication::where('status', ApplicationStatus::Rejected->value)->count(),
                'withdrawn' => JobApplication::where('status', ApplicationStatus::Withdrawn->value)->count(),
            ],
            'daily' => [
                'karigars' => $this->daily(User::where('role', UserRole::Worker->value)),
                'employers' => $this->daily(User::where('role', UserRole::Employer->value)),
                'jobs' => $this->daily(JobListing::query()),
                'applications' => $this->daily(JobApplication::query()),
            ],
            // KYC calls dialled today and still booked.
            'calls' => [
                'today' => VerificationCall::where('started_at', '>=', LocalTime::now()->startOfDay()->utc())->count(),
                'booked' => VerificationCall::where('status', ScreeningCallStatus::Scheduled)->count(),
            ],
            // A renewal is recorded only from Razorpay's own message. With none
            // ever received, employers are charged and their plans still end.
            'razorpaySilent' => $razorpay->configured() && blank(Setting::get(RazorpayWebhookController::LAST_AT_KEY)),
            'today' => LocalTime::now()->toDateString(),
            // Cities to run job post ads in, for admins who may open City Growth.
            'readyCities' => $request->user()->adminCan('reports')
                ? CityGrowth::cities()->where('status', 'ready')->take(5)->map(fn (array $c) => ['city' => $c['city'], 'karigars' => $c['karigars'], 'open_jobs' => $c['open_jobs']])->values()
                : [],
            'signupsByLocation' => $this->signupsByLocation(),
            'recentUsers' => User::latest()->limit(8)->get(['id', 'name', 'email', 'phone', 'role', 'created_at', 'suspended_at'])
                ->map(fn (User $u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    // OTP accounts carry a placeholder address; their number is the contact.
                    'contact' => str_ends_with((string) $u->email, '@phone.karigar') ? ($u->phone ?: '—') : $u->email,
                    'role' => $u->role->value,
                    'created_at' => $u->created_at,
                    'suspended_at' => $u->suspended_at,
                ]),
        ]);
    }

    /**
     * New rows per day for the last 14 days, zero-filled. Days are Indian
     * days: a signup at 01:00 IST counts for that date.
     *
     * @param  Builder<covariant Model>  $rows
     * @return list<array{date: string, count: int}>
     */
    private function daily(Builder $rows): array
    {
        $today = LocalTime::now()->startOfDay();
        $day = LocalTime::bucket('created_at', 'day');

        $counts = $rows->toBase()
            ->where('created_at', '>=', $today->subDays(13)->utc())
            ->selectRaw("$day as day, count(*) as total")
            ->groupByRaw($day)
            ->pluck('total', 'day');

        return array_map(function (int $ago) use ($today, $counts): array {
            $date = $today->subDays($ago)->toDateString();

            return ['date' => $date, 'count' => (int) ($counts[$date] ?? 0)];
        }, range(13, 0));
    }

    /**
     * Sign-ups by state, with the cities inside each state, for karigars and employers,
     * and the jobs posted there. Each account is counted once, from its profile
     * location, and each job from its own; one with no location is shown as "Not
     * given", so the totals add up. `total` is accounts only.
     *
     * @return array<int, array{state: string, karigars: int, employers: int, total: int, jobs: int, cities: array<int, array{city: string, karigars: int, employers: int, total: int, jobs: int}>}>
     */
    private function signupsByLocation(): array
    {
        $rows = collect();

        foreach ([
            ['role' => UserRole::Worker->value, 'group' => 'karigars', 'table' => 'worker_profiles'],
            ['role' => UserRole::Employer->value, 'group' => 'employers', 'table' => 'employer_profiles'],
        ] as $source) {
            // The full expressions are repeated in GROUP BY on purpose: a bare alias
            // named "state" would clash with the joined profile's own state column.
            $state = "COALESCE(NULLIF({$source['table']}.state, ''), 'Not given')";
            $city = "COALESCE(NULLIF({$source['table']}.city, ''), 'Not given')";

            $rows = $rows->merge(
                User::query()->toBase()
                    ->leftJoin($source['table'], $source['table'].'.user_id', '=', 'users.id')
                    ->where('users.role', $source['role'])
                    ->selectRaw("$state as state, $city as city, count(*) as total")
                    ->groupByRaw("$state, $city")
                    ->get()
                    ->map(fn ($row) => ['state' => (string) $row->state, 'city' => (string) $row->city, 'group' => $source['group'], 'total' => (int) $row->total])
            );
        }

        $jobState = "COALESCE(NULLIF(state, ''), 'Not given')";
        $jobCity = "COALESCE(NULLIF(city, ''), 'Not given')";

        $rows = $rows->merge(
            JobListing::query()->toBase()
                ->selectRaw("$jobState as job_state, $jobCity as job_city, count(*) as total")
                ->groupByRaw("$jobState, $jobCity")
                ->get()
                ->map(fn ($row) => ['state' => (string) $row->job_state, 'city' => (string) $row->job_city, 'group' => 'jobs', 'total' => (int) $row->total])
        );

        return $rows
            ->groupBy('state')
            ->map(function ($stateRows, $state) {
                $cities = $stateRows
                    ->groupBy('city')
                    ->map(fn ($cityRows, $city) => [
                        'city' => (string) $city,
                        'karigars' => (int) $cityRows->where('group', 'karigars')->sum('total'),
                        'employers' => (int) $cityRows->where('group', 'employers')->sum('total'),
                        'total' => (int) $cityRows->where('group', '!=', 'jobs')->sum('total'),
                        'jobs' => (int) $cityRows->where('group', 'jobs')->sum('total'),
                    ])
                    ->sortBy([['total', 'desc'], ['jobs', 'desc']])
                    ->values();

                return [
                    'state' => (string) $state,
                    'karigars' => (int) $cities->sum('karigars'),
                    'employers' => (int) $cities->sum('employers'),
                    'total' => (int) $cities->sum('total'),
                    'jobs' => (int) $cities->sum('jobs'),
                    'cities' => $cities->all(),
                ];
            })
            ->sortBy([['total', 'desc'], ['jobs', 'desc']])
            ->values()
            ->all();
    }
}
