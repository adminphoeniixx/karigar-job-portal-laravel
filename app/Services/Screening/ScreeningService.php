<?php

namespace App\Services\Screening;

use App\Enums\ApplicationStatus;
use App\Enums\ScreeningCallStatus;
use App\Enums\ScreeningOutcome;
use App\Jobs\PlaceScreeningCall;
use App\Models\JobApplication;
use App\Models\ScreeningCall;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\InterviewScheduledNotification;
use App\Notifications\ScreeningCallCompleted;
use App\Services\AiCredits;
use App\Support\ReferenceData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * The automated screening call, end to end.
 *
 * After the AI shortlists an applicant, the platform rings the worker on their
 * real phone from its own number and an agent asks two things: are you still
 * interested, and when could you come in. What comes back is a *proposal* —
 * the employer confirms it before anyone is committed, because the agent has
 * no idea what the employer's day looks like.
 *
 * The worker's number never leaves this class. The employer sees the outcome,
 * the summary and the slot; never the phone number.
 */
class ScreeningService
{
    /** Admin → Settings key: place a call automatically on auto-shortlist. */
    public const ENABLED_KEY = 'ai_screening_call_enabled';

    /** @var array<int, bool> account id => can pay for one more call */
    private array $canPay = [];

    /** @var array<int, bool> */
    private array $hiringPaused = [];

    public function __construct(private readonly VoiceAgent $agent) {}

    public function agent(): VoiceAgent
    {
        return $this->agent;
    }

    /**
     * Whether the admin has switched automatic screening calls on. Off by
     * default: an unwanted robocall to a real worker is not undoable.
     */
    public function autoEnabled(): bool
    {
        return Setting::bool(self::ENABLED_KEY, false);
    }

    /**
     * Why this application cannot be called right now, or null when it can.
     * Returned as a string so both the API and the job can report it.
     */
    public function blocker(JobApplication $application, ?ScreeningCall $ignore = null): ?string
    {
        if (! $this->agent->configured()) {
            return 'provider_not_configured';
        }

        if ((string) config('screening.from_number') === '') {
            return 'no_caller_id';
        }

        if (in_array($application->status, [ApplicationStatus::Rejected, ApplicationStatus::Withdrawn], true)) {
            return 'application_closed';
        }

        // The employer's job plan ran out: the job is paused and its
        // applicants hidden, so a booked or retried call must not ring
        // anyone about it. Memoised per account like $canPay below.
        if ($this->hiringPaused[$application->job->employer_id] ??= $application->job->isHiringPaused()) {
            return 'job_not_hiring';
        }

        // An interview already on the books makes the whole call pointless.
        if ($application->interview_at !== null) {
            return 'interview_already_scheduled';
        }

        if ($this->phoneFor($application) === null) {
            return 'no_phone_number';
        }

        // A standing "do not call me" outranks everything else. Required by the
        // TRAI rules on automated voice calls, and it survives new applications
        // because it lives on the worker's profile.
        if ($application->worker?->workerProfile?->screening_calls_opted_out) {
            return 'worker_opted_out';
        }

        // Switched "Available for work" off: not looking, so not rung.
        if ($application->worker?->workerProfile?->available === false) {
            return 'worker_unavailable';
        }

        // Read from the loaded relation when there is one: the applicants list
        // asks this for every row, and two exists() queries each adds up.
        $calls = $application->relationLoaded('screeningCalls')
            ? $application->screeningCalls
            : $application->screeningCalls()->get();

        $calls = $calls->reject(fn (ScreeningCall $call) => $ignore !== null && $call->is($ignore));

        if ($calls->contains(fn (ScreeningCall $call) => $call->status === ScreeningCallStatus::Scheduled)) {
            return 'call_scheduled';
        }

        $live = $calls->contains(fn (ScreeningCall $call) => in_array(
            $call->status,
            [ScreeningCallStatus::Queued, ScreeningCallStatus::Dialing, ScreeningCallStatus::InProgress],
            true,
        ));

        if ($live) {
            return 'call_in_progress';
        }

        // One conversation is enough; a worker who already told us no does not
        // get rung again.
        if ($calls->contains(fn (ScreeningCall $call) => $call->status === ScreeningCallStatus::Completed)) {
            return 'already_screened';
        }

        // Paid for with the employer's AI call credits: enough for one more
        // call's longest run, on top of what calls on the line hold.
        // Memoised per account: the applicants list asks this for every row.
        // start() checks again, fresh and under a lock, before it dials.
        $canPay = $ignore === null
            ? ($this->canPay[$application->job->employer_id] ??= $this->creditsFor($application)->canPlaceCall())
            : $this->creditsFor($application)->canPlaceCall($ignore);

        if (! $canPay) {
            return 'no_credits';
        }

        return null;
    }

    /**
     * The wallet that pays for calls on this application: the job's employer
     * account.
     */
    private function creditsFor(JobApplication $application): AiCredits
    {
        $application->loadMissing('job.employer');

        return AiCredits::for($application->job->employer);
    }

    /**
     * A call held back for want of credits: tell the employer (twice a day at
     * most), so shortlisted applicants do not sit there uncalled unnoticed.
     */
    private function noteBlocked(JobApplication $application, ?string $blocker): void
    {
        if ($blocker === 'no_credits') {
            $this->creditsFor($application)->alertOutOfCredits();
        }
    }

    /**
     * Human wording for a blocker, for the screens that have to explain why
     * the button is greyed out.
     */
    public static function blockerLabel(string $blocker): string
    {
        return match ($blocker) {
            'provider_not_configured' => __('Calling is not switched on yet.'),
            'no_caller_id' => __('No calling number is configured yet.'),
            'application_closed' => __('This application is closed.'),
            'job_not_hiring' => __('Your plan has ended, so this job is paused. Renew it to call applicants.'),
            'interview_already_scheduled' => __('An interview is already booked.'),
            'no_phone_number' => __('This karigar has no phone number on file.'),
            'worker_opted_out' => __('This karigar has opted out of automated calls.'),
            'worker_unavailable' => __('This karigar is not available for work right now.'),
            'call_in_progress' => __('A call is already on its way.'),
            'call_scheduled' => __('An AI call is already scheduled for this applicant.'),
            'already_screened' => __('This karigar has already been screened.'),
            'no_credits' => __('Not enough AI call credits. Recharge to call this applicant.'),
            default => __('This applicant cannot be called right now.'),
        };
    }

    /**
     * Create the call row and dial. Returns null when the application is not
     * callable — the reason is available from {@see blocker()}. With another
     * AI call on the line ({@see CallLine}) it is booked for now instead, and
     * `screening:place-due` rings it once the line is free.
     */
    public function start(JobApplication $application, int $attempt = 1, ?ScreeningCall $scheduled = null, ?string $source = null, ?User $by = null): ?ScreeningCall
    {
        if (($blocker = $this->blocker($application, $scheduled)) !== null) {
            $this->noteBlocked($application, $blocker);

            return null;
        }

        $application->loadMissing('job.employer.employerProfile', 'worker.workerProfile');

        $script = CallScript::for($application);

        $call = $scheduled ?? new ScreeningCall([
            'job_application_id' => $application->id,
            'worker_id' => $application->worker_id,
            'attempt' => $attempt,
            'source' => $source,
            'scheduled_by' => $by?->id,
        ]);
        $placed = false;
        // Checked again under a lock on the paying account: two calls placed
        // at the same moment must not both spend the last credits. Once this
        // row is saved as queued it holds its share of the balance.
        $free = CallLine::take(function () use (&$placed, $application, $call, $scheduled, $script): void {
            $placed = DB::transaction(function () use ($application, $call, $scheduled, $script) {
                if (AiCredits::enabled()) {
                    User::whereKey($application->job->employer_id)->lockForUpdate()->first();

                    if (! $this->creditsFor($application)->canPlaceCall($scheduled)) {
                        return false;
                    }
                }

                $call->fill([
                    'provider' => $this->agent->name(),
                    'status' => ScreeningCallStatus::Queued,
                    'language' => $script->language,
                ])->save();

                unset($this->canPay[$application->job->employer_id]);

                return true;
            });
        });

        if (! $free) {
            // Already booked: it keeps its place in the queue.
            if ($scheduled === null) {
                $call->fill([
                    'provider' => $this->agent->name(),
                    'status' => ScreeningCallStatus::Scheduled,
                    'scheduled_at' => now(),
                ])->save();
            }

            return $call;
        }

        if (! $placed) {
            $this->noteBlocked($application, 'no_credits');

            return null;
        }

        try {
            $providerCallId = $this->agent->place($call, $script, (string) $this->phoneFor($application));
        } catch (Throwable $e) {
            Log::error('Screening call could not be placed: '.$e->getMessage(), ['screening_call_id' => $call->id]);

            $call->update([
                'status' => ScreeningCallStatus::Failed,
                'failure_reason' => 'dial_failed',
                'ended_at' => now(),
            ]);
            // The voice server was down, the phone never rang: tried again later.
            $this->scheduleRetry($call->setRelation('application', $application));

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
     * Apply a provider callback: record what happened and, when the worker
     * offered a slot, ask the employer to confirm it.
     *
     * Deliberately does NOT touch the application's interview fields. The
     * agent collects a preference; only {@see confirm()} books anything. The
     * one thing it does decide by itself is the opposite case: a worker who
     * said no closes the application — see {@see closeIfDeclined()}.
     */
    public function apply(ScreeningResult $result): ?ScreeningCall
    {
        $call = ScreeningCall::where('provider_call_id', $result->providerCallId)->first();

        if ($call === null) {
            Log::warning('Screening webhook for an unknown call.', ['provider_call_id' => $result->providerCallId]);

            return null;
        }

        // Late duplicates of a callback must not reopen a finished call.
        if ($call->status->isFinished()) {
            return $call;
        }

        $slot = $result->proposedInterviewAt;

        $call->update([
            'status' => $result->status,
            'outcome' => $result->outcome,
            // A slot in the past is a mis-transcription, not a booking.
            'proposed_interview_at' => $slot?->isFuture() ? $slot : null,
            'proposed_mode' => $this->normaliseMode($result->proposedMode),
            'summary' => $result->summary,
            'transcript' => $result->transcript,
            'duration_seconds' => $result->durationSeconds,
            'failure_reason' => $result->failureReason,
            'ended_at' => now(),
        ]);

        $call->refresh()->loadMissing('application.job.employer', 'worker');

        // The worker talked: charge the employer's credits for the minutes.
        // A failure here must not lose the call's result, so it is reported
        // and the webhook carries on.
        if ($call->application?->job?->employer !== null) {
            try {
                AiCredits::for($call->application->job->employer)->chargeCall($call);
            } catch (Throwable $e) {
                report($e);
            }
        }

        if ($result->status->isRetryable()) {
            $this->scheduleRetry($call);

            return $call;
        }

        // A worker who turned the job down on the call closes the application
        // then and there, in the same webhook that records the outcome.
        $this->closeIfDeclined($call);

        // Tell the employer how it went — including a flat "not interested",
        // which saves them chasing the applicant themselves.
        $employer = $call->application?->job?->employer;
        $employer?->notify(new ScreeningCallCompleted($call));

        return $call;
    }

    /**
     * Reject the application when the worker ruled themselves out on the call.
     *
     * Mirrors the manual reject — same status, same timestamp — so the worker's
     * tracker and the employer's tabs read exactly as they always do. It runs
     * on the call's own webhook, not on a later sweep: an applicant who has
     * already said no should never sit in the employer's pending queue.
     *
     * No rejection notification goes to the worker. They are the one who said
     * no thirty seconds ago; pushing "your application was rejected" at them
     * reads as a punishment for answering honestly. The employer still hears
     * about it through {@see ScreeningCallCompleted}.
     */
    private function closeIfDeclined(ScreeningCall $call): void
    {
        if ($call->outcome?->closesApplication() !== true) {
            return;
        }

        $application = $call->application;

        // Never overrule a decision the employer has already made, and never
        // reject someone who is booked in for an interview regardless.
        if ($application === null
            || $application->status !== ApplicationStatus::Pending
            || $application->interview_at !== null) {
            return;
        }

        $application->update(JobApplication::rejectionFields(
            JobApplication::REJECTED_BY_AI,
            $call->outcome === ScreeningOutcome::AlreadyPlaced ? 'ai_already_placed' : 'ai_not_interested',
            $call->summary ?? null,
        ));
    }

    /**
     * The employer accepts the slot the worker proposed. This is the only path
     * that writes an interview onto the application, and it notifies the worker
     * exactly as manual scheduling does.
     */
    public function confirm(ScreeningCall $call, ?CarbonImmutable $at = null, ?string $mode = null): ?JobApplication
    {
        $at ??= $call->proposed_interview_at !== null
            ? CarbonImmutable::parse($call->proposed_interview_at)
            : null;

        $application = $call->application;

        if ($at === null || $application === null) {
            return null;
        }

        $application->update([
            'interview_at' => $at,
            // Left unsaid: how the job says interviews are held.
            'interview_mode' => $mode ?? $call->proposed_mode ?? $application->job?->bookedInterviewMode() ?? 'site',
            // No note: the call summary is written for the employer ("they
            // expect 50,000…") and the note is shown to the karigar.
            'interview_note' => null,
            // Interviewing implies shortlisted, same as manual scheduling.
            'shortlisted_at' => $application->shortlisted_at ?? now(),
        ]);

        $call->update(['employer_confirmed' => true]);

        $application->loadMissing('job.employer', 'worker.workerProfile', 'worker.kyc');
        $application->worker->notify(new InterviewScheduledNotification($application));

        return $application;
    }

    /**
     * The interview mode as the rest of the app spells it. A model asked for
     * "one of site, phone, video" still says "in_person" now and then, and
     * that string would land on the application and render as nothing.
     */
    private function normaliseMode(?string $mode): ?string
    {
        $mode = Str::snake(strtolower(trim((string) $mode)));

        $mode = match ($mode) {
            'in_person', 'inperson', 'onsite', 'on_site', 'office', 'visit' => 'site',
            'call', 'telephone' => 'phone',
            'video_call', 'online' => 'video',
            default => $mode,
        };

        return in_array($mode, ReferenceData::INTERVIEW_MODES, true) ? $mode : null;
    }

    /**
     * Close the calls whose result never came, so the applicant can be called
     * again. One they had picked up is left for the employer to call.
     */
    public function closeLost(): void
    {
        foreach (CallLine::lost(ScreeningCall::class) as $call) {
            $answered = $call->status === ScreeningCallStatus::InProgress;
            $call->update(['status' => ScreeningCallStatus::Failed, 'failure_reason' => 'no_report', 'ended_at' => now()]);

            if (! $answered) {
                $this->scheduleRetry($call);
            }
        }
    }

    /**
     * Queue another attempt after a no-answer, up to the configured limit.
     */
    private function scheduleRetry(ScreeningCall $call): void
    {
        $max = (int) config('screening.max_attempts', 3);

        if ($call->attempt >= $max || $call->application === null) {
            return;
        }

        $this->schedule(
            $call->application,
            now()->addMinutes((int) config('screening.retry_after_minutes', 90))->toImmutable(),
            source: 'retry',
            attempt: $call->attempt + 1,
            force: true,
        );
    }

    /**
     * Ring the applicant now when calling hours are open, else book the call
     * for when they open. What the call button and auto-shortlist use.
     */
    public function callOrSchedule(JobApplication $application, string $source = 'manual', ?User $by = null): ?ScreeningCall
    {
        if ($this->nextCallableTime(null, $application->job?->employer)->gt(now())) {
            return $this->schedule($application, null, $source, $by);
        }

        return $this->start($application, source: $source, by: $by);
    }

    /**
     * Ring (or book a call to) an applicant the employer just shortlisted by
     * hand. Same switches as the auto-shortlist call: the admin's and the
     * job's, then the employer's own delay, hours and days. Null when calls
     * are off or the applicant cannot be called.
     */
    public function onShortlisted(JobApplication $application, ?User $by = null): ?ScreeningCall
    {
        return $this->autoCall($application, 'shortlist', $by);
    }

    /**
     * What to tell the employer about the call a shortlist set off.
     */
    public static function shortlistMessage(?ScreeningCall $call): string
    {
        if ($call === null || $call->status === ScreeningCallStatus::Failed) {
            return __('Applicant shortlisted — the karigar has been notified.');
        }

        if ($call->status === ScreeningCallStatus::Scheduled) {
            return __('Applicant shortlisted — AI call booked for :time.', [
                'time' => $call->scheduled_at->timezone(config('app.display_timezone'))->format('d M, g:i A'),
            ]);
        }

        return __('Applicant shortlisted — the AI is calling them now.');
    }

    /**
     * Book an AI call for a time ($at, moved into calling hours; null = the
     * next moment they are open). Null when the applicant cannot be called;
     * {@see blocker()} says why. `force` skips the blocker for a retry, whose
     * own finished call would not block anyway.
     */
    public function schedule(
        JobApplication $application,
        ?CarbonImmutable $at = null,
        string $source = 'manual',
        ?User $by = null,
        int $attempt = 1,
        bool $force = false,
    ): ?ScreeningCall {
        if (! $force && ($blocker = $this->blocker($application)) !== null) {
            $this->noteBlocked($application, $blocker);

            return null;
        }

        return ScreeningCall::create([
            'job_application_id' => $application->id,
            'worker_id' => $application->worker_id,
            'provider' => $this->agent->name(),
            'status' => ScreeningCallStatus::Scheduled,
            'attempt' => $attempt,
            // Stored in the app's timezone: Eloquent writes the wall-clock time
            // as given, so an IST time saved as-is would land 5½ hours late.
            'scheduled_at' => $this->nextCallableTime($at ?? CarbonImmutable::now(), $application->job?->employer)->setTimezone(config('app.timezone')),
            'source' => $source,
            'scheduled_by' => $by?->id,
        ]);
    }

    /**
     * Dial a booked call whose time has come. A call whose applicant can no
     * longer be rung (rejected, opted out, interview booked meanwhile) is
     * cancelled with the reason.
     */
    public function placeScheduled(ScreeningCall $call): ScreeningCall
    {
        $application = JobApplication::with('job.employer.employerProfile', 'worker.workerProfile', 'screeningCalls')
            ->find($call->job_application_id);

        $blocker = $application === null ? 'application_closed' : $this->blocker($application, $call);

        if ($blocker !== null) {
            $call->update(['status' => ScreeningCallStatus::Cancelled, 'failure_reason' => $blocker, 'ended_at' => now()]);

            if ($application !== null) {
                $this->noteBlocked($application, $blocker);
            }

            return $call;
        }

        return $this->start($application, $call->attempt, $call) ?? $call;
    }

    /**
     * Take back a call that has not been placed yet.
     */
    public function cancel(ScreeningCall $call): bool
    {
        if ($call->status !== ScreeningCallStatus::Scheduled) {
            return false;
        }

        return $call->update(['status' => ScreeningCallStatus::Cancelled, 'failure_reason' => 'cancelled_by_employer', 'ended_at' => now()]);
    }

    /**
     * The next moment inside the permitted calling window, at or after `$from`.
     * India restricts automated voice calls to daytime hours, so a call that
     * comes due at 11pm waits for morning rather than being dropped.
     */
    public function nextCallableTime(?CarbonImmutable $from = null, ?User $employer = null): CarbonImmutable
    {
        // The admin's hours alone, or the employer's own inside them.
        $preferences = $employer !== null ? CallPreferences::for($employer) : CallPreferences::defaults();

        return $preferences->nextCallableTime($from?->toImmutable() ?? CarbonImmutable::now());
    }

    /**
     * An automatic call — someone applied, was shortlisted, or scored well —
     * placed the way the employer's AI call settings say: after their delay,
     * inside their hours and days, under their daily cap per job, and only to
     * the applicants they chose. Null when the switches are off, the settings
     * rule this applicant out, or {@see blocker()} does.
     *
     * $queue rings through the queue (what the scoring job does) instead of
     * on this request; a booked call goes through `screening:place-due`
     * either way.
     */
    public function autoCall(JobApplication $application, string $source, ?User $by = null, bool $queue = false): ?ScreeningCall
    {
        $job = $application->job;

        if ($job === null || ! $this->autoEnabled() || ! $job->ai_call_enabled) {
            return null;
        }

        $preferences = CallPreferences::for($job->employer);

        if (! $preferences->allowsAutoCall($application, $source)) {
            return null;
        }

        $at = $preferences->withinDailyLimit($job, $preferences->callAt(CarbonImmutable::now()));

        if ($at->gt(now())) {
            return $this->schedule($application, $at, $source, $by);
        }

        if ($queue) {
            if ($this->blocker($application) !== null) {
                return null;
            }

            PlaceScreeningCall::dispatch($application->id);

            return null;
        }

        return $this->start($application, source: $source, by: $by);
    }

    /**
     * Someone applied. Called when the employer's settings say applicants are
     * rung on applying rather than on shortlisting; "only strong AI matches"
     * waits for the score instead ({@see onScored()}).
     */
    public function onApplied(JobApplication $application): ?ScreeningCall
    {
        $preferences = CallPreferences::for($application->job?->employer);

        if (! $preferences->callsOnApply() || $preferences->who === 'score') {
            return null;
        }

        return $this->autoCall($application, 'apply', queue: true);
    }

    /**
     * The AI scored an applicant. On "call when they apply" + "only strong AI
     * matches", this is the moment the call can be decided.
     */
    public function onScored(JobApplication $application): ?ScreeningCall
    {
        $preferences = CallPreferences::for($application->job?->employer);

        if (! $preferences->callsOnApply() || $preferences->who !== 'score') {
            return null;
        }

        // Already shortlisted (the AI shortlist, or a database invite): that
        // path booked the call; a second one here would only be refused.
        if ($application->shortlisted_at !== null) {
            return null;
        }

        return $this->autoCall($application, 'apply', queue: true);
    }

    /**
     * The AI shortlisted an applicant (admin switch + the job's switch).
     */
    public function onAutoShortlisted(JobApplication $application): ?ScreeningCall
    {
        return $this->autoCall($application, 'auto', queue: true);
    }

    /**
     * The number to dial: the worker's profile phone, else their login phone,
     * in E.164 — SIP will not dial anything else.
     */
    private function phoneFor(JobApplication $application): ?string
    {
        $worker = $application->worker;

        return self::toE164($worker?->workerProfile?->phone ?: $worker?->phone);
    }

    /**
     * Phones are stored the way people type them — ten bare digits, usually.
     * SIP needs +91XXXXXXXXXX, and a number this cannot make sense of returns
     * null so the call is refused rather than dialled at something wrong.
     */
    public static function toE164(?string $phone): ?string
    {
        $phone = preg_replace('/[^\d+]/', '', (string) $phone) ?? '';
        $code = (string) config('screening.country_code', '+91');
        $bare = ltrim($code, '+');

        // Already international.
        if (str_starts_with($phone, '+')) {
            return strlen($phone) >= 11 ? $phone : null;
        }

        $digits = ltrim($phone, '0');

        return match (true) {
            strlen($digits) === 10 => $code.$digits,
            // 919876500011 — country code typed without the plus.
            str_starts_with($digits, $bare) && strlen($digits) === strlen($bare) + 10 => '+'.$digits,
            default => null,
        };
    }
}
