<?php

namespace App\Http\Controllers\Admin;

use App\Enums\KycStatus;
use App\Enums\ScreeningCallStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\User;
use App\Models\VerificationCall;
use App\Services\Screening\CallLine;
use App\Services\Screening\CallPreferences;
use App\Services\Screening\CallRecordings;
use App\Services\Screening\VoiceAgent;
use App\Services\Screening\VoiceHealth;
use App\Services\Verification\CallAnalysis;
use App\Services\Verification\VerificationCalls;
use App\Support\AdminList;
use App\Support\AdminSearch;
use App\Support\DayRange;
use App\Support\EmployerSetup;
use App\Support\Verification;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Admin → AI Verification Calls: who still has KYC to do, when the AI rings them
 * (the timing rule), the results so far, and a button to ring someone now.
 */
class VerificationCallController extends Controller
{
    /** The buckets the calls tab can be filtered to. */
    private const BUCKETS = [
        'booked' => [ScreeningCallStatus::Scheduled],
        'ringing' => [ScreeningCallStatus::Queued, ScreeningCallStatus::Dialing, ScreeningCallStatus::InProgress],
        'picked_up' => [ScreeningCallStatus::Completed],
        'not_picked' => [ScreeningCallStatus::NoAnswer, ScreeningCallStatus::Busy],
        'failed' => [ScreeningCallStatus::Failed, ScreeningCallStatus::Cancelled],
    ];

    public function index(Request $request, VoiceAgent $agent, VerificationCalls $verificationCalls, CallAnalysis $analysis): Response
    {
        $tab = in_array($request->query('tab'), ['calls', 'analysis'], true) ? $request->query('tab') : 'accounts';
        $role = in_array($request->query('role'), ['worker', 'employer'], true) ? $request->query('role') : null;
        $search = trim((string) $request->query('q'));
        $bucket = in_array($request->query('result'), [...array_keys(self::BUCKETS), ...CallAnalysis::RESPONSES], true) ? (string) $request->query('result') : null;
        $days = DayRange::fromRequest($request);
        $accounts = $tab === 'accounts' ? $this->accounts($verificationCalls, $role, $search, $days) : null;

        return Inertia::render('admin/VerificationCalls', [
            'tab' => $tab,
            'filterRole' => $role ?? 'all',
            'search' => $search,
            'result' => $bucket ?? 'all',
            'dates' => $days->toArray(),
            'accounts' => $accounts,
            // A search that found nobody to call: say who it did find and why
            // they are not on the list, so a known number never just vanishes.
            'notListed' => $accounts !== null && $search !== '' && $accounts->isEmpty() ? $this->notListed($search) : [],
            'calls' => $tab === 'calls' ? $this->calls($role, $search, $bucket, $days) : null,
            'analysis' => $tab === 'analysis' ? $analysis->summary() : null,
            'summary' => $this->summary(),
            'settings' => $this->settings(),
            'rule' => VerificationCalls::rule(),
            // The stub "works" but rings nobody: say so on the page.
            'dialling' => $agent->configured() && $agent->name() !== 'stub',
            'verificationEnabled' => Verification::enabled(),
        ]);
    }

    public function store(Request $request, User $user, VerificationCalls $calls): RedirectResponse
    {
        $call = $calls->call($user, 'admin', $request->user());

        if ($call === null) {
            return back()->with('toast', [
                'type' => 'error',
                'message' => VerificationCalls::blockerLabel((string) $calls->blocker($user)),
            ]);
        }

        if ($call->status === ScreeningCallStatus::Failed) {
            return back()->with('toast', ['type' => 'error', 'message' => __('The voice server did not answer, so :name was not rung. It is tried again later by itself.', ['name' => $user->name])]);
        }

        $message = $call->status === ScreeningCallStatus::Scheduled && ! $call->scheduled_at?->isFuture()
            ? __('Another AI call is on the line. :name is rung as soon as it ends.', ['name' => $user->name])
            : ($call->status === ScreeningCallStatus::Scheduled ? __('Outside calling hours: the call is booked for :time.', [
                'time' => $call->scheduled_at?->timezone(config('app.display_timezone'))->format('d M Y, h:i A'),
            ])
            : __('Calling :name now.', ['name' => $user->name]));

        return back()->with('toast', ['type' => 'success', 'message' => $message]);
    }

    /**
     * The automatic-call switch and its timing: when the first call goes out, the
     * wait before a retry, and how many tries in all.
     */
    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'include_older' => ['sometimes', 'boolean'],
            'timing' => ['required', Rule::in(VerificationCalls::TIMINGS)],
            'delay_minutes' => ['required_if:timing,delay', 'nullable', 'integer', 'min:0', 'max:10080'],
            'next_day_at' => ['required_if:timing,next_day', 'nullable', 'date_format:H:i'],
            'attempts' => ['required', 'integer', 'min:1', 'max:5'],
            'retry_minutes' => ['required', 'integer', 'min:15', 'max:1440'],
        ]);

        VerificationCalls::saveSettings([
            'timing' => $data['timing'],
            'delay_minutes' => (int) ($data['delay_minutes'] ?? 0),
            'next_day_at' => $data['next_day_at'] ?? '10:00',
            'attempts' => (int) $data['attempts'],
            'retry_minutes' => (int) $data['retry_minutes'],
        ]);

        VerificationCalls::setAutoEnabled((bool) $data['enabled']);

        if (array_key_exists('include_older', $data)) {
            Setting::set(VerificationCalls::INCLUDE_OLDER_KEY, $data['include_older'] ? '1' : '0');
        }

        return back()->with('toast', ['type' => 'success', 'message' => $data['enabled']
            ? (VerificationCalls::includesOlder()
                ? __('Saved. Automatic calls are on for new sign-ups and for everyone who signed up earlier.')
                : __('Saved. Automatic calls are on for new sign-ups.'))
            : __('Saved. Automatic calls are off, so nobody is rung by itself.')]);
    }

    public function cancel(VerificationCall $call, VerificationCalls $calls): RedirectResponse
    {
        if (! $calls->cancel($call)) {
            return back()->with('toast', [
                'type' => 'error',
                'message' => __('That call is already on its way, so it cannot be stopped from here.'),
            ]);
        }

        return back()->with('toast', ['type' => 'success', 'message' => __('The booked call was cancelled.')]);
    }

    /**
     * The live board above the lists (28 Dec 2026): who is on the line, who is
     * rung next and when, and every call of today. The page asks for it every
     * few seconds while it is open, so it reads calls and names, nothing more.
     */
    public function board(): JsonResponse
    {
        [$from, $to] = self::indianDay();
        $with = ['user:id,name,role', 'user.workerProfile:id,user_id,city', 'user.employerProfile:id,user_id,city,company_name'];
        $live = VerificationCall::with($with)->whereIn('status', self::BUCKETS['ringing'])->latest('id')->first();
        $booked = fn () => VerificationCall::where('status', ScreeningCallStatus::Scheduled);
        $today = VerificationCall::with('user:id,name')
            ->where('status', '!=', ScreeningCallStatus::Cancelled)
            ->whereBetween(DB::raw('coalesce(started_at, scheduled_at)'), [$from, $to])
            ->orderByRaw('coalesce(started_at, scheduled_at)')
            ->get(['id', 'user_id', 'status', 'response', 'duration_seconds', 'started_at', 'scheduled_at']);
        [$start, $end] = CallPreferences::defaults()->window();
        $voice = VoiceHealth::down();

        return response()->json([
            'now' => now()->toIso8601String(),
            'on' => VerificationCalls::autoEnabled(),
            'window' => ['start' => $start, 'end' => $end],
            'live' => $live ? $this->boardCall($live) : null,
            // Our one line can also be taken by an employer's screening call.
            'line_busy' => $live === null && $voice === null && CallLine::busy(),
            'voice_down' => $voice === null ? null : [
                'since' => $voice['since']->toIso8601String(),
                'no_credit' => $voice['no_credit'],
                'reason' => $voice['reason'],
            ],
            'next' => $booked()->with($with)
                // The order the sweep dials in.
                ->orderByRaw('case when scheduled_at <= ? and source = ? then 0 else 1 end', [now(), 'admin'])
                ->orderBy('scheduled_at')->orderBy('id')
                ->limit(5)->get()->map(fn (VerificationCall $call) => $this->boardCall($call)),
            'booked' => $booked()->count(),
            'today' => $today->map(fn (VerificationCall $call) => [
                'id' => $call->id,
                'user' => ['id' => $call->user_id, 'name' => $call->user?->name ?? 'Deleted account'],
                'at' => ($call->started_at ?? $call->scheduled_at)?->toIso8601String(),
                'result' => match ($call->status) {
                    ScreeningCallStatus::Scheduled => 'booked',
                    ScreeningCallStatus::Completed => $call->response ?? 'unclear',
                    ScreeningCallStatus::NoAnswer, ScreeningCallStatus::Busy => 'missed',
                    ScreeningCallStatus::Failed => 'failed',
                    default => 'live',
                },
                'seconds' => $call->duration_seconds,
            ]),
        ]);
    }

    /** @return array<string, mixed> */
    private function boardCall(VerificationCall $call): array
    {
        $user = $call->user;
        $employer = $user?->isEmployer() ?? false;

        return [
            'id' => $call->id,
            'user' => ['id' => $call->user_id, 'name' => ($employer ? $user->employerProfile?->company_name : null) ?: ($user?->name ?? 'Deleted account')],
            'name_missing' => EmployerSetup::isPlaceholderName($user?->name) && ! ($employer && $user->employerProfile?->company_name),
            'role' => $employer ? 'employer' : 'karigar',
            'city' => $employer ? $user->employerProfile?->city : $user?->workerProfile?->city,
            'attempt' => $call->attempt,
            'at' => ($call->started_at ?? $call->scheduled_at)?->toIso8601String(),
        ];
    }

    /**
     * Today in India, start and end, as the database keeps time.
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private static function indianDay(): array
    {
        $day = CarbonImmutable::now(config('app.display_timezone'))->startOfDay();

        return [$day->setTimezone(config('app.timezone')), $day->endOfDay()->setTimezone(config('app.timezone'))];
    }

    /** Every call to one account, for the popup on the Karigars and Employers lists. */
    public function history(User $user): JsonResponse
    {
        return response()->json(['calls' => $user->verificationCalls()
            ->with('requester:id,name')
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (VerificationCall $call) => $this->callRow($call, withUser: false))]);
    }

    /** The call's audio, for the player on the page. Admins only: no link that works outside the panel. */
    public function recording(VerificationCall $call, CallRecordings $recordings): BinaryFileResponse
    {
        $path = $recordings->localCopy($call);
        abort_if($path === null, 404);

        return response()->file($path, ['Content-Type' => 'audio/mpeg', 'Cache-Control' => 'private, no-store']);
    }

    /** Have the AI read the calls together and write what to improve. */
    public function report(CallAnalysis $analysis): RedirectResponse
    {
        try {
            $analysis->writeReport();
        } catch (Throwable $e) {
            report($e);

            return back()->with('toast', ['type' => 'error', 'message' => __('The AI report could not be written. Try again in a minute.')]);
        }

        return back()->with('toast', ['type' => 'success', 'message' => __('The AI report is ready.')]);
    }

    /**
     * What happened, in numbers: calls booked and rung, picked up, not picked up,
     * failed, and what the picked-up calls came to.
     *
     * @return array<string, mixed>
     */
    private function summary(): array
    {
        $byStatus = VerificationCall::query()
            ->selectRaw('status, count(*) as n')
            ->groupBy('status')
            ->pluck('n', 'status');

        $outcomes = VerificationCall::query()
            ->whereNotNull('outcome')
            ->selectRaw('outcome, count(*) as n')
            ->groupBy('outcome')
            ->pluck('n', 'outcome');

        $nextBooked = VerificationCall::query()
            ->where('status', ScreeningCallStatus::Scheduled)
            ->min('scheduled_at');

        return [
            // Calls made. The booked ones have their own number, first in the row.
            'calls' => VerificationCall::whereNotIn('status', VerificationCall::NOT_DIALLED)->count(),
            'people' => VerificationCall::whereNotIn('status', VerificationCall::NOT_DIALLED)->distinct()->count('user_id'),
            'today' => VerificationCall::whereNotIn('status', VerificationCall::NOT_DIALLED)
                ->where('started_at', '>=', self::indianDay()[0])
                ->count(),
            'booked' => (int) $byStatus->get(ScreeningCallStatus::Scheduled->value, 0),
            'next_booked_at' => $nextBooked === null ? null : CarbonImmutable::parse($nextBooked)->toIso8601String(),
            'ringing' => collect(self::BUCKETS['ringing'])->sum(fn (ScreeningCallStatus $s) => (int) $byStatus->get($s->value, 0)),
            'picked_up' => (int) $byStatus->get(ScreeningCallStatus::Completed->value, 0),
            'not_picked' => collect(self::BUCKETS['not_picked'])->sum(fn (ScreeningCallStatus $s) => (int) $byStatus->get($s->value, 0)),
            'failed' => collect(self::BUCKETS['failed'])->sum(fn (ScreeningCallStatus $s) => (int) $byStatus->get($s->value, 0)),
            'outcomes' => [
                'will_verify' => (int) $outcomes->get('will_verify', 0),
                'needs_help' => (int) $outcomes->get('needs_help', 0),
                'callback_later' => (int) $outcomes->get('callback_later', 0),
                'not_interested' => (int) $outcomes->get('not_interested', 0),
                'unclear' => (int) $outcomes->get('unclear', 0),
                'wrong_number' => (int) $outcomes->get('wrong_number', 0),
            ],
        ];
    }

    /**
     * The saved timing rule, and the hours calls go out in, for the page to show.
     *
     * @return array<string, mixed>
     */
    private function settings(): array
    {
        [$start, $end] = CallPreferences::defaults()->window();

        return [
            ...VerificationCalls::settings(),
            'enabled' => VerificationCalls::autoEnabled(),
            'include_older' => VerificationCalls::includesOlder(),
            'since' => VerificationCalls::since()?->toIso8601String(),
            'window' => ['start' => $start, 'end' => $end],
        ];
    }

    /**
     * Karigars and employers with KYC still to do: never sent, or turned down.
     * Staff accounts are left out, since only the owner verifies a business.
     */
    private function accounts(VerificationCalls $calls, ?string $role, string $search, DayRange $signedUp): mixed
    {
        return $signedUp->apply($this->accountsQuery($role, $search))
            ->with([
                'kyc:id,user_id,status,remarks,reviewed_at',
                'workerProfile:id,user_id,phone,available,screening_calls_opted_out',
                'teamMembership',
                'latestVerificationCall',
            ])
            ->withCount('verificationCalls')
            ->latest()
            ->paginate(AdminList::perPage())
            ->withQueryString()
            ->through(function (User $user) use ($calls) {
                $last = $user->latestVerificationCall;
                $next = $calls->nextCallFor($user);

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'phone' => $user->workerProfile?->phone ?: $user->phone,
                    'role' => $user->role->value,
                    'state' => $user->kyc?->status === KycStatus::Rejected ? 'rejected' : 'not_started',
                    'remarks' => $user->kyc?->remarks,
                    'opted_out' => (bool) $user->workerProfile?->screening_calls_opted_out,
                    'signed_up_at' => $user->created_at?->toIso8601String(),
                    'calls_count' => $user->verification_calls_count,
                    'last_call' => $last ? $this->callRow($last, withUser: false) : null,
                    'next_call' => ['state' => $next['state'], 'label' => $next['label']],
                ];
            });
    }

    /**
     * @return Builder<User>
     */
    private function accountsQuery(?string $role, string $search): Builder
    {
        $roles = match (true) {
            ! Verification::enabled() => [],
            ! Verification::forWorkers() => [UserRole::Employer->value],
            default => [UserRole::Worker->value, UserRole::Employer->value],
        };

        if ($role !== null) {
            $roles = array_values(array_intersect($roles, [$role]));
        }

        return User::query()
            ->whereIn('role', $roles === [] ? ['none'] : $roles)
            ->whereDoesntHave('teamMembership')
            ->where(fn (Builder $q) => $q
                ->whereDoesntHave('kyc')
                ->orWhereHas('kyc', fn (Builder $k) => $k->where('status', KycStatus::Rejected->value)))
            ->when($search !== '', fn (Builder $q) => AdminSearch::accounts($q, $search));
    }

    private function calls(?string $role, string $search, ?string $bucket, DayRange $days): mixed
    {
        // The day it rang; one still to ring counts on the day it is booked for.
        return $days->apply(VerificationCall::query(), DB::raw('COALESCE(started_at, scheduled_at, created_at)'))
            ->with('user:id,name,phone,role', 'requester:id,name')
            ->when($role, fn (Builder $q) => $q->whereHas('user', fn (Builder $u) => $u->where('role', $role)))
            ->when($search !== '', fn (Builder $q) => $q->whereHas('user', fn (Builder $u) => AdminSearch::accounts($u, $search)))
            ->when($bucket, fn (Builder $q) => isset(self::BUCKETS[$bucket])
                ? $q->whereIn('status', self::BUCKETS[$bucket])
                : $q->where('response', $bucket))
            // On the line first, then the calls made, newest first, then the
            // booked ones, next first. By booking time a night's hundred booked
            // calls hid every call made.
            ->orderByRaw("case when status in ('queued', 'dialing', 'in_progress') then 0 when status = 'scheduled' then 2 else 1 end")
            ->orderByRaw("case when status = 'scheduled' then scheduled_at end")
            ->orderByRaw('coalesce(started_at, ended_at, created_at) desc')
            ->orderByDesc('id')
            ->paginate(AdminList::perPage())
            ->withQueryString()
            ->through(fn (VerificationCall $call) => $this->callRow($call));
    }

    /**
     * Accounts the search matches that are not on the "need verification"
     * list, each with the reason.
     *
     * @return list<array{id: int, name: string, phone: ?string, role: string, reason: string}>
     */
    private function notListed(string $search): array
    {
        return User::query()
            ->with('kyc:id,user_id,status', 'workerProfile:id,user_id,phone', 'teamMembership')
            ->tap(fn (Builder $q) => AdminSearch::accounts($q, $search))
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'phone' => $user->workerProfile?->phone ?: $user->phone,
                'role' => $user->role->value,
                'reason' => match (true) {
                    ! in_array($user->role, [UserRole::Worker, UserRole::Employer], true) => 'Not a karigar or employer account.',
                    ! Verification::enabledFor($user) => 'KYC verification is switched off for this kind of account.',
                    $user->isEmployer() && $user->teamRole() !== 'owner' => 'Team member: only the account owner verifies the business.',
                    $user->kyc?->status === KycStatus::Verified => 'KYC already verified.',
                    $user->kyc?->status === KycStatus::Pending => 'KYC sent, waiting for review.',
                    default => 'Filtered out by the Karigars / Employers filter.',
                },
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function callRow(VerificationCall $call, bool $withUser = true): array
    {
        return [
            'id' => $call->id,
            'status' => $call->status->value,
            'outcome' => $call->outcome,
            'kyc_state' => $call->kyc_state,
            'source' => $call->source,
            'requested_by' => $call->requester?->name,
            'attempt' => $call->attempt,
            'language' => $call->language,
            'summary' => $call->summary,
            'transcript' => $call->transcript,
            'recording_url' => filled($call->recording_path) ? route('admin.verification-calls.recording', $call) : null,
            'response' => $call->response,
            'problems' => array_map(fn (string $key) => CallAnalysis::PROBLEMS[$key] ?? $key, $call->problems ?? []),
            'failure_reason' => $call->failure_reason,
            'duration_seconds' => $call->duration_seconds,
            'scheduled_at' => $call->scheduled_at?->toIso8601String(),
            'started_at' => $call->started_at?->toIso8601String(),
            'ended_at' => $call->ended_at?->toIso8601String(),
            'can_cancel' => $call->status === ScreeningCallStatus::Scheduled,
            'created_at' => $call->created_at?->toIso8601String(),
            'user' => $withUser && $call->user ? [
                'id' => $call->user->id,
                'name' => $call->user->name,
                'phone' => $call->user->phone,
                'role' => $call->user->role->value,
            ] : null,
        ];
    }
}
