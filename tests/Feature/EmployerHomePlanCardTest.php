<?php

use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AiCredits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => 'null']);
    $this->employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $this->employer->employerProfile()->create(['company_name' => 'Boutique']);
});

test('the home shows no plan card numbers without a plan', function () {
    Sanctum::actingAs($this->employer);

    $this->getJson('/api/v1/employer/dashboard')->assertOk()->assertJsonPath('plan', null);
});

test('the home shows days, job posts and unlocks left on the plan', function () {
    $plan = Plan::create([
        'name' => 'Standard', 'slug' => 'standard', 'type' => Plan::TYPE_JOB, 'price' => 999, 'currency' => 'INR', 'interval' => 'monthly',
        'features' => ['job_post_limit' => 3, 'contact_unlock_limit' => 20, 'contact_database_limit' => 100],
        'is_active' => true,
    ]);
    Subscription::create([
        'employer_id' => $this->employer->id, 'plan_id' => $plan->id,
        'status' => SubscriptionStatus::Cancelled->value, 'starts_at' => now()->subDays(5), 'ends_at' => now()->addDays(12)->subHour(),
    ]);
    $this->employer->jobListings()->create(['title' => 'Tailor', 'description' => 'Stitching', 'status' => 'active', 'published_at' => now()->subDay()]);
    Sanctum::actingAs($this->employer);

    $this->getJson('/api/v1/employer/dashboard')->assertOk()
        ->assertJsonPath('plan.name', 'Standard')
        ->assertJsonPath('plan.days_left', 12)
        ->assertJsonPath('plan.renews', false)
        ->assertJsonPath('plan.job_posts', ['limit' => 3, 'used' => 1, 'remaining' => 2])
        ->assertJsonPath('plan.unlocks.limit', 20)
        ->assertJsonPath('plan.unlocks.remaining', 20);
});

test('the home carries the AI credit balance while credits are on', function () {
    Setting::set(AiCredits::ENABLED_KEY, '1');
    giveCredits($this->employer, 50);
    Sanctum::actingAs($this->employer);

    expect($this->getJson('/api/v1/employer/dashboard')->assertOk()->json('ai_credits.balance'))->toBeGreaterThanOrEqual(50);
});
