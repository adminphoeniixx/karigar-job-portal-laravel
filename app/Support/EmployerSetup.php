<?php

namespace App\Support;

use App\Models\Category;
use App\Models\User;
use App\Rules\BusinessName;
use App\Services\Msg91Service;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sign-up on the website, as in the employer app (QA 17 Dec 2026): after the
 * OTP, an employer fills in "Set up your profile" (their name, who they hire
 * as, the business name, industry, where they are, which karigars they hire,
 * then GST/PAN and the documents) before anything else opens. Until then the
 * account was left as "Employer 1720" with no company name, and that showed
 * on its jobs.
 *
 * Done means `hiring_as` is saved (the mark the app goes by too,
 * employerNeedsRegistration()) and, for a business or contractor, a real
 * business name and the legal name (27 Dec 2026): an account made before
 * that, or in an app build that does not ask, gives them here once. Team members use the owner's profile and
 * never see it.
 */
class EmployerSetup
{
    /**
     * Whether this user must finish setup before using the employer pages.
     */
    public static function needed(?User $user): bool
    {
        if (! config('services.employer_setup_required', true)) {
            return false;
        }

        if ($user === null || ! $user->isEmployer() || ! $user->employerAccount()->is($user)) {
            return false;
        }

        $profile = $user->employerProfile;

        if (blank($profile?->hiring_as)) {
            return true;
        }

        return $profile->hiring_as !== 'individual'
            && (! BusinessName::looksLikeName($profile->company_name) || blank($profile->legal_name));
    }

    /**
     * Whether sign-up still waits for the KYC (28 Dec 2026, no more "Skip for
     * now"): the business documents, or a household's proofs. Sending them is
     * enough, an admin's answer is not waited for. Accounts that finished
     * sign-up before this rule are never held; nor is the app testing number.
     */
    public static function kycNeeded(?User $user): bool
    {
        if (! config('services.employer_setup_required', true) || $user === null || ! $user->isEmployer()
            || ! $user->employerAccount()->is($user) || ! Verification::enabled()) {
            return false;
        }

        $since = CarbonImmutable::parse(config('services.employer_kyc_at_sign_up_since'), config('app.display_timezone'));

        return ($user->created_at?->gte($since) || blank($user->employerProfile?->hiring_as))
            && ! app(Msg91Service::class)->isTestPhone((string) $user->phone)
            && $user->kyc === null;
    }

    /**
     * The employers {@see needed()} is true for, as a query. It does not judge
     * whether a saved business name reads like one.
     *
     * @param  Builder<User>  $employers
     */
    public static function whereNeeded(Builder $employers): void
    {
        $employers->whereDoesntHave('employerProfile', fn (Builder $done) => $done
            ->where('hiring_as', '!=', '')
            ->where(fn (Builder $names) => $names
                ->where('hiring_as', 'individual')
                ->orWhere(fn (Builder $both) => $both->where('company_name', '!=', '')->where('legal_name', '!=', ''))));
    }

    /** The sign-up step an employer left at, for the admin list; null once done. */
    public static function stoppedAt(User $user): ?string
    {
        return match (true) {
            self::needed($user) => __('Business details'),
            self::kycNeeded($user) => __('Documents (KYC)'),
            default => null,
        };
    }

    /**
     * The employers {@see stoppedAt()} names a step for, as a query.
     *
     * @param  Builder<User>  $employers
     */
    public static function whereStopped(Builder $employers): void
    {
        $since = CarbonImmutable::parse(config('services.employer_kyc_at_sign_up_since'), config('app.display_timezone'))->utc();

        $employers->where(fn (Builder $any) => $any
            ->where(fn (Builder $form) => self::whereNeeded($form))
            ->when(Verification::enabled(), fn (Builder $q) => $q->orWhere(fn (Builder $kyc) => $kyc
                ->where('created_at', '>=', $since)->whereDoesntHave('kyc'))));
    }

    /**
     * The name an OTP sign-up is given until the person types their own
     * ("Employer 1720", "Worker 0042"): never a real name.
     */
    public static function isPlaceholderName(?string $name): bool
    {
        return $name === null || preg_match('/^(Employer|Karigar|Worker) \d{4}$/', trim($name)) === 1;
    }

    /**
     * The choices on each step, the same lists the app gets from
     * /reference.
     *
     * @return array<string, mixed>
     */
    public static function options(): array
    {
        $crafts = array_values(Category::cachedActiveNames());
        $skills = ReferenceData::hiringSkills($crafts);

        return [
            'hiring_as' => ReferenceData::HIRING_AS,
            'industries' => ReferenceData::INDUSTRIES,
            'individual_work_types' => collect(ReferenceData::INDIVIDUAL_WORK_TYPES)
                ->map(fn (string $type) => ['name' => $type, 'skills' => $type === 'Other' ? [] : $skills[$type]])
                ->all(),
            'company_sizes' => ReferenceData::COMPANY_SIZES,
            'hiring_frequencies' => collect(ReferenceData::HIRING_FREQUENCIES)
                ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
                ->values()
                ->all(),
            'hiring_skills' => $skills,
            // Step 5 is shown only while verification is on, as in the app.
            'verification' => Verification::enabled(),
        ];
    }
}
