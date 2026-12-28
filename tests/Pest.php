<?php

use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\AdminRole;
use App\Models\AiCreditEntry;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AiCredits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * An active job plan for an employer. Applicants are only visible with one
 * (ApplicantAccess), so tests about working applicants start here. Unlocks
 * and job posts are unmetered, as they were before plans gated applicants.
 */
function giveJobPlan(User $employer): Subscription
{
    $plan = Plan::firstOrCreate(['slug' => 'test-job-plan'], [
        'name' => 'Test Job Plan', 'type' => Plan::TYPE_JOB, 'price' => 499, 'currency' => 'INR', 'interval' => 'monthly',
        'features' => ['job_post_limit' => 0, 'contact_unlock_limit' => 0, 'contact_database_limit' => 1000],
        'is_active' => true,
    ]);

    return Subscription::create([
        'employer_id' => $employer->id, 'plan_id' => $plan->id,
        'status' => SubscriptionStatus::Active->value, 'starts_at' => now(), 'ends_at' => now()->addMonth(),
    ]);
}

/**
 * AI call credits on an employer account, as an admin top-up. AI screening
 * calls take credits, so tests that place calls start with some.
 */
function giveCredits(User $employer, int $credits = 1000): void
{
    AiCredits::for($employer)->record(AiCreditEntry::TYPE_ADMIN_CREDIT, $credits, 'Test credits');
}

/**
 * An admin holding the super admin role, for tests that are not about roles.
 *
 * @param  array<string, mixed>  $attributes
 */
function superAdmin(array $attributes = []): User
{
    return User::factory()->withTwoFactor()->create(array_merge([
        'role' => UserRole::Admin,
        'admin_role_id' => AdminRole::superRole()->id,
    ], $attributes));
}

/** An admin whose role gives exactly these sections (section => view|manage). */
function roleAdmin(array $permissions, ?string $name = null): User
{
    $role = AdminRole::query()->create([
        'name' => $name ?? 'Role '.bin2hex(random_bytes(4)),
        'permissions' => $permissions,
        'is_super' => false,
    ]);

    return User::factory()->withTwoFactor()->create(['role' => UserRole::Admin, 'admin_role_id' => $role->id]);
}

/** A karigar with the state and city every application needs. */
function giveLocation(User $karigar, string $city = 'Jaipur', string $state = 'Rajasthan'): User
{
    $karigar->workerProfile()->firstOrCreate([])->update(['city' => $city, 'state' => $state]);

    return $karigar->unsetRelation('workerProfile');
}

/**
 * That many different wrong codes, never the right one.
 *
 * @return list<string>
 */
function wrongCodes(string $right, int $count): array
{
    return collect(range(0, $count))
        ->map(fn (int $i) => (string) (1000 + $i))
        ->reject(fn (string $code) => $code === $right)
        ->take($count)
        ->values()
        ->all();
}
