<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ApiHits;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin → API Hits: which API was called how often, by whom, and which callers
 * look stuck in a loop (many calls to one endpoint within a single minute).
 */
class ApiHitController extends Controller
{
    private const RANGES = [15, 60, 1440, 10080];

    private const THRESHOLDS = [10, 20, 30, 60];

    /** A loop seen within this many minutes is shown as still running. */
    private const RUNNING_MINUTES = 5;

    public function index(Request $request): Response
    {
        $filters = [
            'range' => $this->oneOf((int) $request->query('range'), self::RANGES, 60),
            'threshold' => $this->oneOf((int) $request->query('threshold'), self::THRESHOLDS, ApiHits::LOOP_THRESHOLD),
            'app' => in_array($request->query('app'), ['worker', 'employer', 'other'], true) ? $request->query('app') : null,
            'method' => trim((string) $request->query('method')) ?: null,
            'route' => trim((string) $request->query('route')) ?: null,
            'caller' => trim((string) $request->query('caller')) ?: null,
            'q' => trim((string) $request->query('q')) ?: null,
        ];

        $totals = $this->query($filters)
            ->selectRaw('SUM(hits) as hits, COUNT(DISTINCT caller) as callers, SUM(errors) as errors, SUM(server_errors) as server_errors')
            ->first();

        $loops = $this->loops($filters);
        $callers = $this->callers($filters);
        $users = $this->users($loops->pluck('user_id')->merge($callers->pluck('user_id')));

        $caller = fn (object $row): array => [
            'key' => $row->caller,
            'app' => $row->app,
            'user' => $users->get($row->user_id),
        ];

        return Inertia::render('admin/ApiHits', [
            'filters' => $filters,
            'ranges' => self::RANGES,
            'thresholds' => self::THRESHOLDS,
            'keepDays' => ApiHits::KEEP_DAYS,
            'totals' => [
                'hits' => (int) $totals->hits,
                'callers' => (int) $totals->callers,
                'errors' => (int) $totals->errors,
                'server_errors' => (int) $totals->server_errors,
            ],
            'loops' => $loops->map(fn (object $row) => [
                'method' => $row->method,
                'route' => $row->route,
                'caller' => $caller($row),
                'peak' => (int) $row->peak,
                'total' => (int) $row->total,
                'errors' => (int) $row->errors,
                'minutes' => (int) $row->loop_minutes,
                'from' => $this->iso($row->loop_from),
                'to' => $this->iso($row->loop_to),
                'running' => Carbon::parse($row->loop_to, 'UTC')->gte(now()->subMinutes(self::RUNNING_MINUTES)),
            ])->values(),
            'endpoints' => $this->endpoints($filters),
            'callers' => $callers->map(fn (object $row) => [
                'caller' => $caller($row),
                'hits' => (int) $row->total,
                'peak' => (int) $row->peak,
                'errors' => (int) $row->errors,
                'last' => $this->iso($row->last_minute),
            ])->values(),
        ]);
    }

    /**
     * The counts inside the chosen time range and filters.
     *
     * @param  array<string, mixed>  $filters
     */
    private function query(array $filters): Builder
    {
        $since = now()->subMinutes($filters['range'])->startOfMinute()->format('Y-m-d H:i:s');

        return DB::table(ApiHits::TABLE)
            ->where('minute', '>=', $since)
            ->when($filters['app'], fn (Builder $b, string $app) => $b->where('app', $app === 'other' ? '' : $app))
            ->when($filters['method'], fn (Builder $b, string $method) => $b->where('method', $method))
            ->when($filters['route'], fn (Builder $b, string $route) => $b->where('route', $route))
            ->when($filters['caller'], fn (Builder $b, string $caller) => $b->where('caller', $caller))
            ->when($filters['q'], fn (Builder $b, string $q) => $this->search($b, $q));
    }

    /** A phone number finds the account; anything else matches the address. */
    private function search(Builder $query, string $q): void
    {
        $digits = preg_replace('/\D/', '', $q);

        if (strlen($digits) >= 6 && preg_match('/^[\d\s+\-]+$/', $q)) {
            $query->whereIn('user_id', User::where('phone', 'like', '%'.substr($digits, -10))->pluck('id'));

            return;
        }

        $query->whereRaw('LOWER(route) LIKE ?', ['%'.mb_strtolower($q).'%']);
    }

    /**
     * One caller hitting one endpoint at or over the threshold in a minute.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, object>
     */
    private function loops(array $filters): Collection
    {
        $threshold = (int) $filters['threshold'];

        return $this->query($filters)
            ->select('method', 'route', 'caller', 'app')
            ->selectRaw('MAX(user_id) as user_id, MAX(hits) as peak, SUM(hits) as total, SUM(errors) as errors')
            // The threshold is one of THRESHOLDS, an integer: safe to inline.
            ->selectRaw("SUM(CASE WHEN hits >= {$threshold} THEN 1 ELSE 0 END) as loop_minutes")
            ->selectRaw("MIN(CASE WHEN hits >= {$threshold} THEN minute END) as loop_from")
            ->selectRaw("MAX(CASE WHEN hits >= {$threshold} THEN minute END) as loop_to")
            ->groupBy('method', 'route', 'caller', 'app')
            ->havingRaw("MAX(hits) >= {$threshold}")
            ->orderByDesc('loop_to')
            ->orderByDesc('peak')
            ->limit(50)
            ->get();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    private function endpoints(array $filters): Collection
    {
        return $this->query($filters)
            ->select('method', 'route')
            ->selectRaw('SUM(hits) as total, COUNT(DISTINCT caller) as callers, MAX(hits) as peak')
            ->selectRaw('SUM(total_ms) as total_ms, MAX(max_ms) as max_ms, SUM(errors) as errors, SUM(server_errors) as server_errors')
            ->groupBy('method', 'route')
            ->orderByDesc('total')
            ->orderBy('route')
            ->limit(200)
            ->get()
            ->map(fn (object $row) => [
                'method' => $row->method,
                'route' => $row->route,
                'hits' => (int) $row->total,
                'callers' => (int) $row->callers,
                'peak' => (int) $row->peak,
                'avg_ms' => (int) round($row->total_ms / max(1, $row->total)),
                'max_ms' => (int) $row->max_ms,
                'errors' => (int) $row->errors,
                'server_errors' => (int) $row->server_errors,
            ]);
    }

    /**
     * The busiest accounts and addresses.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, object>
     */
    private function callers(array $filters): Collection
    {
        return $this->query($filters)
            ->select('caller', 'app')
            ->selectRaw('MAX(user_id) as user_id, SUM(hits) as total, MAX(hits) as peak, SUM(errors) as errors, MAX(minute) as last_minute')
            ->groupBy('caller', 'app')
            ->orderByDesc('total')
            ->limit(25)
            ->get();
    }

    /**
     * @param  Collection<int, mixed>  $ids
     * @return Collection<int, array{id: int, name: string, phone: ?string}>
     */
    private function users(Collection $ids): Collection
    {
        return User::whereIn('id', $ids->filter()->unique()->values())
            ->get(['id', 'name', 'phone'])
            ->mapWithKeys(fn (User $user) => [$user->id => ['id' => $user->id, 'name' => $user->name, 'phone' => $user->phone]]);
    }

    /** Stored minutes are UTC; the browser shows them in the admin's own time. */
    private function iso(string $minute): string
    {
        return Carbon::parse($minute, 'UTC')->toIso8601String();
    }

    /**
     * @param  list<int>  $allowed
     */
    private function oneOf(int $value, array $allowed, int $default): int
    {
        return in_array($value, $allowed, true) ? $value : $default;
    }
}
