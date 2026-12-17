<?php

namespace App\Support;

use App\Models\JobListing;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * An employer as karigars and visitors see it: the company's name, logo,
 * what it does, where it is, its rating and how many jobs it has open.
 *
 * Only what a hiring business would put on a sign board. The phone number,
 * street address, GSTIN, PAN, legal name and plan never leave through here:
 * a job's own contact block decides whether a number is shown (QA 17 Dec
 * 2026: the landing page said "Employer 1720" and no company page existed).
 */
class CompanyProfile
{
    /**
     * The few fields every job card needs. Expects `employerProfile` and
     * `kyc` loaded on lists; loads them otherwise.
     *
     * @return array{id: int, name: string, logo_url: string|null, verified: bool}
     */
    public static function card(User $employer): array
    {
        $employer->loadMissing('employerProfile', 'kyc');

        return [
            'id' => $employer->id,
            'name' => (string) $employer->businessName(),
            'logo_url' => $employer->employerProfile?->logo_url,
            'verified' => $employer->isKycVerified(),
        ];
    }

    /**
     * The whole public profile, for the company page and the "About the
     * company" block on a job.
     *
     * @return array<string, mixed>
     */
    public static function full(User $employer): array
    {
        $profile = $employer->loadMissing('employerProfile', 'kyc')->employerProfile;

        $industry = $profile?->industry === 'Other' ? ($profile->industry_other ?: null) : $profile?->industry;

        return [
            ...self::card($employer),
            // business | contractor | individual
            'hiring_as' => $profile?->hiring_as,
            'industry' => $industry,
            'company_size' => $profile?->hiring_as === 'individual' ? null : $profile?->company_size,
            'about' => filled($profile?->about) ? $profile->about : null,
            'area' => $profile?->area,
            'city' => $profile?->city,
            'state' => $profile?->state,
            'location_label' => collect([$profile?->area, $profile?->city, $profile?->state])->filter()->unique()->join(', ') ?: null,
            'rating' => [
                'average' => $employer->averageRating(),
                'count' => $employer->reviewsReceived()->count(),
            ],
            'open_jobs' => self::openJobs($employer)->count(),
            'member_since' => $employer->created_at?->format('M Y'),
        ];
    }

    /**
     * The jobs a karigar can apply to right now.
     *
     * @return Builder<JobListing>
     */
    public static function openJobs(User $employer)
    {
        return JobListing::query()->active()->hiring()->where('employer_id', $employer->id);
    }

    /**
     * Whether this user has a company page: an employer account owner.
     */
    public static function exists(User $user): bool
    {
        return $user->isEmployer() && $user->employerAccount()->is($user);
    }
}
