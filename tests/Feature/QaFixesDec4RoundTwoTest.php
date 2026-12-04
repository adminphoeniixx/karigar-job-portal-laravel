<?php

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\JobApplication;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\ContactUnlocks;
use App\Support\JobProfileMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;

// The rest of the 4 Dec 2026 QA list: the web dashboard's plan card, admin
// bonus contacts that can really be unlocked, the web Browse Jobs feed, the
// Applied tile without withdrawn ones, and job-title suggestions.

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => 'null']);

    $this->employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $this->employer->employerProfile()->create(['company_name' => 'Sri Sai Boutique']);
    $this->worker = User::factory()->create(['role' => UserRole::Worker->value]);
    $this->worker->workerProfile()->create([
        'city' => 'Jaipur', 'state' => 'Rajasthan', 'skills' => ['Tailoring'],
        'latitude' => 26.9124, 'longitude' => 75.7873, 'available' => true,
    ]);
    $this->makeJob = fn (string $title, string $category = 'Tailoring') => $this->employer->jobListings()->create([
        'title' => $title, 'description' => 'Boutique', 'category' => $category,
        'status' => JobStatus::Active->value, 'vacancies' => 1, 'published_at' => now(),
        'city' => 'Jaipur', 'state' => 'Rajasthan', 'latitude' => 26.92, 'longitude' => 75.79,
    ]);
});

function databasePlan(User $employer, int $unlocks): void
{
    $plan = Plan::create([
        'name' => 'Factory', 'slug' => 'factory-test', 'type' => Plan::TYPE_JOB, 'price' => 999, 'currency' => 'INR', 'interval' => 'monthly',
        'features' => ['job_post_limit' => 3, 'contact_unlock_limit' => $unlocks, 'contact_database_limit' => $unlocks],
        'is_active' => true,
    ]);
    Subscription::create([
        'employer_id' => $employer->id, 'plan_id' => $plan->id,
        'status' => SubscriptionStatus::Active->value, 'starts_at' => now(), 'ends_at' => now()->addDays(30),
    ]);
}

it('gives the web employer dashboard the app\'s plan card and recent applicants', function () {
    databasePlan($this->employer, 250);
    $job = ($this->makeJob)('Blouse Tailor');
    JobApplication::create(['job_listing_id' => $job->id, 'worker_id' => $this->worker->id, 'status' => ApplicationStatus::Pending]);

    $this->actingAs($this->employer)->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('plan.name', 'Factory')
            ->where('plan.unlocks.limit', 250)
            ->where('applicants.0.job', 'Blouse Tailor')
            ->where('applicants.0.stage', 'pending')
            ->where('employerPlan', 'Factory'));
});

it('lets admin bonus contacts be unlocked, so the card and the allowance agree', function () {
    databasePlan($this->employer, 250);
    $this->employer->employerProfile->update(['contact_quota_bonus' => 25]);

    $database = ContactUnlocks::for($this->employer->fresh())->database();

    expect($database['contacts'])->toBe(275)
        ->and($database['unlock_limit'])->toBe(275)
        ->and($database['unlocks_remaining'])->toBe(275);
});

it('opens web Browse Jobs on the app\'s feed and marks jobs already applied to', function () {
    $applied = ($this->makeJob)('Blouse Tailor');
    $open = ($this->makeJob)('Gents Tailor');
    ($this->makeJob)('Site Electrician', 'Electrician');
    JobApplication::create(['job_listing_id' => $applied->id, 'worker_id' => $this->worker->id, 'status' => ApplicationStatus::Accepted]);

    // Nothing typed: own craft only, applied job left out.
    $this->actingAs($this->worker)->get('/worker/jobs')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('forYou', true)
            ->has('jobs.data', 1)
            ->where('jobs.data.0.id', $open->id));

    // A search: the applied one says so (the search runs on Scout).
    config(['scout.driver' => 'collection']);
    $this->actingAs($this->worker)->get('/worker/jobs?q=Tailor')
        ->assertInertia(fn ($page) => $page
            ->where('forYou', false)
            ->has('jobs.data', 2)
            ->where('jobs.data', fn ($jobs) => collect($jobs)->firstWhere('id', $applied->id)['my_status'] === 'Selected'));
});

it('leaves withdrawn applications out of the app\'s Applied tile', function () {
    $job = ($this->makeJob)('Blouse Tailor');
    $other = ($this->makeJob)('Gents Tailor');
    JobApplication::create(['job_listing_id' => $job->id, 'worker_id' => $this->worker->id, 'status' => ApplicationStatus::Pending]);
    JobApplication::create(['job_listing_id' => $other->id, 'worker_id' => $this->worker->id, 'status' => ApplicationStatus::Withdrawn]);

    $this->actingAs($this->worker, 'sanctum')->getJson('/api/v1/worker/dashboard')
        ->assertOk()
        ->assertJsonPath('stats.applications', 1);
});

it('suggests Embroidery for "Zari" and keeps Blouse stitching off a Gents Tailor\'s top skills', function () {
    Category::create(['name' => 'Kadhai / Embroidery', 'slug' => 'kadhai', 'is_active' => true, 'sort_order' => 1,
        'skills' => ['Zardozi', 'Chikankari', 'Hand embroidery'], 'job_titles' => ['Embroiderer', 'Zardozi Karigar']]);
    Category::create(['name' => 'Tailoring', 'slug' => 'tailoring', 'is_active' => true, 'sort_order' => 2,
        'skills' => ['Cutting', 'Stitching', 'Blouse stitching', 'Kurti / suit stitching'],
        'job_titles' => ['Tailor', 'Gents Tailor', 'Blouse Tailor']]);
    Category::flushCache();

    expect(JobProfileMatcher::suggest('Zari')['category'])->toBe('Kadhai / Embroidery')
        ->and(array_slice(JobProfileMatcher::suggest('Gents Tailor')['skills'], 0, 3))->not->toContain('Blouse stitching')
        ->and(JobProfileMatcher::suggest('Blouse Tailor')['skills'][0])->toBe('Blouse stitching');
});
