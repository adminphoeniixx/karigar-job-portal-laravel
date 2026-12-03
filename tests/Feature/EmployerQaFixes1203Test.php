<?php

use App\Enums\JobStatus;
use App\Enums\KycStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\ContactEmailVerification;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\KarigarLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

// Phone QA of the employer app, 3 Dec 2026: what the server now gives the
// app so the job form, the Karigar Database and Home stop guessing.

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => null, 'services.ai.key' => null]);
    $this->employer = User::factory()->create(['role' => UserRole::Employer->value, 'name' => 'Ramesh Kumar']);
    $this->employer->employerProfile()->create(['company_name' => 'Sri Sai', 'city' => 'Chennai', 'state' => 'Tamil Nadu', 'latitude' => 13.08, 'longitude' => 80.27]);
});

it('starts a new job with the last job’s contact and the plan’s live days', function () {
    $plan = Plan::create([
        'name' => 'Starter', 'slug' => 'starter', 'type' => Plan::TYPE_JOB, 'price' => 699, 'currency' => 'INR',
        'interval' => 'monthly', 'job_live_days' => 30, 'features' => ['job_post_limit' => 1], 'is_active' => true,
    ]);
    Subscription::create([
        'employer_id' => $this->employer->id, 'plan_id' => $plan->id,
        'status' => SubscriptionStatus::Active->value, 'starts_at' => now(), 'ends_at' => now()->addMonth(),
    ]);

    // Nothing posted yet: the account's name and company.
    $this->actingAs($this->employer, 'sanctum')->getJson('/api/v1/employer/jobs/form-options')
        ->assertOk()
        ->assertJsonPath('job_live_days', 30)
        ->assertJsonPath('default_expires_at', now()->addDays(30)->toDateString())
        ->assertJsonPath('contact_defaults.name', 'Ramesh Kumar')
        ->assertJsonPath('contact_defaults.company', 'Sri Sai')
        // The account's own email, verified at sign-up, needs no code again.
        ->assertJsonPath('contact_defaults.email', $this->employer->email)
        ->assertJsonPath('contact_defaults.email_verified', true);

    $this->employer->jobListings()->create([
        'title' => 'Tailor', 'description' => 'Stitching', 'status' => JobStatus::Draft->value, 'vacancies' => 1,
        'city' => 'Jaipur', 'state' => 'Rajasthan', 'contact_name' => 'Suresh', 'contact_designation' => 'Manager',
        'contact_company' => 'Sri Sai Textiles', 'contact_email' => 'hr@srisai.test', 'contact_address' => '12 MI Road, Jaipur',
    ]);
    ContactEmailVerification::create(['user_id' => $this->employer->id, 'email' => 'hr@srisai.test', 'verified_at' => now()]);

    $this->actingAs($this->employer, 'sanctum')->getJson('/api/v1/employer/jobs/form-options')
        ->assertJsonPath('contact_defaults', [
            'name' => 'Suresh', 'designation' => 'Manager', 'company' => 'Sri Sai Textiles',
            'email' => 'hr@srisai.test', 'email_verified' => true, 'address' => '12 MI Road, Jaipur',
        ]);
});

it('hands the AI draft every detail the form has', function () {
    config(['services.ai.key' => 'test-key']);
    Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode(['suggestions' => ['One.', 'Two.']])]]]])]);

    $this->actingAs($this->employer, 'sanctum')
        ->getJson('/api/v1/employer/jobs/suggest-description?'.http_build_query([
            'title' => 'Tailor',
            'details' => ['Shift: Day shift, 9:00 AM – 6:00 PM', 'Monthly pay: ₹15,000 – ₹20,000'],
        ]))
        ->assertOk()
        ->assertJsonCount(2, 'suggestions');

    Http::assertSent(fn ($request) => str_contains($request->data()['messages'][1]['content'], 'Shift: Day shift, 9:00 AM – 6:00 PM')
        && str_contains($request->data()['messages'][1]['content'], '₹15,000 – ₹20,000'));
});

it('measures the Karigar Database from the newest live job, not the office', function () {
    expect(KarigarLocation::directoryOrigin($this->employer)['job_id'])->toBeNull();

    $job = $this->employer->jobListings()->create([
        'title' => 'Tailor', 'description' => 'Stitching', 'status' => JobStatus::Active->value, 'vacancies' => 1,
        'city' => 'Jaipur', 'state' => 'Rajasthan', 'area' => 'Malviya Nagar', 'latitude' => 26.85, 'longitude' => 75.81,
        'published_at' => now(),
    ]);

    $origin = KarigarLocation::directoryOrigin($this->employer);
    expect($origin['point'])->toBe([26.85, 75.81])
        ->and($origin['job_id'])->toBe($job->id)
        ->and($origin['label'])->toBe('Tailor · Malviya Nagar, Jaipur');

    // A point the app sends wins.
    expect(KarigarLocation::directoryOrigin($this->employer, [12.0, 77.0])['point'])->toBe([12.0, 77.0]);
});

it('tells Home the KYC state and the first day', function () {
    $this->actingAs($this->employer, 'sanctum')->getJson('/api/v1/employer/dashboard')
        ->assertJsonPath('stats.kyc_status', 'not_started')
        ->assertJsonPath('stats.first_day', true);

    $this->employer->kyc()->create(['status' => KycStatus::Pending->value]);
    $this->employer->forceFill(['created_at' => now()->subDays(3)])->save();

    $this->actingAs($this->employer->fresh(), 'sanctum')->getJson('/api/v1/employer/dashboard')
        ->assertJsonPath('stats.kyc_status', 'pending')
        ->assertJsonPath('stats.first_day', false);
});

it('says "/ month", not "/ monthly"', function () {
    $job = $this->employer->jobListings()->create([
        'title' => 'Tailor', 'description' => 'x', 'status' => JobStatus::Draft->value, 'vacancies' => 1,
        'city' => 'Jaipur', 'state' => 'Rajasthan', 'wage_min' => 15000, 'wage_max' => 20000, 'wage_type' => 'monthly',
    ]);

    expect($job->wageLabel())->toBe('₹15,000 – ₹20,000 / month');
});
