<?php

namespace App\Services\Verification;

use App\Enums\KycStatus;
use App\Enums\ScreeningCallStatus;
use App\Enums\UserRole;
use App\Jobs\AnalyseVerificationCall;
use App\Models\Setting;
use App\Models\User;
use App\Models\VerificationCall;
use App\Services\Screening\CallLine;
use App\Services\Screening\CallPreferences;
use App\Services\Screening\ScreeningResult;
use App\Services\Screening\ScreeningService;
use App\Services\Screening\VoiceAgent;
use App\Support\Verification;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * AI calls that explain KYC to karigars and employers who have not done it.
 *
 * Who: an account whose KYC was never sent (not_started) or was turned down
 * (rejected). Nobody waiting on a review is rung, since there is nothing for
 * them to do, and nobody verification is switched off for.
 *
 * When: the admin's button, any time (held to calling hours), or the sweep,
 * once the admin switch is on, for accounts that signed up after it was
 * switched on and are still not verified. The sweep's timing is the admin's
 * choice (see plannedAt()): straight away, after a delay, or at a set time
 * the next day. Accounts older than the switch are rung by hand, unless the
 * admin has also switched them on (INCLUDE_OLDER_KEY, 27 Dec 2026): then they
 * are booked too, after the new sign-ups. A karigar who switched "Available for
 * work" off is not rung by the sweep either, until they switch it back on.
 *
 * One at a time (27 Dec 2026): a KYC call is dialled only when no other AI
 * call of any kind is on the line ({@see CallLine}), and booked calls are kept GAP_MINUTES apart, so a
 * night's sign-ups do not all ring at 10:00 sharp.
 *
 * It uses the screening calls' phone line, agent and webhook; nothing is
 * charged to anyone's AI credits.
 */
class VerificationCalls
{
    public const ENABLED_KEY = 'ai_verification_call_enabled';

    /** When the switch last went on: only accounts made after it are called by the sweep. */
    public const SINCE_KEY = 'ai_verification_call_enabled_since';

    /** Also ring the accounts that signed up before the switch went on. */
    public const INCLUDE_OLDER_KEY = 'ai_verification_call_include_older';

    /** When the first call goes out: 'instant', 'delay' (a while after the anchor) or 'next_day' (a set time). */
    public const TIMING_KEY = 'ai_verification_call_timing';

    public const DELAY_KEY = 'ai_verification_call_delay_minutes';

    public const NEXT_DAY_KEY = 'ai_verification_call_next_day_at';

    public const ATTEMPTS_KEY = 'ai_verification_call_attempts';

    public const RETRY_KEY = 'ai_verification_call_retry_minutes';

    /** Why the system skipped a call: the karigar is not available for work. */
    private const UNAVAILABLE = 'worker_unavailable';

    /** Between two booked calls: the longest a call runs (the agent hangs up after 5 minutes). */
    public const GAP_MINUTES = 5;

    public const TIMINGS = ['instant', 'delay', 'next_day'];

    /**
     * The admin's timing and retry rules (26 Dec 2026). Out-of-range or missing
     * values fall back to the defaults, so a bad saved value never breaks a sweep.
     *
     * @return array{timing: string, delay_minutes: int, next_day_at: string, attempts: int, retry_minutes: int}
     */
    public static function settings(): array
    {
        $timing = Setting::get(self::TIMING_KEY);
        $nextDay = (string) Setting::get(self::NEXT_DAY_KEY);

        return [
            'timing' => in_array($timing, self::TIMINGS, true) ? $timing : 'delay',
            'delay_minutes' => min(max(Setting::int(self::DELAY_KEY, 1440), 0), 10080),
            'next_day_at' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $nextDay) === 1 ? $nextDay : '10:00',
            'attempts' => min(max(Setting::int(self::ATTEMPTS_KEY, (int) config('screening.max_attempts', 3)), 1), 5),
            'retry_minutes' => min(max(Setting::int(self::RETRY_KEY, (int) config('screening.retry_after_minutes', 90)), 15), 1440),
        ];
    }

    /**
     * @param  array{timing: string, delay_minutes: int, next_day_at: string, attempts: int, retry_minutes: int}  $settings
     */
    public static function saveSettings(array $settings): void
    {
        Setting::set(self::TIMING_KEY, $settings['timing']);
        Setting::set(self::DELAY_KEY, (string) $settings['delay_minutes']);
        Setting::set(self::NEXT_DAY_KEY, $settings['next_day_at']);
        Setting::set(self::ATTEMPTS_KEY, (string) $settings['attempts']);
        Setting::set(self::RETRY_KEY, (string) $settings['retry_minutes']);
    }

    public function __construct(
        private readonly VoiceAgent $agent,
        private readonly ScreeningService $screening,
    ) {}

    public static function autoEnabled(): bool
    {
        return Setting::bool(self::ENABLED_KEY, false);
    }

    /**
     * Turn the automatic calls on or off. Turning them on starts the clock:
     * accounts that signed up before this moment are never rung by the sweep.
     */
    public static function setAutoEnabled(bool $on): void
    {
        if ($on && ! self::autoEnabled()) {
            Setting::set(self::SINCE_KEY, now()->toIso8601String());
        }

        Setting::set(self::ENABLED_KEY, $on ? '1' : '0');
    }

    public static function includesOlder(): bool
    {
        return Setting::bool(self::INCLUDE_OLDER_KEY, false);
    }

    public static function since(): ?CarbonImmutable
    {
        $since = Setting::get(self::SINCE_KEY);

        return filled($since) ? CarbonImmutable::parse($since) : null;
    }

    /**
     * When the calls go, in plain words, for the admin pages. The text reads
     * on from "The call goes".
     *
     * @return array{on: bool, when: string, text: string}
     */
    public static function rule(): array
    {
        $settings = self::settings();
        [$start, $end] = CallPreferences::defaults()->window();

        $when = match ($settings['timing']) {
            'instant' => 'right after sign-up',
            'next_day' => 'the day after sign-up at '.self::clock($settings['next_day_at']),
            default => $settings['delay_minutes'] === 0 ? 'right after sign-up' : self::span($settings['delay_minutes']).' after sign-up',
        };

        $text = "The call goes {$when}, between ".self::clock($start).' and '.self::clock($end).'. ';
        $text .= $settings['attempts'] === 1
            ? 'It is tried once.'
            : 'If nobody picks up, it goes again after '.self::span($settings['retry_minutes']).", up to {$settings['attempts']} tries in all.";
        $text .= ' Calls go one at a time, at least '.self::GAP_MINUTES.' minutes apart.';
        $text .= ' After a rejected KYC the same time is counted from the rejection.';

        return ['on' => self::autoEnabled(), 'when' => $when, 'text' => $text];
    }

    /** "14:30" as "2:30 PM". */
    private static function clock(string $time): string
    {
        return CarbonImmutable::createFromFormat('H:i', $time)->format('g:i A');
    }

    /** Minutes as the largest whole unit: "2 days", "1 hour", "90 minutes". */
    private static function span(int $minutes): string
    {
        [$count, $unit] = match (true) {
            $minutes % 1440 === 0 => [intdiv($minutes, 1440), 'day'],
            $minutes % 60 === 0 => [intdiv($minutes, 60), 'hour'],
            default => [$minutes, 'minute'],
        };

        return $count.' '.$unit.($count === 1 ? '' : 's');
    }

    /**
     * The next KYC call to this account, for the admin to read: when it goes,
     * or why none is coming. Mirrors {@see dueForAutoCall()} for one account.
     *
     * Reads kyc, workerProfile, teamMembership and latestVerificationCall, so
     * a list should load them first.
     *
     * @return array{state: string, at: ?CarbonImmutable, label: string}
     */
    public function nextCallFor(User $user): array
    {
        $last = $user->latestVerificationCall;
        $since = self::since();

        $state = match (true) {
            self::stateFor($user) === null => 'not_needed',
            // A call an admin booked by hand still goes.
            $user->isUnavailableWorker() && ! ($last?->source === 'admin' && ! $last->status->isFinished()) => 'unavailable',
            $last?->status === ScreeningCallStatus::Scheduled => 'booked',
            $last !== null && ! $last->status->isFinished() => 'ringing',
            (bool) $user->workerProfile?->screening_calls_opted_out => 'opted_out',
            $this->phoneFor($user) === null => 'no_phone',
            ! self::autoEnabled() => 'off',
            ! $this->agent->configured() => 'not_configured',
            $since === null || ($user->created_at < $since && ! self::includesOlder()) => 'by_hand',
            $last !== null && $this->rungSinceAnchor($user, $last) => 'done',
            default => 'planned',
        };

        $at = match ($state) {
            'booked' => $last->scheduled_at?->toImmutable(),
            'planned' => $this->screening->nextCallableTime($this->plannedAt($user)->max(CarbonImmutable::now())),
            default => null,
        };

        $time = $at?->setTimezone(config('app.display_timezone'))->format('d M Y, h:i A');

        return ['state' => $state, 'at' => $at, 'label' => match ($state) {
            'booked' => __('Call booked for :time', ['time' => $time]),
            'planned' => __('Call goes on :time', ['time' => $time]),
            'ringing' => __('On the line now'),
            'unavailable' => __('No automatic call: this karigar is not available for work'),
            'opted_out' => __('No call: this karigar turned AI calls off'),
            'no_phone' => __('No call: no phone number'),
            'off' => __('No call: automatic calls are off'),
            'not_configured' => __('No call: no voice provider is set up'),
            'by_hand' => __('No automatic call: signed up before calls were turned on'),
            'done' => $last->status === ScreeningCallStatus::Cancelled
                ? __('The booked call was cancelled, no more calls planned')
                : __('Already called, no more calls planned'),
            default => match ($user->kyc?->status) {
                KycStatus::Verified => __('No call needed: KYC is verified'),
                KycStatus::Pending => __('No call needed: KYC is sent'),
                default => __('No call: KYC is switched off for this account'),
            },
        }];
    }

    /** Whether the sweep has nothing left to do: rung since sign-up, or since the rejection. */
    private function rungSinceAnchor(User $user, VerificationCall $last): bool
    {
        // Skipped while they were not available, before it ever rang: still to do.
        if ($last->failure_reason === self::UNAVAILABLE && $last->attempt === 1) {
            return false;
        }

        if ($user->kyc?->status !== KycStatus::Rejected) {
            return true;
        }

        return $user->kyc->reviewed_at !== null && $last->created_at >= $user->kyc->reviewed_at;
    }

    /**
     * What a call would explain to this account: not_started, rejected, or
     * null when there is nothing to explain.
     */
    public static function stateFor(User $user): ?string
    {
        if (! in_array($user->role, [UserRole::Worker, UserRole::Employer], true) || ! Verification::enabledFor($user)) {
            return null;
        }

        // Only the owner of an employer account can verify the business.
        if ($user->isEmployer() && $user->teamRole() !== 'owner') {
            return null;
        }

        return match ($user->kyc?->status) {
            null => VerificationCall::STATE_NOT_STARTED,
            KycStatus::Rejected => VerificationCall::STATE_REJECTED,
            default => null,
        };
    }

    /**
     * Why this account cannot be rung right now, or null when it can.
     */
    public function blocker(User $user, ?VerificationCall $ignore = null): ?string
    {
        return match (true) {
            ! $this->agent->configured() => 'not_configured',
            self::stateFor($user) === null => 'nothing_to_explain',
            $this->phoneFor($user) === null => 'no_phone',
            (bool) $user->workerProfile?->screening_calls_opted_out => 'opted_out',
            $user->verificationCalls()
                ->when($ignore, fn (Builder $q) => $q->whereKeyNot($ignore->id))
                ->whereIn('status', [ScreeningCallStatus::Scheduled, ScreeningCallStatus::Queued, ScreeningCallStatus::Dialing, ScreeningCallStatus::InProgress])
                ->exists() => 'already_calling',
            default => null,
        };
    }

    public static function blockerLabel(string $blocker): string
    {
        return match ($blocker) {
            'not_configured' => 'No voice provider is set up, so nothing can be dialled.',
            'nothing_to_explain' => 'This account is verified, waiting for review, or verification is off for it.',
            'no_phone' => 'This account has no phone number that can be dialled.',
            'opted_out' => 'This karigar has turned AI calls off.',
            'already_calling' => 'A call to this account is already booked or on the line.',
            default => 'This account cannot be called right now.',
        };
    }

    /**
     * Book a call for the next free slot inside calling hours, and ring at once
     * if that is now. An admin's "Call now" does not queue behind the booked
     * calls: it goes at once, or next if somebody is on the line.
     */
    public function call(User $user, string $source = 'admin', ?User $by = null, int $attempt = 1, ?CarbonImmutable $at = null): ?VerificationCall
    {
        if ($this->blocker($user) !== null || ($source !== 'admin' && $user->isUnavailableWorker())) {
            return null;
        }

        // Back in the app's timezone before saving: Eloquent writes the wall
        // clock as given, so an IST time saved as-is lands 5½ hours late.
        // A planned time already gone (an older account) means now.
        $now = CarbonImmutable::now();
        $when = $this->screening->nextCallableTime($at?->max($now) ?? $now);

        if ($source !== 'admin' || $when->isFuture()) {
            $when = $this->freeSlot($when);
        }

        $when = $when->setTimezone(config('app.timezone'));

        $call = VerificationCall::create([
            'user_id' => $user->id,
            'kyc_state' => self::stateFor($user),
            'source' => $source,
            'requested_by' => $by?->id,
            'provider' => $this->agent->name(),
            'status' => ScreeningCallStatus::Scheduled,
            'attempt' => $attempt,
            'scheduled_at' => $when,
        ]);

        return $when->isFuture() ? $call : $this->place($call);
    }

    /**
     * The first moment from $from on, inside calling hours, that is
     * GAP_MINUTES clear of every booked call and of the one on the line.
     */
    private function freeSlot(CarbonImmutable $from): CarbonImmutable
    {
        $gap = self::GAP_MINUTES * 60;
        $taken = VerificationCall::where('status', ScreeningCallStatus::Scheduled)->pluck('scheduled_at')
            ->concat(CallLine::startedTimes())
            ->filter()
            ->map(fn ($time) => $time->getTimestamp())
            ->sort();
        $slot = $from;

        do {
            $start = $slot->getTimestamp();
            $free = $taken->reduce(fn (int $at, int $busy) => abs($at - $busy) < $gap ? $busy + $gap : $at, $start);
            // Past closing time this is the next morning, to be checked again.
            $slot = $this->screening->nextCallableTime($slot->addSeconds($free - $start));
        } while ($slot->getTimestamp() !== $start);

        return $slot;
    }

    /**
     * Move booked calls that sit on top of each other apart, in their order:
     * the ones booked before calls were spaced out all had the same 10:00.
     */
    private function spreadBooked(): void
    {
        $previous = null;

        VerificationCall::where('status', ScreeningCallStatus::Scheduled)
            ->where('scheduled_at', '>', now())
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->get()
            ->each(function (VerificationCall $call) use (&$previous): void {
                $at = $call->scheduled_at->toImmutable();
                $earliest = $previous?->addMinutes(self::GAP_MINUTES);

                if ($earliest !== null && $at->lt($earliest)) {
                    $at = $this->screening->nextCallableTime($earliest)->setTimezone(config('app.timezone'));
                    $call->update(['scheduled_at' => $at]);
                }

                $previous = $at;
            });
    }

    /**
     * Dial a booked call. Checked again first: the account may have verified,
     * or sent its KYC, since the call was booked. With the line busy it stays
     * booked for the next sweep.
     */
    public function place(VerificationCall $call): VerificationCall
    {
        $user = User::with('kyc', 'workerProfile', 'employerProfile', 'teamMembership')->find($call->user_id);
        $blocker = $user === null ? 'account_gone' : ($this->blocker($user, $call)
            ?? ($call->source !== 'admin' && $user->isUnavailableWorker() ? self::UNAVAILABLE : null));

        if ($blocker !== null) {
            $call->update(['status' => ScreeningCallStatus::Cancelled, 'failure_reason' => $blocker, 'ended_at' => now()]);

            return $call;
        }

        $state = (string) self::stateFor($user);
        $script = VerificationCallScript::for($user, $state);

        $taken = CallLine::take(fn () => $call->update([
            'kyc_state' => $state,
            'status' => ScreeningCallStatus::Queued,
            'provider' => $this->agent->name(),
            'language' => $script->language,
        ]));

        if (! $taken) {
            return $call;
        }

        try {
            $providerCallId = $this->agent->placeScript(
                'kyc-'.$call->id,
                $script,
                VerificationCallScript::extractionSchema(),
                (string) $this->phoneFor($user),
            );
        } catch (Throwable $e) {
            Log::error('Verification call could not be placed: '.$e->getMessage(), ['verification_call_id' => $call->id]);

            $call->update(['status' => ScreeningCallStatus::Failed, 'failure_reason' => 'dial_failed', 'ended_at' => now()]);
            // The voice server was down, their phone never rang: not their last chance.
            $this->tryAgain($call);

            return $call;
        }

        $call->update([
            'provider_call_id' => $providerCallId,
            'status' => ScreeningCallStatus::Dialing,
            'started_at' => now(),
        ]);

        return $call;
    }

    /**
     * Record the agent's report. A missed or busy call, and one put off by the
     * person, is tried again later, up to the admin's number of tries.
     *
     * @param  array<string, mixed>  $payload
     */
    public function apply(VerificationCall $call, ScreeningResult $result, array $payload): VerificationCall
    {
        // A late duplicate must not reopen a finished call.
        if ($call->status->isFinished()) {
            return $call;
        }

        $outcome = (string) ($payload['outcome'] ?? '');

        $call->update([
            'status' => $result->status,
            'outcome' => in_array($outcome, VerificationCall::OUTCOMES, true) ? $outcome : null,
            'summary' => $result->summary,
            'transcript' => $result->transcript,
            'duration_seconds' => $result->durationSeconds,
            'failure_reason' => $result->failureReason,
            'response' => CallAnalysis::fromOutcome($outcome),
            'ended_at' => now(),
        ]);

        if ($result->status === ScreeningCallStatus::Completed && filled($result->transcript)) {
            // The result is saved; a queue that is down must not lose it.
            rescue(fn () => AnalyseVerificationCall::dispatch($call->id));
        }

        // Told "I will call you later", they are called later. So is whoever
        // was never talked to: silence, a voicemail, a call that broke off.
        if ($result->status->isRetryable() || in_array($call->outcome, VerificationCall::NOT_REACHED, true)) {
            $this->tryAgain($call);
        }

        return $call;
    }

    /** Book the next try, up to the admin's number of tries. */
    private function tryAgain(VerificationCall $call): void
    {
        $settings = self::settings();
        $user = $call->attempt < $settings['attempts'] ? User::find($call->user_id) : null;

        if ($user !== null) {
            $this->call(
                $user,
                'retry',
                attempt: $call->attempt + 1,
                at: now()->addMinutes($settings['retry_minutes'])->toImmutable(),
            );
        }
    }

    /** Close the calls whose result never came. One they had picked up is not rung again. */
    private function closeLost(): void
    {
        foreach (CallLine::lost(VerificationCall::class) as $call) {
            $answered = $call->status === ScreeningCallStatus::InProgress;
            $call->update(['status' => ScreeningCallStatus::Failed, 'failure_reason' => 'no_report', 'ended_at' => now()]);

            if (! $answered) {
                $this->tryAgain($call);
            }
        }
    }

    /**
     * When the first call to this account should go, from the admin's timing:
     * straight away, a while after sign-up (or after a rejection), or at a set
     * time the next day. Calling hours still apply on top (call() moves it).
     */
    public function plannedAt(User $user): CarbonImmutable
    {
        $settings = self::settings();

        return match ($settings['timing']) {
            'delay' => $this->anchorFor($user)->addMinutes($settings['delay_minutes']),
            'next_day' => $this->nextDayAt($this->anchorFor($user), $settings['next_day_at']),
            default => CarbonImmutable::now(),
        };
    }

    /**
     * Accounts the sweep should book now: signed up after the switch went on,
     * and either never sent KYC and never rung, or turned down and not rung since
     * the rejection. Booked once; the call then waits at its planned time.
     *
     * @return Collection<int, User>
     */
    public function dueForAutoCall(int $limit = 50): Collection
    {
        $since = self::since();

        if (! self::autoEnabled() || $since === null) {
            return collect();
        }

        return User::query()
            ->with('kyc', 'workerProfile', 'employerProfile', 'teamMembership')
            ->whereIn('role', [UserRole::Worker->value, UserRole::Employer->value])
            ->unless(self::includesOlder(), fn (Builder $q) => $q->where('created_at', '>=', $since))
            ->whereDoesntHave('workerProfile', fn (Builder $p) => $p->where('available', false))
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q
                    ->whereDoesntHave('kyc')
                    ->whereDoesntHave('verificationCalls', fn (Builder $c) => $this->exceptSkipped($c)))
                ->orWhereHas('kyc', fn (Builder $k) => $k
                    ->where('status', KycStatus::Rejected->value)
                    ->whereNotExists(fn ($calls) => $calls
                        ->selectRaw('1')
                        ->from('verification_calls')
                        ->whereColumn('verification_calls.user_id', 'kyc_documents.user_id')
                        ->whereColumn('verification_calls.created_at', '>=', 'kyc_documents.reviewed_at')
                        ->tap(fn ($c) => $this->exceptSkipped($c)))))
            // New sign-ups first; the older ones fill the slots after them.
            ->orderByRaw('case when created_at >= ? then 0 else 1 end', [$since])
            ->orderBy('created_at')
            ->limit($limit)
            ->get()
            ->filter(fn (User $user) => $this->blocker($user) === null)
            ->values();
    }

    /**
     * Leave out calls dropped before they rang because the karigar was not
     * available, so the account is booked again once they are.
     */
    private function exceptSkipped(Builder|QueryBuilder $calls): void
    {
        $calls->where(fn ($q) => $q
            ->whereNull('verification_calls.failure_reason')
            ->orWhere('verification_calls.failure_reason', '!=', self::UNAVAILABLE)
            ->orWhere('verification_calls.attempt', '>', 1));
    }

    /** Drop the system's booked calls to karigars who have since switched work off. */
    private function dropUnavailable(): void
    {
        VerificationCall::where('status', ScreeningCallStatus::Scheduled)
            ->where('source', '!=', 'admin')
            ->whereHas('user.workerProfile', fn (Builder $p) => $p->where('available', false))
            ->update(['status' => ScreeningCallStatus::Cancelled, 'failure_reason' => self::UNAVAILABLE, 'ended_at' => now()]);
    }

    /**
     * Book the sweep's calls at their planned times, then dial the next booked
     * call whose time has come, if the line is free. What the scheduler runs
     * every minute, so a waiting call goes soon after the one before it ends.
     *
     * @return array{booked: int, placed: int}
     */
    public function run(): array
    {
        $this->closeLost();
        $this->dropUnavailable();
        $this->spreadBooked();

        $booked = $this->dueForAutoCall()
            ->map(fn (User $user) => $this->call($user, 'auto', at: $this->plannedAt($user)))
            ->filter()
            ->count();

        $due = VerificationCall::where('status', ScreeningCallStatus::Scheduled)
            ->where('scheduled_at', '<=', now())
            ->orderByRaw("case when source = 'admin' then 0 else 1 end")
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->limit(50)
            ->get();
        $placed = 0;

        foreach ($due as $call) {
            if ($placed > 0 || CallLine::closed() || CallLine::busy() || CallLine::employerCallWaiting()) {
                break;
            }

            // One dropped without ringing (verified meanwhile) makes way for the next.
            if (! in_array($this->place($call)->status, [ScreeningCallStatus::Cancelled, ScreeningCallStatus::Scheduled], true)) {
                $placed++;
            }
        }

        return ['booked' => $booked, 'placed' => $placed];
    }

    /**
     * Drop a booked call that has not rung yet. A call already on its way cannot
     * be stopped here, so this returns false for it.
     */
    public function cancel(VerificationCall $call): bool
    {
        if ($call->status !== ScreeningCallStatus::Scheduled) {
            return false;
        }

        $call->update([
            'status' => ScreeningCallStatus::Cancelled,
            'failure_reason' => 'cancelled_by_admin',
            'ended_at' => now(),
        ]);

        return true;
    }

    /** When the sign-up (or the latest rejection) starts the clock. */
    private function anchorFor(User $user): CarbonImmutable
    {
        $kyc = $user->kyc;

        if ($kyc?->status === KycStatus::Rejected) {
            return CarbonImmutable::parse($kyc->reviewed_at ?? $kyc->updated_at ?? $user->created_at);
        }

        return CarbonImmutable::parse($user->created_at);
    }

    /** The given clock time on the day after the anchor, in the display timezone. */
    private function nextDayAt(CarbonImmutable $anchor, string $time): CarbonImmutable
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));

        return $anchor->setTimezone(config('app.display_timezone'))->addDay()->setTime($hour, $minute);
    }

    /**
     * The karigar's profile phone, else the login phone, in E.164.
     */
    private function phoneFor(User $user): ?string
    {
        return ScreeningService::toE164($user->workerProfile?->phone ?: $user->phone);
    }
}
