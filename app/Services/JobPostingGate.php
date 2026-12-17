<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use App\Support\EmployerVerification;
use App\Support\JobModeration;

/**
 * Decides whether an employer account may post another job. Shared by the web
 * and API controllers so both surfaces enforce the same rules:
 *
 *  - With an active subscription: the plan's job_post_limit applies per billing
 *    cycle (0 = unlimited). Only jobs that went live in the current cycle count;
 *    drafts never do, and a job closed and reopened counts once.
 *  - Without a subscription: the account may post one lifetime free job, but only
 *    while the "first post free" promo is enabled by an admin. After that, a
 *    subscription is required.
 *
 * Before either, the employer must be verified ({@see EmployerVerification}).
 *
 * It is asked when a job goes live, not when it is saved: a draft costs
 * nothing, and publishing it is the moment the quota is spent.
 */
class JobPostingGate
{
    /**
     * @return array{allowed: bool, message: ?string, consumesFreePost: bool, code: ?string}
     */
    public static function evaluate(User $account): array
    {
        if ($blocked = EmployerVerification::blockMessage($account)) {
            return self::deny($blocked, 'verification_required');
        }

        $subscription = $account->activeSubscription();

        if ($subscription) {
            $limit = $subscription->plan->jobPostLimit();

            if ($limit > 0 && self::postedThisCycle($account) >= $limit) {
                return self::deny(__('You have used all :limit job posts in your plan for this billing period. Save it as a draft, or upgrade your plan.', ['limit' => $limit]), 'post_limit_reached');
            }

            return self::allow(false);
        }

        // A plan that ran out is not a way back to the free post. An account
        // that bought a plan straight away never spent it, and its jobs are
        // paused anyway — the post would say "live", alert karigars, and show
        // nobody.
        if ($account->jobPlanLapsed()) {
            return self::deny(__('Your plan has ended. Renew it to post jobs.'), 'subscription_required');
        }

        // No active subscription — the free post is the only way in.
        if (Setting::bool('first_post_free_enabled', true) && self::freePostAvailable($account)) {
            return self::allow(true);
        }

        return self::deny(__('Subscribe to a plan to post jobs.'), 'subscription_required');
    }

    /**
     * Jobs this account has put live in the current billing cycle, plus new
     * ones waiting on the safety check: they go live in a minute, so posting
     * more in the meantime must not get past the limit.
     */
    public static function postedThisCycle(User $account): int
    {
        $subscription = $account->activeSubscription();

        if (! $subscription) {
            return 0;
        }

        return $account->jobListings()
            ->where(fn ($q) => $q->where('published_at', '>=', $subscription->currentCycleStart())
                ->orWhere(fn ($q) => $q->whereNull('published_at')->where('moderation_status', JobModeration::CHECKING)))
            ->count();
    }

    /**
     * Posting quota for the plan screens, or null without a subscription.
     *
     * @return array{used: int, limit: int, unlimited: bool, resets_at: ?string}|null
     */
    public static function usage(User $account): ?array
    {
        $subscription = $account->activeSubscription();

        if (! $subscription) {
            return null;
        }

        $limit = $subscription->plan->jobPostLimit();

        return [
            'used' => self::postedThisCycle($account),
            'limit' => $limit,
            'unlimited' => $limit === 0,
            'resets_at' => $subscription->ends_at?->toIso8601String(),
        ];
    }

    /**
     * Whether this account still has its one lifetime free post. A new job
     * waiting on the safety check is about to spend it.
     */
    public static function freePostAvailable(User $account): bool
    {
        return $account->employerProfile !== null
            && $account->employerProfile->free_post_used_at === null
            && ! $account->jobListings()->whereNull('published_at')->where('moderation_status', JobModeration::CHECKING)->exists();
    }

    /**
     * Whether the public pages should say "your first job post is free": the
     * admin's switch is on, and the viewer is a guest, a karigar, or an
     * employer who has not spent theirs (QA 17 Dec 2026).
     */
    public static function advertiseFreePost(?User $viewer): bool
    {
        if (! Setting::bool('first_post_free_enabled', true)) {
            return false;
        }

        if ($viewer === null || ! $viewer->isEmployer()) {
            return true;
        }

        $account = $viewer->employerAccount();

        return $account->employerProfile === null || self::freePostAvailable($account);
    }

    /**
     * Mark the account's free post as consumed. Call once, after the job that
     * used the free post goes live (a job held by the safety check spends it
     * when the check passes, {@see JobModeration}).
     */
    public static function consumeFreePost(User $account): void
    {
        $account->employerProfile?->update(['free_post_used_at' => now()]);
    }

    /**
     * @return array{allowed: true, message: null, consumesFreePost: bool, code: null}
     */
    private static function allow(bool $consumesFreePost): array
    {
        return ['allowed' => true, 'message' => null, 'consumesFreePost' => $consumesFreePost, 'code' => null];
    }

    /**
     * @param  string  $code  machine-readable reason the apps branch on
     * @return array{allowed: false, message: string, consumesFreePost: false, code: string}
     */
    private static function deny(string $message, string $code): array
    {
        return ['allowed' => false, 'message' => $message, 'consumesFreePost' => false, 'code' => $code];
    }
}
