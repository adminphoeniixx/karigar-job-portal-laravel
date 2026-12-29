<?php

namespace App\Support;

use App\Models\Category;
use App\Models\User;
use App\Rules\PersonName;
use App\Services\Msg91Service;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sign-up on the website, as in the karigar app (QA 17 Dec 2026): after the
 * OTP a karigar fills in "Set up your profile" (name, gender, where they want
 * to work, languages, education, their craft) before anything else opens,
 * then Aadhaar through DigiLocker, or its number and photo. The web used to drop them on
 * an empty profile page as "Worker 0042", with nothing the job feed or an
 * employer could match on.
 *
 * Done means what the app's registration makes required is saved: a real
 * name, gender, state, city, a spoken language and a craft.
 */
class WorkerSetup
{
    public static function needed(?User $user): bool
    {
        if (! config('services.worker_setup_required', true)) {
            return false;
        }

        if ($user === null || ! $user->isWorker()) {
            return false;
        }

        $profile = $user->workerProfile;

        return $profile === null
            || ! PersonName::isReal($user->name)
            || blank($profile->gender)
            || blank($profile->state)
            || blank($profile->city)
            || empty($profile->spoken_languages)
            || empty($profile->skills);
    }

    /**
     * Whether sign-up still waits for the KYC: DigiLocker, or an Aadhaar
     * number with its photo. Sending it is enough, an admin's answer is not
     * waited for. Accounts from before this rule are held only while their
     * sign-up form itself is unfinished; the app testing number never is.
     */
    public static function kycNeeded(?User $user): bool
    {
        if (! config('services.worker_setup_required', true) || $user === null || ! $user->isWorker() || ! Verification::forWorkers()) {
            return false;
        }

        $since = CarbonImmutable::parse(config('services.worker_kyc_at_sign_up_since'), config('app.display_timezone'));

        return ($user->created_at?->gte($since) || RequiredLocation::signUpUnfinished($user))
            && ! app(Msg91Service::class)->isTestPhone((string) $user->phone)
            && $user->kyc === null;
    }

    /**
     * The sign-up step a karigar left at, for the admin list; null once
     * everything asked of them is in.
     */
    public static function stoppedAt(User $user): ?string
    {
        $profile = $user->workerProfile;

        return match (true) {
            ! PersonName::isReal($user->name) => __('Name'),
            RequiredLocation::missing($profile) => __('Location'),
            empty($profile->skills) => __('Skills and experience'),
            self::kycNeeded($user) => __('Documents (KYC)'),
            default => null,
        };
    }

    /**
     * The karigars {@see stoppedAt()} names a step for, as a query. It does
     * not judge whether a saved name reads like one.
     *
     * @param  Builder<User>  $karigars
     */
    public static function whereStopped(Builder $karigars): void
    {
        $since = CarbonImmutable::parse(config('services.worker_kyc_at_sign_up_since'), config('app.display_timezone'))->utc();

        $karigars->where(fn (Builder $any) => $any
            ->where(fn (Builder $form) => RequiredLocation::whereSignUpUnfinished($form))
            ->when(Verification::forWorkers(), fn (Builder $q) => $q->orWhere(fn (Builder $kyc) => $kyc
                ->where('created_at', '>=', $since)->whereDoesntHave('kyc'))));
    }

    /**
     * The choices on each step: the same lists the app gets from /reference.
     *
     * @return array<string, mixed>
     */
    public static function options(): array
    {
        return [
            'genders' => ['male', 'female', 'other'],
            'spoken_languages' => ReferenceData::SPOKEN_LANGUAGES,
            'education_levels' => ReferenceData::EDUCATION_LEVELS,
            'categories' => array_values(Category::cachedActiveNames()),
            // Skills offered once a craft is picked.
            'category_skills' => Category::cachedSkillsMap(),
            'travel_radii' => [5, 15, 100],
            // Step 6 (Aadhaar / DigiLocker) only while karigar verification is on.
            'verification' => Verification::forWorkers(),
        ];
    }
}
