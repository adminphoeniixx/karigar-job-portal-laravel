<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\KycStatus;
use App\Enums\UserRole;
use App\Support\AdminAccess;
use App\Support\EmployerSetup;
use App\Support\Verification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property UserRole $role
 * @property string $locale
 * @property array<string, mixed>|null $preferences
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'phone', 'password', 'role', 'admin_role_id', 'locale', 'preferences', 'email_verified_at'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'suspended_at' => 'datetime',
            'ai_credits' => 'integer',
            'ai_welcome_credited_at' => 'datetime',
            'ai_low_credit_alerted_at' => 'datetime',
            'role' => UserRole::class,
            'preferences' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // A new email has not been proved, whichever screen changed it. Phone
        // sign-ups start with their <phone>@phone.karigar placeholder marked
        // verified, and the apps' profile saves kept that mark on whatever
        // email was typed next, so a job's contact email passed as verified
        // without a code (employer 3965, 2 Dec). A save that sets the mark
        // itself keeps it.
        static::updating(function (User $user): void {
            if ($user->isDirty('email') && ! $user->isDirty('email_verified_at')) {
                $user->email_verified_at = null;
            }
        });
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function isWorker(): bool
    {
        return $this->role === UserRole::Worker;
    }

    /**
     * A karigar who switched "Available for work" off. They get no job alerts,
     * invites, pushes or emails and see no jobs until they switch it back on;
     * updates on their own applications still land in the in-app list.
     */
    public function isUnavailableWorker(): bool
    {
        return $this->isWorker() && $this->workerProfile?->available === false;
    }

    /**
     * Where alert emails to this user go: nowhere while a karigar is not
     * available for work (TemplatedMailer skips a null address).
     */
    public function alertEmail(): ?string
    {
        return $this->isUnavailableWorker() ? null : $this->email;
    }

    /**
     * The email to show other people: null for the <phone>@phone.karigar
     * placeholder an OTP sign-up is given, which reaches nobody.
     */
    public function contactEmail(): ?string
    {
        return str_ends_with((string) $this->email, '@phone.karigar') ? null : $this->email;
    }

    /**
     * What to call them in an email: their own name, or their company, "Karigar" or
     * "Employer" when all they have is the name the system made up ("Karigar 0873").
     */
    public function greetingName(): string
    {
        return EmployerSetup::isPlaceholderName($this->name)
            ? ($this->employerProfile?->company_name ?: $this->role->label())
            : $this->name;
    }

    /**
     * Accounts with an email of their own, not the placeholder an OTP sign-up gets.
     */
    public function scopeWithRealEmail(Builder $query): void
    {
        $query->whereNotNull('email')->where('email', 'not like', '%@phone.karigar');
    }

    public function isEmployer(): bool
    {
        return $this->role === UserRole::Employer;
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /**
     * The role that decides what an admin account may use (null = no access).
     *
     * @return BelongsTo<AdminRole, $this>
     */
    public function adminRole(): BelongsTo
    {
        return $this->belongsTo(AdminRole::class, 'admin_role_id');
    }

    /**
     * How much of one admin section this account may use: none, view or manage.
     * A suspended admin gets nothing, whatever the role says.
     */
    public function adminLevel(string $section): string
    {
        if (! $this->isAdmin() || $this->isSuspended()) {
            return AdminAccess::NONE;
        }

        return $this->adminRole?->levelFor($section) ?? AdminAccess::NONE;
    }

    /**
     * Whether this admin may reach a section at (at least) a level. A null section
     * means "only the super admin": the pages no section covers.
     */
    public function adminCan(?string $section, string $level = AdminAccess::VIEW): bool
    {
        if ($section === null) {
            return $this->isAdmin() && ! $this->isSuspended() && $this->adminRole?->is_super === true;
        }

        return AdminAccess::rank($this->adminLevel($section)) >= AdminAccess::rank($level);
    }

    /**
     * Whether this admin already holds every level in the map, so may hand it out.
     * Stops an admin from granting access they do not have, and from editing a role
     * wider than their own. The super admin holds everything.
     *
     * @param  array<string, string>  $levels
     */
    public function adminHolds(array $levels): bool
    {
        foreach ($levels as $section => $level) {
            if (AdminAccess::rank($this->adminLevel($section)) < AdminAccess::rank($level)) {
                return false;
            }
        }

        return true;
    }

    /**
     * What the admin panel needs to know about the signed-in admin: the sidebar
     * and the pages use it to show only what this admin may open.
     *
     * @return array{super: bool, role: string|null, sections: array<string, string>}
     */
    public function adminAccess(): array
    {
        $role = $this->isAdmin() && ! $this->isSuspended() ? $this->adminRole : null;

        return [
            'super' => $role?->is_super === true,
            'role' => $role?->name,
            'sections' => $role?->grantedSections() ?? [],
        ];
    }

    /**
     * @return HasOne<WorkerProfile, $this>
     */
    public function workerProfile(): HasOne
    {
        return $this->hasOne(WorkerProfile::class);
    }

    /**
     * FCM device tokens registered by this user's phones/tablets.
     *
     * @return HasMany<DeviceToken, $this>
     */
    public function deviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    /**
     * Route notifications for the FCM channel: every registered device token.
     *
     * @return array<int, string>
     */
    public function routeNotificationForFcm(): array
    {
        return $this->deviceTokens()->pluck('token')->all();
    }

    /**
     * @return HasOne<EmployerProfile, $this>
     */
    public function employerProfile(): HasOne
    {
        return $this->hasOne(EmployerProfile::class);
    }

    /**
     * The name karigars see for an employer: the company name, else the
     * person's own name. Matches what the hire notification says.
     */
    public function businessName(): ?string
    {
        return $this->employerProfile?->company_name ?: $this->name;
    }

    /**
     * Chat threads where this user is the worker.
     *
     * @return HasMany<Conversation, $this>
     */
    public function workerConversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'worker_id');
    }

    /**
     * Chat threads owned by this employer account.
     *
     * @return HasMany<Conversation, $this>
     */
    public function employerConversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'employer_id');
    }

    /**
     * Job invites this worker has received.
     *
     * @return HasMany<JobInvite, $this>
     */
    public function jobInvites(): HasMany
    {
        return $this->hasMany(JobInvite::class, 'worker_id');
    }

    /**
     * Team membership of this user under another employer's account (if any).
     *
     * @return HasOne<TeamMember, $this>
     */
    public function teamMembership(): HasOne
    {
        return $this->hasOne(TeamMember::class, 'user_id');
    }

    /**
     * Staff accounts working under this employer.
     *
     * @return HasMany<TeamMember, $this>
     */
    public function teamMembers(): HasMany
    {
        return $this->hasMany(TeamMember::class, 'employer_id');
    }

    /**
     * The employer account this user operates under: the team owner's
     * account for staff members, or their own account otherwise.
     */
    public function employerAccount(): User
    {
        return $this->teamMembership?->owner ?? $this;
    }

    /**
     * This user's role within the employer account: owner | manager | recruiter.
     */
    public function teamRole(): string
    {
        return $this->teamMembership?->role ?? 'owner';
    }

    public function canManageJobs(): bool
    {
        return in_array($this->teamRole(), ['owner', 'manager'], true);
    }

    /**
     * @return HasOne<KycDocument, $this>
     */
    public function kyc(): HasOne
    {
        return $this->hasOne(KycDocument::class);
    }

    /**
     * AI calls that explained KYC to this account.
     *
     * @return HasMany<VerificationCall, $this>
     */
    public function verificationCalls(): HasMany
    {
        return $this->hasMany(VerificationCall::class);
    }

    /**
     * The newest AI verification call, shown on the admin karigar list.
     */
    public function latestVerificationCall(): HasOne
    {
        return $this->hasOne(VerificationCall::class)->latestOfMany();
    }

    /**
     * The newest one that was really dialled: a next try booked after it must
     * not hide how it went.
     */
    /** Their last try at DigiLocker for the Aadhaar, finished or not. */
    public function latestDigilockerCheck(): HasOne
    {
        return $this->hasOne(KycCheck::class)->ofMany(['id' => 'max'], fn ($checks) => $checks
            ->where('document', 'aadhaar')->where('method', KycCheck::METHOD_DIGILOCKER));
    }

    public function latestDialledVerificationCall(): HasOne
    {
        return $this->hasOne(VerificationCall::class)
            ->ofMany(['id' => 'max'], fn (Builder $calls) => $calls->whereNotIn('status', VerificationCall::NOT_DIALLED));
    }

    /**
     * Whether this user shows a "verified" badge. Always false while the
     * verification feature is switched off in admin settings (for everyone, or
     * for karigars alone), so the badge disappears everywhere without touching
     * each call site.
     */
    public function isKycVerified(): bool
    {
        return Verification::enabledFor($this)
            && $this->kyc?->status === KycStatus::Verified;
    }

    /**
     * @return HasMany<JobListing, $this>
     */
    public function jobListings(): HasMany
    {
        return $this->hasMany(JobListing::class, 'employer_id');
    }

    /**
     * @return HasMany<Subscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'employer_id');
    }

    /**
     * Tax invoices issued to this employer account, one per payment.
     *
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'employer_id');
    }

    /**
     * This employer account's AI call credit ledger, one row per change.
     *
     * @return HasMany<AiCreditEntry, $this>
     */
    public function aiCreditEntries(): HasMany
    {
        return $this->hasMany(AiCreditEntry::class, 'employer_id');
    }

    /**
     * Applications this user (a worker) has submitted.
     *
     * @return HasMany<JobApplication, $this>
     */
    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class, 'worker_id');
    }

    /**
     * @return HasMany<SavedJob, $this>
     */
    public function savedJobs(): HasMany
    {
        return $this->hasMany(SavedJob::class);
    }

    /**
     * Reviews written about this user.
     *
     * @return HasMany<Review, $this>
     */
    public function reviewsReceived(): HasMany
    {
        return $this->hasMany(Review::class, 'reviewee_id');
    }

    /**
     * Reviews this user has written.
     *
     * @return HasMany<Review, $this>
     */
    public function reviewsGiven(): HasMany
    {
        return $this->hasMany(Review::class, 'reviewer_id');
    }

    public function averageRating(): float
    {
        return round((float) $this->reviewsReceived()->avg('rating'), 1);
    }

    /**
     * {@see averageRating()} for many users in one query: [user id => 4.5].
     * Users with no reviews are left out.
     *
     * @param  array<int, int|string>  $userIds
     * @return array<int, float>
     */
    public static function averageRatings(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return Review::whereIn('reviewee_id', $userIds)
            ->groupBy('reviewee_id')
            ->selectRaw('reviewee_id, avg(rating) as average')
            ->pluck('average', 'reviewee_id')
            ->map(fn ($avg) => round((float) $avg, 1))
            ->all();
    }

    /**
     * The subscription granting access right now to one kind of plan: the job
     * plan by default, or the database plan ({@see Plan::TYPE_DATABASE}). An
     * account can hold one of each.
     */
    public function activeSubscription(string $type = Plan::TYPE_JOB): ?Subscription
    {
        return $this->subscriptions()
            ->entitled()
            ->ofType($type)
            ->latest()
            ->first();
    }

    public function hasActiveSubscription(string $type = Plan::TYPE_JOB): bool
    {
        return $this->activeSubscription($type) !== null;
    }

    /**
     * Whether this account paid for a job plan before and has none now. Its
     * jobs stop hiring and its applicants are hidden until it renews. An
     * account that never had a plan (the free first post) has not lapsed.
     */
    public function jobPlanLapsed(): bool
    {
        return ! $this->hasActiveSubscription()
            && $this->subscriptions()->ofType(Plan::TYPE_JOB)->whereNotNull('starts_at')->exists();
    }

    /**
     * How many worker-database contacts this employer can access: the active
     * job plan's and database plan's quotas plus any admin-granted bonus. Zero
     * without an active plan, bonus included: access ends with the plan.
     */
    public function contactDatabaseQuota(): int
    {
        $owner = $this->employerAccount();
        $plans = collect([$owner->activeSubscription(), $owner->activeSubscription(Plan::TYPE_DATABASE)])->filter();

        if ($plans->isEmpty()) {
            return 0;
        }

        $bonus = (int) ($owner->employerProfile?->contact_quota_bonus ?? 0);

        return $plans->sum(fn (Subscription $s) => $s->plan->contactDatabaseLimit()) + $bonus;
    }
}
