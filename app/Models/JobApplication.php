<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use App\Enums\ScreeningCallStatus;
use App\Http\Controllers\Api\Worker\ReviewController;
use App\Support\ReferenceData;
use App\Support\Rupees;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $job_listing_id
 * @property int $worker_id
 * @property string|null $cover_note
 * @property string|null $expected_wage
 * @property ApplicationStatus $status
 * @property bool $contact_unlocked
 * @property string|null $offered_wage
 * @property Carbon|null $start_date
 * @property string|null $offer_message
 * @property Carbon|null $interview_at
 * @property string|null $interview_mode
 * @property string|null $interview_note
 * @property Carbon|null $shortlisted_at
 * @property Carbon|null $status_changed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class JobApplication extends Model
{
    /**
     * The employer's pipeline, in order: New → Shortlisted → Interview →
     * Hired / Rejected. Every application is in exactly one.
     */
    public const STAGES = ['pending', 'shortlisted', 'interview', 'hired', 'rejected', 'withdrawn'];

    protected $fillable = [
        'job_listing_id', 'worker_id', 'cover_note', 'expected_wage', 'status', 'contact_unlocked', 'shortlisted_at', 'status_changed_at',
        'offered_wage', 'start_date', 'offer_message',
        'interview_at', 'interview_mode', 'interview_note', 'interview_reminded_at',
        'ai_score', 'ai_recommendation', 'ai_summary', 'ai_matched_skills', 'ai_red_flags', 'ai_scored_at',
        'rejected_by', 'rejection_reason', 'rejection_note',
    ];

    /** Who can reject: the employer, or the AI (scoring or a screening call). */
    public const REJECTED_BY_EMPLOYER = 'employer';

    public const REJECTED_BY_AI = 'ai';

    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'contact_unlocked' => 'boolean',
            'shortlisted_at' => 'datetime',
            'status_changed_at' => 'datetime',
            'expected_wage' => 'decimal:2',
            'offered_wage' => 'decimal:2',
            'start_date' => 'date',
            'interview_at' => 'datetime',
            'interview_reminded_at' => 'datetime',
            'ai_score' => 'integer',
            'ai_matched_skills' => 'array',
            'ai_red_flags' => 'array',
            'ai_scored_at' => 'datetime',
        ];
    }

    /**
     * Parcel-style status timeline for the application tracker (web + app).
     * Returns four ordered steps; the frontend maps each `key` to a localized
     * label and renders the icon from `state`.
     *
     * state: done | current | upcoming | rejected | skipped
     *
     * @return array<int, array{key: string, state: string, at: string|null, result: string|null}>
     */
    public function trackingSteps(): array
    {
        $shortlisted = $this->shortlisted_at !== null;
        $decided = in_array($this->status, [ApplicationStatus::Accepted, ApplicationStatus::Rejected, ApplicationStatus::Withdrawn], true);

        $applied = [
            'key' => 'applied',
            'state' => 'done',
            'at' => optional($this->created_at)->toIso8601String(),
            'result' => null,
        ];

        $review = [
            'key' => 'review',
            'state' => ($shortlisted || $decided) ? 'done' : 'current',
            'at' => null,
            'result' => null,
        ];

        if ($shortlisted) {
            $shortlistState = 'done';
        } elseif ($decided) {
            $shortlistState = 'skipped';
        } else {
            $shortlistState = 'upcoming';
        }

        $shortlist = [
            'key' => 'shortlisted',
            'state' => $shortlistState,
            'at' => optional($this->shortlisted_at)->toIso8601String(),
            'result' => null,
        ];

        $decisionState = match (true) {
            $this->status === ApplicationStatus::Accepted => 'done',
            $this->status === ApplicationStatus::Rejected => 'rejected',
            $this->status === ApplicationStatus::Withdrawn => 'done',
            $shortlisted => 'current',
            default => 'upcoming',
        };

        $decision = [
            'key' => 'decision',
            'state' => $decisionState,
            'at' => optional($this->status_changed_at)->toIso8601String(),
            'result' => $decided ? $this->status->value : null,
        ];

        return [$applied, $review, $shortlist, $decision];
    }

    /**
     * Which of {@see STAGES} this application is in: status and the shortlist
     * and interview dates collapsed into one.
     */
    public function stage(): string
    {
        return match (true) {
            $this->status === ApplicationStatus::Accepted => 'hired',
            $this->status === ApplicationStatus::Rejected => 'rejected',
            // It read "Pending" (QA 4 Dec 2026).
            $this->status === ApplicationStatus::Withdrawn => 'withdrawn',
            $this->interview_at !== null => 'interview',
            $this->shortlisted_at !== null => 'shortlisted',
            default => 'pending',
        };
    }

    /**
     * Constrain a query to one of {@see STAGES}. The stages are exclusive, so
     * per-stage counts add up.
     *
     * @param  Builder<JobApplication>  $query
     */
    public function scopeInStage(Builder $query, string $stage): void
    {
        match ($stage) {
            'pending' => $query->where('status', ApplicationStatus::Pending)
                ->whereNull('shortlisted_at')
                ->whereNull('interview_at'),
            'shortlisted' => $query->whereNotNull('shortlisted_at')
                ->whereNull('interview_at')
                ->where('status', ApplicationStatus::Pending),
            'interview' => $query->whereNotNull('interview_at')
                ->where('status', ApplicationStatus::Pending),
            'hired' => $query->where('status', ApplicationStatus::Accepted),
            'rejected' => $query->where('status', ApplicationStatus::Rejected),
            'withdrawn' => $query->where('status', ApplicationStatus::Withdrawn),
            default => $query,
        };
    }

    /**
     * Shortlisted, in interview or hired: the applicants an employer keeps
     * seeing after its plan runs out, and past the batch it has been shown.
     */
    public function isKept(): bool
    {
        return $this->shortlisted_at !== null
            || $this->interview_at !== null
            || $this->status === ApplicationStatus::Accepted;
    }

    /**
     * @param  Builder<JobApplication>  $query
     */
    public function scopeKept(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->whereNotNull('shortlisted_at')
            ->orWhereNotNull('interview_at')
            ->orWhere('status', ApplicationStatus::Accepted));
    }

    /**
     * Whether the employer has acted on this applicant (or the karigar
     * withdrew): what opens the next batch of applicants.
     */
    public function isDecided(): bool
    {
        return $this->isKept()
            || in_array($this->status, [ApplicationStatus::Rejected, ApplicationStatus::Withdrawn], true);
    }

    /**
     * Accessor so `->append('tracking_steps')` exposes the timeline in JSON
     * (Inertia props / API resources) without serializing it everywhere.
     *
     * @return array<int, array{key: string, state: string, at: string|null, result: string|null}>
     */
    public function getTrackingStepsAttribute(): array
    {
        return $this->trackingSteps();
    }

    /**
     * @return BelongsTo<JobListing, $this>
     */
    /**
     * The booked interview as the karigar sees it, NULL when none: the time
     * (naive IST, never converted), how it happens in words, and the
     * employer's note. The app API and the web page both use it, so neither
     * shows the raw "site" again (QA 3 Dec 2026).
     *
     * @return array{at: string, at_label: string, mode: ?string, mode_label: string, note: ?string}|null
     */
    public function interviewForWorker(): ?array
    {
        if ($this->interview_at === null) {
            return null;
        }

        return [
            'at' => $this->interview_at->toIso8601String(),
            'at_label' => $this->interview_at->format('d M Y, g:i A'),
            'mode' => $this->interview_mode,
            'mode_label' => self::interviewModeLabel($this->interview_mode),
            'note' => $this->interview_note,
        ];
    }

    /** "In person, at the workplace" for `site`, and so on. */
    public static function interviewModeLabel(?string $mode): string
    {
        return match ($mode) {
            'site' => __('In person, at the workplace'),
            'phone' => __('Over the phone'),
            'video' => __('Video call'),
            default => __('The employer will confirm how'),
        };
    }

    /**
     * The hire offer as the hired karigar reads it: what they will be paid,
     * when to start, the employer's note, where to report and whom to call.
     * Null until the application is accepted. The contact is the job's call
     * contact when the job has one, else the employer's own number.
     *
     * @return array<string, mixed>|null
     */
    public function offerForWorker(): ?array
    {
        if ($this->status !== ApplicationStatus::Accepted) {
            return null;
        }

        $job = $this->job;
        $employer = $job?->employer;
        $profile = $employer?->employerProfile;

        return [
            'wage' => $this->offered_wage,
            // Wages are monthly everywhere in the app.
            'wage_label' => $this->offered_wage !== null ? Rupees::format((float) $this->offered_wage).' / '.__('month') : null,
            'start_date' => $this->start_date?->toDateString(),
            'start_date_label' => $this->start_date?->format('d M Y'),
            'message' => $this->offer_message,
            'employer_name' => $profile?->company_name ?: $employer?->name,
            'address' => self::fullAddress($job?->address, $job?->city, $job?->state),
            'contact_name' => $job?->contact_phone ? ($job->contact_name ?: $employer?->name) : $employer?->name,
            'contact_phone' => $job?->contact_phone ?: ($profile?->phone ?: $employer?->phone),
        ];
    }

    /**
     * Has this application's worker already reviewed the job's employer?
     *
     * Mirrors the uniqueness rule in {@see ReviewController::store()}
     * — one review per reviewer→reviewee per job. Prefer the `has_reviewed`
     * attribute the applications list preloads; this is the fallback for a
     * single application, where one extra query is fine.
     */
    public function workerHasReviewed(): bool
    {
        $this->loadMissing('job');

        if ($this->job === null) {
            return false;
        }

        return Review::where('reviewer_id', $this->worker_id)
            ->where('reviewee_id', $this->job->employer_id)
            ->where('job_listing_id', $this->job_listing_id)
            ->exists();
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobListing::class, 'job_listing_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function worker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'worker_id');
    }

    /**
     * @return HasOne<Escrow, $this>
     */
    public function escrow(): HasOne
    {
        return $this->hasOne(Escrow::class);
    }

    /**
     * Automated screening calls placed to the worker about this application,
     * including the attempts nobody picked up.
     *
     * @return HasMany<ScreeningCall, $this>
     */
    public function screeningCalls(): HasMany
    {
        return $this->hasMany(ScreeningCall::class);
    }

    /**
     * The newest screening call, for the applicant card.
     *
     * @return HasOne<ScreeningCall, $this>
     */
    public function latestScreeningCall(): HasOne
    {
        return $this->hasOne(ScreeningCall::class)->latestOfMany();
    }

    /**
     * The interview as a real moment in time. `interview_at` is kept the way
     * the employer typed it — Indian wall-clock, no conversion — so reading
     * it back as a datetime labels it UTC; this puts the IST label on it.
     */
    public function interviewInstant(): ?CarbonImmutable
    {
        return $this->interview_at === null
            ? null
            : CarbonImmutable::parse($this->interview_at->format('Y-m-d H:i:s'), config('app.display_timezone', 'Asia/Kolkata'));
    }

    public function interviewReminderCalls(): HasMany
    {
        return $this->hasMany(InterviewReminderCall::class);
    }

    public function latestInterviewReminderCall(): HasOne
    {
        return $this->hasOne(InterviewReminderCall::class)->latestOfMany();
    }

    /**
     * The fields a rejection writes: status, who, why.
     *
     * @return array<string, mixed>
     */
    public static function rejectionFields(string $by, ?string $reason = null, ?string $note = null): array
    {
        $note = $note !== null ? trim($note) : null;

        return [
            'status' => ApplicationStatus::Rejected,
            'status_changed_at' => now(),
            'rejected_by' => $by,
            'rejection_reason' => $reason,
            'rejection_note' => $note === '' || $note === null ? null : mb_substr($note, 0, 500),
        ];
    }

    /**
     * Why this applicant was rejected, for the employer only. Null unless
     * rejected.
     *
     * @return array{by: string|null, reason: string|null, label: string|null, note: string|null, at: string|null}|null
     */
    public function rejectionInfo(): ?array
    {
        if ($this->status !== ApplicationStatus::Rejected) {
            return null;
        }

        return [
            'by' => $this->rejected_by,
            'reason' => $this->rejection_reason,
            'label' => $this->rejection_reason !== null
                ? __(ReferenceData::REJECTION_REASONS[$this->rejection_reason] ?? Str::headline($this->rejection_reason))
                : null,
            'note' => $this->rejection_note,
            'at' => $this->status_changed_at?->toIso8601String(),
        ];
    }

    protected static function booted(): void
    {
        // A moved interview is a new interview as far as the morning reminder
        // is concerned: the mark is cleared so the new time gets its own.
        static::saving(function (JobApplication $application) {
            // Hired: an interview still to come is over. It used to stay
            // booked, so the hired karigar still got the interview-day
            // reminder and AI call, and the app had no way to cancel it.
            if ($application->isDirty('status')
                && $application->status === ApplicationStatus::Accepted
                && $application->interview_at !== null
                && $application->interview_at->isFuture()) {
                $application->interview_at = null;
                $application->interview_mode = null;
                $application->interview_note = null;
            }

            // Out of "rejected" by any path (shortlist again, hire): the old
            // reason no longer describes the application.
            if ($application->isDirty('status') && $application->status !== ApplicationStatus::Rejected) {
                $application->rejected_by = null;
                $application->rejection_reason = null;
                $application->rejection_note = null;
            }

            if ($application->isDirty('interview_at') && ! $application->isDirty('interview_reminded_at')) {
                $application->interview_reminded_at = null;
            }
        });

        static::saved(function (JobApplication $application) {
            if ($application->wasChanged('interview_at') && $application->interview_at === null) {
                InterviewReminderCall::where('job_application_id', $application->id)
                    ->where('status', ScreeningCallStatus::Scheduled)
                    ->update(['status' => ScreeningCallStatus::Cancelled, 'failure_reason' => 'interview_cancelled', 'ended_at' => now()]);
            }
        });
    }

    /**
     * "12 Anna Salai, Chennai, Tamil Nadu". The city and state are added only
     * when the typed address does not already name them; it used to read
     * "12 Anna Salai, Chennai, Chennai, Tamil Nadu".
     */
    public static function fullAddress(?string $address, ?string $city, ?string $state): ?string
    {
        $parts = [];
        $address = trim((string) $address);

        if ($address !== '') {
            $parts[] = $address;
        }

        foreach ([$city, $state] as $part) {
            $part = trim((string) $part);

            if ($part !== '' && ! str_contains(mb_strtolower(implode(', ', $parts)), mb_strtolower($part))) {
                $parts[] = $part;
            }
        }

        return $parts === [] ? null : implode(', ', $parts);
    }
}
