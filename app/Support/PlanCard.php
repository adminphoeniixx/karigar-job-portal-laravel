<?php

namespace App\Support;

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\User;
use App\Services\ContactUnlocks;
use App\Services\JobPostingGate;

/**
 * The "My plan" card on the employer's home: the app's Home and the web
 * dashboard show the same numbers (QA 4 Dec 2026: the web had no plan card
 * and its sidebar said "Employer Plan" for every plan).
 */
class PlanCard
{
    /**
     * The plan the account holds now, in numbers the card shows as they are:
     * days left, job posts left this period, contact unlocks left. Null
     * without a running plan. A counter is null when the plan does not meter it.
     *
     * @return array<string, mixed>|null
     */
    public static function for(User $account): ?array
    {
        $subscription = $account->activeSubscription(Plan::TYPE_JOB)
            ?? $account->activeSubscription(Plan::TYPE_DATABASE);

        if (! $subscription) {
            return null;
        }

        $endsAt = $subscription->ends_at;
        $posts = JobPostingGate::usage($account);
        $database = ContactUnlocks::for($account)->database();

        return [
            'name' => $subscription->plan->name,
            'type' => $subscription->plan->type,
            'ends_at' => $endsAt?->toIso8601String(),
            // Whole days, counting today's part: 0 only once it has ended.
            'days_left' => $endsAt ? max(0, (int) ceil(now()->diffInSeconds($endsAt, false) / 86400)) : null,
            // A cancelled plan runs to ends_at and stops there.
            'renews' => $subscription->status !== SubscriptionStatus::Cancelled,
            'job_posts' => $posts && ! $posts['unlimited'] ? [
                'limit' => $posts['limit'],
                'used' => min($posts['used'], $posts['limit']),
                'remaining' => max(0, $posts['limit'] - $posts['used']),
            ] : null,
            'unlocks' => $database['active'] && $database['unlocks_remaining'] !== null ? [
                'limit' => $database['unlock_limit'],
                'used' => $database['unlocks_used'],
                'remaining' => $database['unlocks_remaining'],
            ] : null,
        ];
    }
}
