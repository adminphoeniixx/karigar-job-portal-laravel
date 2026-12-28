<?php

namespace App\Services\Screening;

use App\Enums\ScreeningCallStatus;
use App\Models\InterviewReminderCall;
use App\Models\ScreeningCall;
use App\Models\Setting;
use App\Models\VerificationCall;
use Carbon\CarbonImmutable;

/**
 * Whether the AI has a voice. On 28 Dec 2026 the voice company's credit ran
 * out and the calls went on: people picked up to silence. The agent now tries
 * the voice before it dials, and reports "voice_down: ..." instead of ringing.
 *
 * From then on no AI call of any kind goes out ({@see CallLine::busy()}), and
 * the one that found it stays booked, its try unspent. Every HOLD_MINUTES one
 * call is let through: the agent tries the voice again, still before dialling,
 * so nobody is rung until it works. The first call that rings ends the hold.
 */
class VoiceHealth
{
    public const KEY = 'ai_voice_down';

    public const HOLD_MINUTES = 10;

    private const PREFIX = 'voice_down';

    /** Whether calls are held right now. */
    public static function held(): bool
    {
        $down = self::down();

        return $down !== null && $down['until']->isFuture();
    }

    /**
     * What is wrong, for the admin; null while the voice works.
     *
     * @return array{since: CarbonImmutable, until: CarbonImmutable, no_credit: bool, reason: string}|null
     */
    public static function down(): ?array
    {
        $down = json_decode((string) Setting::get(self::KEY), true);

        if (! is_array($down) || ! isset($down['since'], $down['until'])) {
            return null;
        }

        $reason = (string) ($down['reason'] ?? '');

        return [
            'since' => CarbonImmutable::parse($down['since']),
            'until' => CarbonImmutable::parse($down['until']),
            'no_credit' => preg_match('/\b402\b|credit|quota|payment/i', $reason) === 1,
            'reason' => $reason,
        ];
    }

    /**
     * Read the agent's report for the voice. True when the call was never
     * dialled for want of one: it is booked again here, and nothing else of
     * the report is to be applied.
     */
    public static function note(ScreeningCall|VerificationCall|InterviewReminderCall $call, ScreeningResult $result): bool
    {
        if (! str_starts_with((string) $result->failureReason, self::PREFIX)) {
            // Their phone rang, so the voice was tried and worked. A call that
            // failed says nothing about it either way.
            if ($result->status !== ScreeningCallStatus::Failed && self::down() !== null) {
                Setting::set(self::KEY, null);
            }

            return false;
        }

        if ($call->status->isFinished() || $call->status === ScreeningCallStatus::Scheduled) {
            return true;
        }

        $until = CarbonImmutable::now()->addMinutes(self::HOLD_MINUTES);

        Setting::set(self::KEY, json_encode([
            'since' => (self::down()['since'] ?? CarbonImmutable::now())->toIso8601String(),
            'until' => $until->toIso8601String(),
            'reason' => trim(substr((string) $result->failureReason, strlen(self::PREFIX)), ' :'),
        ]));

        $call->update([
            'status' => ScreeningCallStatus::Scheduled,
            'scheduled_at' => CallPreferences::defaults()->nextCallableTime($until)->setTimezone(config('app.timezone')),
            'provider_call_id' => null,
            'started_at' => null,
        ]);

        return true;
    }
}
