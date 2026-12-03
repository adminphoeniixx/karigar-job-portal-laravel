<?php

namespace App\Support;

use App\Jobs\ScoreApplication;
use App\Models\Category;
use App\Models\JobListing;
use App\Models\Setting;
use App\Models\User;
use App\Services\AiCredits;
use App\Services\ContactEmails;
use App\Services\Screening\ScreeningService;

/**
 * What the job form offers an employer, on the web and in the app: each
 * category's skills, and the perks to pick from — the usual ones, then the
 * employer's own from its earlier jobs, so a perk it once typed comes back.
 */
final class JobFormOptions
{
    /**
     * @return list<string>
     */
    public static function perks(User $account): array
    {
        $own = JobListing::where('employer_id', $account->employerAccount()->id)
            ->whereNotNull('perks')
            ->pluck('perks')
            ->flatten()
            ->filter(fn ($perk) => is_string($perk) && trim($perk) !== '')
            ->map(fn (string $perk) => trim($perk));

        return collect(ReferenceData::PERKS)
            ->merge($own)
            ->unique(fn (string $perk) => mb_strtolower($perk))
            ->values()
            ->all();
    }

    /**
     * Which of the job's AI switches the admin has turned on platform-wide. A
     * switch the admin has off is shown disabled: the employer's choice is
     * kept but does nothing until the admin turns the feature on. The call
     * only ever follows an auto-shortlist, so it needs both.
     *
     * @return array{shortlist_available: bool, call_available: bool}
     */
    public static function ai(): array
    {
        $shortlist = Setting::bool(ScoreApplication::ENABLED_KEY, false);

        return [
            'shortlist_available' => $shortlist,
            'call_available' => $shortlist && Setting::bool(ScreeningService::ENABLED_KEY, false),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function for(User $account): array
    {
        return [
            'category_skills' => Category::cachedSkillsMap(),
            'perks' => self::perks($account),
            // Job titles for the title dropdown, each with the category it
            // suggests; a title typed instead goes to suggest-category.
            'job_profiles' => Category::cachedJobProfiles(),
            'shifts' => ReferenceData::SHIFTS,
            'shift_defaults' => ReferenceData::SHIFT_DEFAULTS,
            'max_shift_timings' => ReferenceData::MAX_SHIFT_TIMINGS,
            'work_hours_periods' => ReferenceData::WORK_HOURS_PERIODS,
            'genders' => array_map(fn (string $gender) => ['value' => $gender, 'label' => JobListing::genderLabelFor($gender)], ReferenceData::GENDERS),
            // Where the work is done and how the interview is held, with the
            // label to show for each value.
            'work_modes' => array_map(fn (string $mode) => ['value' => $mode, 'label' => JobListing::workModeLabelFor($mode)], ReferenceData::WORK_MODES),
            'interview_modes' => array_map(fn (string $mode) => ['value' => $mode, 'label' => JobListing::interviewModeLabelFor($mode)], ReferenceData::JOB_INTERVIEW_MODES),
            'ai' => [...self::ai(), 'credits' => self::credits($account)],
            // The choices for the job details (English, reach, fee purpose,
            // must have, days, urgency), each {value, label}, plus the limits
            // the form checks. Languages and must-have items take the
            // employer's own too.
            'details' => [
                ...JobDetailLabels::options(),
                'spoken_languages' => ReferenceData::SPOKEN_LANGUAGES,
                // Suggestions; the employer's own are taken too.
                'qualifications' => ReferenceData::QUALIFICATIONS,
                'certifications' => ReferenceData::CERTIFICATIONS,
                'max_qualifications' => ReferenceData::MAX_JOB_QUALIFICATIONS,
                'max_languages' => ReferenceData::MAX_JOB_LANGUAGES,
                'max_assets' => ReferenceData::MAX_JOB_ASSETS,
                'default_work_days' => ReferenceData::DEFAULT_WORK_DAYS,
                'age_min' => ReferenceData::JOB_AGE_MIN,
                'age_max' => ReferenceData::JOB_AGE_MAX,
                // "Get karigars from: Nearby": the range slider.
                'nearby_km' => ReferenceData::NEARBY_KM,
                'reach_km_min' => ReferenceData::REACH_KM_MIN,
                'reach_km_max' => ReferenceData::REACH_KM_MAX,
                'reach_km_quick' => ReferenceData::REACH_KM_QUICK,
            ],
            // Per category, the requirements most of its jobs ask for (the
            // empty key: the usual ones). Filled in once a category is picked.
            'requirement_defaults' => JobRequirementDefaults::all(),
            // How long a job on the current plan stays live, and the date a
            // new job starts on: the form used a fixed 14 days while the
            // plan said 30.
            ...self::liveDays($account),
            // The contact on this employer's last job, to start a new one
            // with: the same person was typed (and the email verified) again
            // on every post.
            'contact_defaults' => self::contactDefaults($account),
        ];
    }

    /**
     * @return array{job_live_days: int|null, default_expires_at: string|null}
     */
    public static function liveDays(User $account): array
    {
        $plan = $account->employerAccount()->activeSubscription()?->plan;
        $days = $plan !== null && ! $plan->isDatabase() ? $plan->jobLiveDays() : null;

        return [
            'job_live_days' => $days,
            'default_expires_at' => $days === null ? null : now()->addDays($days)->toDateString(),
        ];
    }

    /**
     * The newest job's contact person, company, email and address, with the
     * account's name when no job has one yet. `email_verified` says whether
     * the email needs no code again.
     *
     * @return array{name: string|null, designation: string|null, company: string|null, email: string|null, email_verified: bool, address: string|null}
     */
    public static function contactDefaults(User $account): array
    {
        $employer = $account->employerAccount();
        $last = JobListing::where('employer_id', $employer->id)
            ->whereNotNull('contact_name')
            ->where('contact_name', '!=', '')
            ->latest('id')
            ->first(['contact_name', 'contact_designation', 'contact_company', 'contact_email', 'contact_address']);

        $email = $last?->contact_email ?: ($employer->email && ! str_ends_with((string) $employer->email, '@phone.karigar') ? $employer->email : null);

        return [
            'name' => $last?->contact_name ?: ($account->name ?: null),
            'designation' => $last?->contact_designation ?: null,
            'company' => $last?->contact_company ?: ($employer->employerProfile?->company_name ?: null),
            'email' => $email,
            'email_verified' => ContactEmails::isVerified($account, $email),
            'address' => $last?->contact_address ?: null,
        ];
    }

    /**
     * The AI call credits the job form shows beside the AI call switch. With
     * `can_enable` false the switch needs a recharge first.
     *
     * @return array{enabled: bool, balance: int, min_for_job: int, can_enable: bool}
     */
    public static function credits(User $account): array
    {
        $wallet = AiCredits::for($account);
        $wallet->grantWelcome();

        return [
            // Off: AI calls are free and need no credits.
            'enabled' => AiCredits::enabled(),
            'balance' => $wallet->balance(),
            'min_for_job' => AiCredits::jobMinimum(),
            'can_enable' => $wallet->meetsJobMinimum(),
        ];
    }
}
