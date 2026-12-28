<?php

namespace App\Services\Screening;

use App\Enums\ScreeningCallStatus;
use App\Models\InterviewReminderCall;
use App\Models\ScreeningCall;
use App\Models\VerificationCall;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * The one phone number every AI call goes out from: screening calls, KYC
 * calls and interview reminders. It carries one call at a time (27 Dec 2026):
 * the next is dialled only once the one before it is over. A call that finds
 * the line busy stays booked, and its own minute-by-minute sweep dials it.
 */
class CallLine
{
    /**
     * A call still "on the line" after this has lost its report (the agent
     * hangs up after five minutes) and no longer holds up the next one.
     */
    private const STALE_MINUTES = 10;

    private const ON_THE_LINE = [ScreeningCallStatus::Queued, ScreeningCallStatus::Dialing, ScreeningCallStatus::InProgress];

    /** Whether the next call has to wait: somebody is on the line, or the AI has no voice. */
    public static function busy(): bool
    {
        return VoiceHealth::held() || collect(self::queries())->contains(fn (Builder $calls) => $calls->exists());
    }

    /**
     * Whether it is outside calling hours. A booked call is always given a time
     * inside them, but one that had to wait can come up after closing.
     */
    public static function closed(): bool
    {
        return CallPreferences::defaults()->nextCallableTime(CarbonImmutable::now())->isFuture();
    }

    /**
     * Take the line for one call: $take must save the call as queued, and is
     * run only when the line is free. Three sweeps start on the same second
     * and employers press "Call now" any time, so the check and the save
     * happen under one lock. False when the line is busy.
     */
    public static function take(Closure $take): bool
    {
        return (bool) Cache::lock('ai-call-line', 30)->block(10, function () use ($take): bool {
            if (self::busy()) {
                return false;
            }

            $take();

            return true;
        });
    }

    /**
     * Calls whose result never came: still on the line past the longest one
     * can run (the voice server stopped, or its report reached nobody). Each
     * service closes its own; left open, that person could never be rung again.
     *
     * @template TCall of ScreeningCall|VerificationCall|InterviewReminderCall
     *
     * @param  class-string<TCall>  $model
     * @return Collection<int, TCall>
     */
    public static function lost(string $model): Collection
    {
        return $model::query()
            ->whereIn('status', self::ON_THE_LINE)
            ->where('updated_at', '<', now()->subMinutes(self::STALE_MINUTES))
            ->get();
    }

    /**
     * When the calls now on the line were dialled.
     *
     * @return Collection<int, mixed>
     */
    public static function startedTimes(): Collection
    {
        return collect(self::queries())->flatMap(fn (Builder $calls) => $calls->pluck('started_at'))->filter()->values();
    }

    /**
     * Whether an employer's call or an interview reminder is due and waiting.
     * Those go before the KYC calls, which can wait. One that has been stuck
     * for an hour is not waited for.
     */
    public static function employerCallWaiting(): bool
    {
        return collect([ScreeningCall::class, InterviewReminderCall::class])->contains(fn (string $model) => $model::query()
            ->where('status', ScreeningCallStatus::Scheduled)
            ->whereBetween('scheduled_at', [now()->subHour(), now()])
            ->exists());
    }

    /** @return list<Builder<ScreeningCall|VerificationCall|InterviewReminderCall>> */
    private static function queries(): array
    {
        return array_map(fn (string $model) => $model::query()
            ->whereIn('status', self::ON_THE_LINE)
            ->where('updated_at', '>=', now()->subMinutes(self::STALE_MINUTES)), [ScreeningCall::class, VerificationCall::class, InterviewReminderCall::class]);
    }
}
