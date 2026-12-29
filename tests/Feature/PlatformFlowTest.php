<?php

use App\Enums\JobStatus;
use App\Enums\KycStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\JobListing;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => 'null']);

    $this->worker = User::factory()->create(['role' => UserRole::Worker->value, 'name' => 'Ramesh Worker']);
    $this->employer = User::factory()->create(['role' => UserRole::Employer->value, 'name' => 'Suresh Employer']);
    $this->admin = superAdmin(['name' => 'Admin']);

    $this->plan = Plan::create([
        'name' => 'Pro',
        'slug' => 'pro',
        'price' => 499,
        'currency' => 'INR',
        'interval' => 'monthly',
        'features' => ['job_post_limit' => 10, 'contact_unlock_limit' => 50, 'featured' => true],
        'is_active' => true,
    ]);
});

function giveActiveSubscription(User $employer, Plan $plan): Subscription
{
    return Subscription::create([
        'employer_id' => $employer->id,
        'plan_id' => $plan->id,
        'status' => SubscriptionStatus::Active->value,
        'starts_at' => now(),
        'ends_at' => now()->addMonth(),
    ]);
}

// ───────────────────────── PUBLIC ─────────────────────────

it('renders the landing page', function () {
    $this->get('/')->assertOk();
});

it('routes role login pages to OTP login (email kept for admin)', function () {
    $this->get('/worker/login')->assertRedirect('/worker/otp-login');
    $this->get('/employer/login')->assertRedirect('/employer/otp-login');
    $this->get('/admin/login')->assertOk();
});

it('shows an active job publicly and 404s a draft', function () {
    $active = $this->employer->jobListings()->create([
        'title' => 'Plumber needed', 'description' => 'Fix pipes', 'status' => JobStatus::Active->value, 'vacancies' => 2,
    ]);
    $draft = $this->employer->jobListings()->create([
        'title' => 'Secret draft', 'description' => 'Not public', 'status' => JobStatus::Draft->value, 'vacancies' => 1,
    ]);

    $this->get("/jobs/{$active->id}")->assertOk();
    $this->get("/jobs/{$draft->id}")->assertNotFound();
});

// ───────────────────────── WORKER ─────────────────────────

it('lets a worker view and update profile with an avatar', function () {
    // Images go to the CDN's storage zone over HTTP, not to a local disk.
    Http::fake(['storage.bunnycdn.com/*' => Http::response('', 201)]);

    $this->actingAs($this->worker)->get('/worker/profile')->assertOk();

    $this->actingAs($this->worker)->patch('/worker/profile', [
        'phone' => '+919876543210',
        'skills' => ['Plumbing', 'Electrician'],
        'experience_years' => 5,
        'expected_wage' => 800,
        'wage_type' => 'daily',
        'bio' => 'Experienced worker',
        'city' => 'Jaipur',
        'state' => 'Rajasthan',
        'available' => true,
        'avatar' => UploadedFile::fake()->image('me.jpg'),
    ])->assertRedirect(route('worker.profile.edit'));

    $profile = $this->worker->workerProfile()->first();
    expect($profile->city)->toBe('Jaipur')
        ->and($profile->skills)->toBe(['Plumbing', 'Electrician'])
        ->and($profile->avatar_path)->toStartWith('avatars/');
    Http::assertSent(fn ($request) => $request->method() === 'PUT' && str_ends_with($request->url(), '/'.$profile->avatar_path));
});

it('blocks an employer from the worker profile route', function () {
    $this->actingAs($this->employer)->get('/worker/profile')->assertForbidden();
});

// ───────────────────────── KYC ─────────────────────────

it('lets a worker submit KYC (Aadhaar only) and stores it encrypted & pending', function () {
    Storage::fake('private');

    $this->actingAs($this->worker)->get('/kyc')->assertOk();

    $this->actingAs($this->worker)->post('/kyc', [
        'aadhaar_number' => '234123412346',
        'aadhaar_doc' => UploadedFile::fake()->image('aadhaar.jpg'),
        // Karigars are not asked for a PAN: one sent anyway is ignored.
        'pan_number' => 'ABCDE1234F',
        'pan_doc' => UploadedFile::fake()->image('pan.jpg'),
    ])->assertRedirect(route('kyc.show'));

    $kyc = $this->worker->kyc()->first();
    expect($kyc)->not->toBeNull()
        ->and($kyc->status)->toBe(KycStatus::Pending)
        ->and($kyc->aadhaar_number)->toBe('234123412346') // decrypted via cast
        ->and($kyc->aadhaar_last4)->toBe('2346')
        ->and($kyc->pan_number)->toBeNull()
        ->and($kyc->pan_doc_path)->toBeNull();
    Storage::disk('private')->assertExists($kyc->aadhaar_doc_path);
});

it('rejects invalid KYC input', function () {
    $this->actingAs($this->worker)->post('/kyc', [
        'pan_number' => 'bad',
        'aadhaar_number' => '123',
    ])->assertSessionHasErrors(['aadhaar_number'])
        ->assertSessionDoesntHaveErrors(['pan_number']);
});

// ───────────────────────── EMPLOYER ─────────────────────────

it('lets an employer update the company profile with a logo', function () {
    Http::fake(['storage.bunnycdn.com/*' => Http::response('', 201)]);

    $this->actingAs($this->employer)->get('/employer/profile')->assertOk();

    $this->actingAs($this->employer)->patch('/employer/profile', [
        'company_name' => 'Suresh Builders',
        'phone' => '+911234567890',
        'city' => 'Pune',
        'state' => 'Maharashtra',
        'about' => 'We build things',
        'logo' => UploadedFile::fake()->image('logo.png'),
    ])->assertRedirect(route('employer.profile.edit'));

    $profile = $this->employer->employerProfile()->first();
    expect($profile->company_name)->toBe('Suresh Builders')
        ->and($profile->logo_path)->toStartWith('logos/');
    Http::assertSent(fn ($request) => $request->method() === 'PUT' && str_ends_with($request->url(), '/'.$profile->logo_path));
});

it('shows the subscription pricing page', function () {
    $this->actingAs($this->employer)->get('/subscription')->assertOk();
});

it('opens the job form without a plan and saves a draft, but going live needs a plan', function () {
    // As in the app: the form and drafts are open to every employer.
    Setting::set('first_post_free_enabled', false);

    $this->actingAs($this->employer)->get('/employer/jobs/create')->assertOk();

    $this->actingAs($this->employer)->post('/employer/jobs', [
        'title' => 'Draft without a plan',
        'status' => 'draft',
    ])->assertRedirect();
    expect($this->employer->jobListings()->where('title', 'Draft without a plan')->exists())->toBeTrue();

    $this->actingAs($this->employer)->post('/employer/jobs', [
        'title' => 'Live without a plan',
        'description' => 'Build a wardrobe',
        'category' => 'Carpenter',
        'skills' => ['Woodwork'],
        'wage_min' => 500,
        'wage_max' => 900,
        'wage_type' => 'daily',
        'city' => 'Pune',
        'state' => 'Maharashtra',
        'vacancies' => 1,
        'status' => 'active',
        'contact_designation' => 'Owner',
    ])->assertSessionHas('toast', fn ($toast) => str_contains($toast['message'], 'saved in My Jobs'));
    expect($this->employer->jobListings()->where('title', 'Live without a plan')->sole())
        ->status->toBe(JobStatus::Draft)->published_at->toBeNull();
});

it('lets a subscribed employer post, edit and delete a job', function () {
    giveActiveSubscription($this->employer, $this->plan);

    // Create form reachable
    $this->actingAs($this->employer)->get('/employer/jobs/create')->assertOk();

    // Store
    $this->actingAs($this->employer)->post('/employer/jobs', [
        'title' => 'Carpenter for furniture',
        'description' => 'Build a wardrobe',
        'category' => 'Carpenter',
        'skills' => ['Woodwork'],
        'wage_min' => 500,
        'wage_max' => 900,
        'wage_type' => 'daily',
        'city' => 'Pune',
        'state' => 'Maharashtra',
        'vacancies' => 3,
        'status' => 'active',
        'contact_designation' => 'Owner',
    ])->assertRedirect(route('jobs.index'));

    $job = JobListing::firstWhere('title', 'Carpenter for furniture');
    expect($job)->not->toBeNull()
        ->and($job->employer_id)->toBe($this->employer->id)
        ->and($job->status)->toBe(JobStatus::Active);

    // My Jobs list shows it
    $this->actingAs($this->employer)->get('/employer/jobs')->assertOk();

    // Update (a live job keeps its title)
    $this->actingAs($this->employer)->patch("/employer/jobs/{$job->id}", [
        'title' => 'Carpenter for furniture',
        'description' => 'Build a wardrobe and a table',
        'vacancies' => 5,
        'status' => 'active',
        'contact_designation' => 'Owner',
    ])->assertRedirect(route('jobs.index'));
    expect($job->fresh())->description->toBe('Build a wardrobe and a table')->vacancies->toBe(5);

    // Delete
    $this->actingAs($this->employer)->delete("/employer/jobs/{$job->id}")
        ->assertRedirect(route('jobs.index'));
    expect(JobListing::find($job->id))->toBeNull();
});

it('enforces the plan job-post limit', function () {
    $limited = Plan::create([
        'name' => 'Starter', 'slug' => 'starter', 'price' => 99, 'currency' => 'INR',
        'interval' => 'monthly', 'features' => ['job_post_limit' => 1], 'is_active' => true,
    ]);
    Subscription::create([
        'employer_id' => $this->employer->id, 'plan_id' => $limited->id,
        'status' => SubscriptionStatus::Active->value, 'starts_at' => now(), 'ends_at' => now()->addMonth(),
    ]);

    $this->employer->jobListings()->create([
        'title' => 'First', 'description' => 'x', 'status' => JobStatus::Active->value, 'vacancies' => 1,
    ]);

    $this->actingAs($this->employer)->post('/employer/jobs', [
        'title' => 'Second', 'description' => 'y', 'vacancies' => 1, 'status' => 'active', 'contact_designation' => 'Owner',
    ])->assertSessionHas('toast');

    // Not live, but kept as a draft.
    expect($this->employer->jobListings()->pluck('status', 'title')->all())->toBe(['First' => JobStatus::Active, 'Second' => JobStatus::Draft]);
});

it('stops a worker from posting jobs', function () {
    $this->actingAs($this->worker)->get('/employer/jobs')->assertForbidden();
});

// ───────────────────────── ADMIN ─────────────────────────

it('lets an admin review and approve/reject KYC', function () {
    $kyc = $this->worker->kyc()->create([
        'pan_number' => 'ABCDE1234F',
        'aadhaar_number' => '123412341234',
        'aadhaar_hash' => hash('sha256', '123412341234'),
        'status' => KycStatus::Pending->value,
    ]);

    $this->actingAs($this->admin)->get('/admin/kyc')->assertOk();

    // Approve
    $this->actingAs($this->admin)->post("/admin/kyc/{$kyc->id}/approve")->assertRedirect();
    expect($kyc->fresh()->status)->toBe(KycStatus::Verified)
        ->and($kyc->fresh()->reviewed_by)->toBe($this->admin->id);

    // Reject requires remarks
    $this->actingAs($this->admin)->post("/admin/kyc/{$kyc->id}/reject", [])
        ->assertSessionHasErrors('remarks');
    $this->actingAs($this->admin)->post("/admin/kyc/{$kyc->id}/reject", ['remarks' => 'Blurry document'])
        ->assertRedirect();
    expect($kyc->fresh()->status)->toBe(KycStatus::Rejected)
        ->and($kyc->fresh()->remarks)->toBe('Blurry document');
});

it('blocks non-admins from the admin area', function () {
    $this->actingAs($this->worker)->get('/admin/kyc')->assertForbidden();
    $this->actingAs($this->employer)->get('/admin/kyc')->assertForbidden();
});
