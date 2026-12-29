<?php

namespace App\Support;

use App\Enums\KycStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\CityAd;
use App\Models\JobListing;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorkerProfile;
use App\Notifications\CityReadyNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Where to run ads for job posts (29 Dec 2026). A city with enough verified
 * karigars looking for work is recommended by itself: employers brought in there
 * find people who may apply. Those whose KYC is missing are shown, not counted;
 * while karigar verification is switched off, everyone counts. The admins set how many are enough, and are told once per city.
 *
 * Places within {@see NEAR_KM} of a bigger one are counted with it: karigars
 * write Gurgaon and Gurugram, or Mumbai, Bandra and Mahim, for one job market.
 */
class CityGrowth
{
    public const TARGET_KEY = 'city_ready_target';

    public const DEFAULT_TARGET = 25;

    /** As far as a karigar travels unless they choose otherwise. */
    public const NEAR_KM = 15;

    /** Fewer karigars than this for each open job: the city has jobs enough. */
    public const KARIGARS_PER_JOB = 5;

    private const PACE_DAYS = 14;

    public static function target(): int
    {
        return max(1, Setting::int(self::TARGET_KEY, self::DEFAULT_TARGET));
    }

    /**
     * Every place with karigars, the ones to act on first.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function cities(): Collection
    {
        $target = self::target();
        $areas = self::areas();
        $ads = CityAd::query()->get()->keyBy(fn (CityAd $ad) => self::key($ad->state, $ad->city));
        $place = fn (object $row): ?int => self::areaOf($areas, $row);

        $employers = DB::table('employer_profiles')->join('users', 'users.id', '=', 'employer_profiles.user_id')
            ->where('users.role', UserRole::Employer->value)
            ->get(['employer_profiles.state', 'employer_profiles.city', 'employer_profiles.latitude', 'employer_profiles.longitude', 'users.created_at'])
            ->groupBy(fn (object $row) => $place($row) ?? 'elsewhere');
        $columns = ['id', 'state', 'city', 'latitude', 'longitude', 'created_at'];
        $jobs = JobListing::query()->toBase()->get($columns)->groupBy(fn (object $row) => $place($row) ?? 'elsewhere');
        $open = JobListing::query()->open()->pluck('id')->flip();

        $order = ['ready' => 0, 'ad_running' => 1, 'close' => 2, 'growing' => 3, 'served' => 4];

        return $areas->map(function (array $area, int $i) use ($target, $ads, $employers, $jobs, $open) {
            $ad = collect($area['keys'])->map(fn (string $key) => $ads->get($key))->filter()
                ->sortByDesc(fn (CityAd $ad) => [$ad->ad_started_at !== null, $ad->id])->first();
            $since = $ad?->ad_started_at;
            $jobsHere = $jobs->get($i, collect());
            $employersHere = $employers->get($i, collect());
            $openJobs = $jobsHere->filter(fn (object $job) => $open->has($job->id))->count();
            $after = fn (Collection $rows) => $rows->filter(fn (object $row) => CarbonImmutable::parse($row->created_at)->gte($since))->count();
            $karigars = $area['karigars'];
            $missing = max(0, $target - $karigars);

            return [
                'state' => $area['state'],
                'city' => $area['city'],
                'nearby' => $area['nearby'],
                'karigars' => $karigars,
                'new_karigars' => $area['new'],
                'kyc_pending' => $area['kyc_pending'],
                'kyc_missing' => $area['kyc_missing'],
                'crafts' => $area['crafts'],
                'employers' => $employersHere->count(),
                'open_jobs' => $openJobs,
                'missing' => $missing,
                // At the pace of the last two weeks; null when nobody was verified.
                'days_left' => $missing > 0 && $area['new'] > 0 ? (int) ceil($missing * self::PACE_DAYS / $area['new']) : null,
                'status' => match (true) {
                    $since !== null => 'ad_running',
                    $missing === 0 && $openJobs > 0 && $karigars / $openJobs < self::KARIGARS_PER_JOB => 'served',
                    $missing === 0 => 'ready',
                    $karigars >= $target * 0.6 => 'close',
                    default => 'growing',
                },
                'alerted' => $ad?->alerted_at !== null,
                'ad' => $since === null ? null : [
                    'since' => $since->timezone(config('app.display_timezone'))->format('d M Y'),
                    'employers' => $after($employersHere),
                    'jobs' => $after($jobsHere),
                ],
                'ad_text' => self::adText($area['city'], $karigars, array_column($area['crafts'], 'name')),
            ];
        })->sortBy([fn (array $a, array $b) => [$order[$a['status']], -$a['karigars'], -$a['kyc_pending'], -$a['kyc_missing'], $a['city']] <=> [$order[$b['status']], -$b['karigars'], -$b['kyc_pending'], -$b['kyc_missing'], $b['city']]])->values();
    }

    /**
     * Tell the admins about cities that have just become ready, once each.
     *
     * @return list<string> the cities told about
     */
    public static function announce(): array
    {
        $ready = self::cities()->filter(fn (array $city) => $city['status'] === 'ready' && ! $city['alerted']);

        if ($ready->isEmpty()) {
            return [];
        }

        $admins = User::query()->where('role', UserRole::Admin->value)->with('adminRole')->get()
            ->filter(fn (User $admin) => $admin->adminCan('reports'));

        // Nobody to tell yet: leave it for the next run.
        if ($admins->isEmpty()) {
            return [];
        }

        foreach ($ready as $city) {
            CityAd::query()->updateOrCreate(
                ['state' => $city['state'], 'city' => $city['city']],
                ['alerted_at' => now(), 'alerted_count' => $city['karigars']],
            );
            Notification::send($admins, new CityReadyNotification($city));
        }

        return $ready->pluck('city')->values()->all();
    }

    /** The ad for a city was started or stopped by an admin. */
    public static function setAd(array $city, bool $running, User $admin): void
    {
        $names = [$city['city'], ...$city['nearby']];

        // One record for the place, whichever of its names it was saved under.
        CityAd::query()->where('state', $city['state'])->whereIn('city', $names)->update(['ad_started_at' => null, 'started_by' => null]);

        if ($running) {
            CityAd::query()->updateOrCreate(
                ['state' => $city['state'], 'city' => $city['city']],
                ['ad_started_at' => now(), 'started_by' => $admin->id],
            );
        }
    }

    /**
     * Karigars looking for work and not suspended, by place: the verified ones
     * counted, the others by what their KYC waits for.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private static function areas(): Collection
    {
        $crafts = array_flip(Category::cachedActiveNames());
        $lately = now()->subDays(self::PACE_DAYS);
        $kycAsked = Verification::forWorkers();

        $towns = WorkerProfile::query()->toBase()
            ->join('users', 'users.id', '=', 'worker_profiles.user_id')
            ->leftJoin('kyc_documents', 'kyc_documents.user_id', '=', 'users.id')
            ->where('users.role', UserRole::Worker->value)
            ->whereNull('users.suspended_at')
            ->where('worker_profiles.available', true)
            ->where('worker_profiles.state', '!=', '')
            ->where('worker_profiles.city', '!=', '')
            ->get(['worker_profiles.state', 'worker_profiles.city', 'worker_profiles.latitude', 'worker_profiles.longitude', 'worker_profiles.skills', 'users.created_at', 'kyc_documents.status as kyc', 'kyc_documents.reviewed_at'])
            ->groupBy(fn (object $row) => self::key($row->state, $row->city))
            ->map(fn (Collection $rows, string $key) => [
                'key' => $key,
                'state' => trim($rows[0]->state),
                'city' => trim($rows[0]->city),
                'rows' => $rows,
                'lat' => $rows->pluck('latitude')->filter()->map(fn ($v) => (float) $v)->median(),
                'lng' => $rows->pluck('longitude')->filter()->map(fn ($v) => (float) $v)->median(),
            ])
            ->sortBy([fn (array $a, array $b) => [-$a['rows']->count(), $a['city']] <=> [-$b['rows']->count(), $b['city']]])
            ->values();

        $areas = [];

        // Biggest first: each place joins the first bigger one of its state near it.
        foreach ($towns as $town) {
            foreach ($areas as $i => $area) {
                if ($area['state'] === $town['state'] && self::near($area, $town)) {
                    $areas[$i]['nearby'][] = $town['city'];
                    $areas[$i]['keys'][] = $town['key'];
                    $areas[$i]['rows'] = $area['rows']->concat($town['rows']);

                    continue 2;
                }
            }

            $areas[] = [...$town, 'nearby' => [], 'keys' => [$town['key']]];
        }

        return collect($areas)->map(function (array $area) use ($crafts, $lately, $kycAsked) {
            $counted = $kycAsked ? $area['rows']->where('kyc', KycStatus::Verified->value) : $area['rows'];
            $pending = $kycAsked ? $area['rows']->where('kyc', KycStatus::Pending->value)->count() : 0;

            return [
                ...array_diff_key($area, ['rows' => 1, 'key' => 1]),
                'karigars' => $counted->count(),
                'kyc_pending' => $pending,
                'kyc_missing' => $area['rows']->count() - $counted->count() - $pending,
                // Counted since: verified, or joined while no KYC is asked for.
                'new' => $counted->filter(fn (object $row) => CarbonImmutable::parse($kycAsked ? ($row->reviewed_at ?? $row->created_at) : $row->created_at)->gte($lately))->count(),
                'crafts' => $counted
                    ->flatMap(fn (object $row) => array_unique(array_filter((array) json_decode((string) $row->skills, true), fn ($skill) => is_string($skill) && isset($crafts[$skill]))))
                    ->countBy()->sortDesc()->take(3)
                    ->map(fn (int $count, string $name) => ['name' => $name, 'count' => $count])->values()->all(),
            ];
        });
    }

    /** Which area an employer or a job is in: by its city's name, else the closest within reach. */
    private static function areaOf(Collection $areas, object $row): ?int
    {
        $key = self::key((string) $row->state, (string) $row->city);
        $named = $areas->search(fn (array $area) => in_array($key, $area['keys'], true));

        if ($named !== false) {
            return $named;
        }

        $spot = ['lat' => $row->latitude === null ? null : (float) $row->latitude, 'lng' => $row->longitude === null ? null : (float) $row->longitude];

        return $areas->filter(fn (array $area) => self::near($area, $spot))
            ->sortBy(fn (array $area) => self::km($area, $spot))->keys()->first();
    }

    private static function near(array $a, array $b): bool
    {
        return isset($a['lat'], $a['lng'], $b['lat'], $b['lng']) && self::km($a, $b) <= self::NEAR_KM;
    }

    private static function km(array $a, array $b): float
    {
        return KarigarLocation::km([$a['lat'], $a['lng']], [$b['lat'], $b['lng']]);
    }

    private static function key(string $state, string $city): string
    {
        return mb_strtolower(trim($state)).'|'.mb_strtolower(trim($city));
    }

    /**
     * A ready ad for employers, with a number that is true: rounded down.
     *
     * @param  list<string>  $crafts
     */
    private static function adText(string $city, int $karigars, array $crafts): string
    {
        $number = $karigars >= 10 ? (intdiv($karigars, 5) * 5).'+' : (string) $karigars;
        $free = Setting::bool('first_post_free_enabled', true) ? 'Pehli job post free. ' : '';
        $work = $crafts === [] ? '' : ' ('.implode(', ', $crafts).')';

        return "{$city} mein {$number} karigar kaam ke liye taiyar hain{$work}. {$free}Super Karigar par apni job post karein: ".url('/');
    }
}
