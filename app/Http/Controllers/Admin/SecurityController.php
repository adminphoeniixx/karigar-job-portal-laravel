<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AdminList;
use App\Support\OtpGuard;
use App\Support\SecurityLog;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin → Security (14 Dec 2026): what the security checks stopped (unsafe
 * uploads, OTP blocks and locks, rate limits), who it came from, and which
 * protections are switched on.
 */
class SecurityController extends Controller
{
    private const RANGES = [1, 7, 30, 90];

    public function index(Request $request): Response
    {
        $filters = [
            'range' => in_array((int) $request->query('range'), self::RANGES, true) ? (int) $request->query('range') : 7,
            'type' => in_array($request->query('type'), SecurityLog::TYPES, true) ? $request->query('type') : null,
            'q' => trim((string) $request->query('q')) ?: null,
        ];

        $byType = $this->query($filters, withType: false)
            ->select('type')
            ->selectRaw('SUM("count") as total, COUNT(*) as rows')
            ->groupBy('type')
            ->get()
            ->keyBy('type');

        $events = $this->query($filters)
            ->orderByDesc('last_at')
            ->orderByDesc('id')
            ->paginate(AdminList::perPage())
            ->withQueryString();

        $sources = $this->query($filters)
            ->whereNotNull('ip')
            ->select('ip')
            ->selectRaw('SUM("count") as total, COUNT(DISTINCT type) as kinds, MAX(last_at) as last_at')
            ->groupBy('ip')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        $users = $this->users(collect($events->items())->pluck('user_id'));

        return Inertia::render('admin/Security', [
            'filters' => $filters,
            'ranges' => self::RANGES,
            'keepDays' => SecurityLog::KEEP_DAYS,
            'counts' => collect(SecurityLog::TYPES)->mapWithKeys(fn (string $type) => [
                $type => (int) ($byType->get($type)->total ?? 0),
            ]),
            'events' => $events->through(fn (object $row) => [
                'id' => $row->id,
                'type' => $row->type,
                'user' => $users->get($row->user_id),
                'ip' => $row->ip,
                'phone' => $row->phone,
                'route' => $row->route,
                'app' => $row->app,
                'detail' => $row->detail ? json_decode($row->detail, true) : null,
                'count' => (int) $row->count,
                'first_at' => $this->iso($row->first_at),
                'last_at' => $this->iso($row->last_at),
            ]),
            'sources' => $sources->map(fn (object $row) => [
                'ip' => $row->ip,
                'total' => (int) $row->total,
                'kinds' => (int) $row->kinds,
                'last_at' => $this->iso($row->last_at),
            ])->values(),
            'protections' => $this->protections(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function query(array $filters, bool $withType = true): Builder
    {
        return DB::table(SecurityLog::TABLE)
            ->where('last_at', '>=', now()->subDays($filters['range']))
            ->when($withType && $filters['type'], fn (Builder $b) => $b->where('type', $filters['type']))
            ->when($filters['q'], fn (Builder $b, string $q) => $this->search($b, $q));
    }

    /** A phone number finds the number or the account; otherwise IP or name. */
    private function search(Builder $query, string $q): void
    {
        $digits = preg_replace('/\D/', '', $q);

        if (strlen($digits) >= 6 && preg_match('/^[\d\s+\-]+$/', $q)) {
            $last10 = substr($digits, -10);
            $query->where(fn (Builder $b) => $b
                ->where('phone', 'like', '%'.$last10)
                ->orWhereIn('user_id', User::where('phone', 'like', '%'.$last10)->pluck('id')));

            return;
        }

        if (filter_var($q, FILTER_VALIDATE_IP) || preg_match('/^[\d.:a-f]+$/i', $q)) {
            $query->where('ip', 'like', $q.'%');

            return;
        }

        $query->whereIn('user_id', User::whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($q).'%'])->limit(200)->pluck('id'));
    }

    /**
     * What is switched on, with the numbers it uses, so the page also answers
     * "is it working".
     *
     * @return list<array{label: string, value: string, on: bool}>
     */
    private function protections(): array
    {
        $clamav = (string) config('services.clamav.host') !== '';

        return [
            ['label' => 'OTP texts per number', 'value' => OtpGuard::SENDS_PER_NUMBER.' an hour', 'on' => true],
            ['label' => 'OTP texts per IP address', 'value' => OtpGuard::SENDS_PER_IP.' in 10 minutes', 'on' => true],
            ['label' => 'Wrong OTP codes before a number is locked', 'value' => OtpGuard::WRONG_PER_NUMBER.', locked 15 minutes', 'on' => true],
            ['label' => 'App API limit', 'value' => '240 a minute signed in, 300 per IP signed out', 'on' => true],
            ['label' => 'Website limit', 'value' => '300 a minute signed in, 600 per IP signed out', 'on' => true],
            ['label' => 'Upload check (fake images, hidden scripts, risky PDFs)', 'value' => 'Photos, logos, resumes, KYC documents', 'on' => true],
            ['label' => 'Antivirus scan (ClamAV)', 'value' => $clamav ? 'On' : 'Off: set CLAMAV_HOST to switch it on', 'on' => $clamav],
            ['label' => 'Browser security headers', 'value' => 'Frame, content-type, referrer, HSTS', 'on' => true],
        ];
    }

    /**
     * @param  Collection<int, mixed>  $ids
     * @return Collection<int, array{id: int, name: string, phone: ?string, role: string}>
     */
    private function users(Collection $ids): Collection
    {
        return User::whereIn('id', $ids->filter()->unique()->values())
            ->get(['id', 'name', 'phone', 'role'])
            ->mapWithKeys(fn (User $user) => [$user->id => [
                'id' => $user->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'role' => $user->role->value,
            ]]);
    }

    private function iso(?string $at): ?string
    {
        return $at ? Carbon::parse($at, 'UTC')->toIso8601String() : null;
    }
}
