<?php

use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\JobListing;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

/**
 * QA 17 Dec 2026: the landing page said "Employer 1720" under a job instead
 * of the company, and no company profile was shown anywhere. Also: the
 * public pages now say the first job post is free.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => 'null']);
    $this->employer = User::factory()->create(['role' => UserRole::Employer->value, 'name' => 'Employer 1720']);
    $this->employer->employerProfile()->create([
        'company_name' => 'Noida Stitch House', 'hiring_as' => 'business', 'industry' => 'Manufacturing',
        'company_size' => '11–50', 'about' => 'We make ladies suits.', 'area' => 'Sector 63', 'city' => 'Noida',
        'state' => 'Uttar Pradesh', 'phone' => '9876500000', 'gstin' => '09AAACH7409R1ZZ', 'address' => '12 Industrial Lane',
    ]);
});

function companyJob(User $employer, array $extra = []): JobListing
{
    return $employer->jobListings()->create([
        'title' => 'Ladies Tailor', 'description' => 'Stitching work', 'category' => 'Tailoring',
        'skills' => ['Stitching'], 'city' => 'Noida', 'state' => 'Uttar Pradesh', 'vacancies' => 1,
        'wage_min' => 15000, 'wage_max' => 22000, 'contact_mode' => 'apply',
        'requires_worker_fee' => false, 'status' => JobStatus::Active, ...$extra,
    ]);
}

it('shows the company name, not the account name, on a public job', function () {
    $job = companyJob($this->employer);

    $this->get("/jobs/{$job->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('job.employer.company_name', 'Noida Stitch House')
            ->where('company.name', 'Noida Stitch House')
            ->where('company.industry', 'Manufacturing')
            ->where('company.open_jobs', 1)
            ->where('company.location_label', 'Sector 63, Noida, Uttar Pradesh')
            ->missing('company.phone')
            ->missing('company.gstin')
            ->missing('job.employer.employer_profile'));
});

it('falls back to the person\'s name when there is no company name', function () {
    $this->employer->employerProfile->update(['company_name' => null]);
    $job = companyJob($this->employer);

    $this->get("/jobs/{$job->id}")
        ->assertInertia(fn ($page) => $page->where('job.employer.company_name', 'Employer 1720'));
});

it('opens a company page with its open jobs only, and nothing private', function () {
    companyJob($this->employer);
    companyJob($this->employer, ['title' => 'Old job', 'status' => JobStatus::Closed]);

    $response = $this->get("/companies/{$this->employer->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('companies/Show')
            ->where('company.name', 'Noida Stitch House')
            ->has('jobs.data', 1)
            ->where('jobs.data.0.title', 'Ladies Tailor'));

    expect($response->getContent())
        ->not->toContain('9876500000')
        ->not->toContain('09AAACH7409R1ZZ')
        ->not->toContain('12 Industrial Lane');
});

it('has no company page for a karigar or a missing id', function () {
    $worker = User::factory()->create(['role' => UserRole::Worker->value]);

    $this->get("/companies/{$worker->id}")->assertNotFound();
    $this->get('/companies/999999')->assertNotFound();
    $this->get('/companies/abc')->assertNotFound();
});

it('gives the worker app the company on the job and its own page', function () {
    $job = companyJob($this->employer);
    Sanctum::actingAs(User::factory()->create(['role' => UserRole::Worker->value]));

    $this->getJson("/api/v1/jobs/{$job->id}")
        ->assertOk()
        ->assertJsonPath('data.employer.name', 'Noida Stitch House')
        ->assertJsonPath('meta.company.name', 'Noida Stitch House')
        ->assertJsonPath('meta.company.open_jobs', 1)
        ->assertJsonMissingPath('meta.company.phone');

    $this->getJson("/api/v1/companies/{$this->employer->id}")
        ->assertOk()
        ->assertJsonPath('company.name', 'Noida Stitch House')
        ->assertJsonPath('company.about', 'We make ladies suits.')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.employer.name', 'Noida Stitch House');
});

it('says the first job post is free only while the admin switch is on and it is unused', function () {
    $this->get('/')->assertInertia(fn ($page) => $page->where('firstPostFree', true));
    $this->get('/pricing')->assertInertia(fn ($page) => $page->where('firstPostFree', true));

    // An employer who already spent it is not told again.
    $this->employer->employerProfile->update(['free_post_used_at' => now()]);
    $this->actingAs($this->employer)->get('/pricing')->assertInertia(fn ($page) => $page->where('firstPostFree', false));

    auth()->logout();
    Setting::set('first_post_free_enabled', '0');
    $this->get('/')->assertInertia(fn ($page) => $page->where('firstPostFree', false));
});
