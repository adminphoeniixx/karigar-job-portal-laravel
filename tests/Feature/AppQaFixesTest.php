<?php

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Api\Employer\WorkerDirectoryController;
use App\Models\JobApplication;
use App\Models\User;
use App\Notifications\ApplicationStatusNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => 'null']);

    $this->employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $this->worker = User::factory()->create(['role' => UserRole::Worker->value]);
    $this->worker->workerProfile()->create(['city' => 'Chennai', 'state' => 'Tamil Nadu']);

    $this->job = $this->employer->jobListings()->create([
        'title' => 'Tailor', 'description' => 'Boutique', 'category' => 'Tailoring',
        'status' => JobStatus::Active->value, 'vacancies' => 1,
        'address' => '12 Anna Salai, Chennai', 'city' => 'Chennai', 'state' => 'Tamil Nadu',
    ]);
});

it('names the city once in the offer address', function () {
    expect(JobApplication::fullAddress('12 Anna Salai, Chennai', 'Chennai', 'Tamil Nadu'))
        ->toBe('12 Anna Salai, Chennai, Tamil Nadu')
        ->and(JobApplication::fullAddress('Plot 4', 'Kanpur Nagar', 'Uttar Pradesh'))
        ->toBe('Plot 4, Kanpur Nagar, Uttar Pradesh')
        ->and(JobApplication::fullAddress(null, 'Chennai', 'Tamil Nadu'))
        ->toBe('Chennai, Tamil Nadu')
        ->and(JobApplication::fullAddress(null, null, null))
        ->toBeNull();
});

it('never tells the karigar "rejected" in the alert (QA 3 Dec 2026)', function () {
    $application = $this->job->applications()->create([
        'worker_id' => $this->worker->id,
        'status' => ApplicationStatus::Rejected->value,
    ]);

    $data = (new ApplicationStatusNotification($application))->toArray($this->worker);

    expect($data['title'])->toBe('Not selected this time')
        ->and($data['message'])->toBe('Your application for "Tailor" was not selected this time. Keep applying, new jobs come in every day.')
        ->and(strtolower($data['title'].$data['message']))->not->toContain('reject');
});

it('tells the worker app when an applied job is closed', function () {
    $this->job->applications()->create([
        'worker_id' => $this->worker->id,
        'status' => ApplicationStatus::Pending->value,
    ]);

    $this->actingAs($this->worker, 'sanctum')
        ->getJson('/api/v1/worker/applications')
        ->assertOk()
        ->assertJsonPath('data.0.job.closed', false);

    $this->job->update(['status' => JobStatus::Closed->value]);

    $this->actingAs($this->worker, 'sanctum')
        ->getJson('/api/v1/worker/applications')
        ->assertJsonPath('data.0.job.closed', true);
});

it('gives search results their distance from the karigar\'s pin', function () {
    config(['scout.driver' => 'collection']);
    $this->worker->workerProfile->update(['latitude' => 13.0827, 'longitude' => 80.2707]);
    $this->job->update(['latitude' => 13.0827, 'longitude' => 80.3707]);

    $row = $this->actingAs($this->worker, 'sanctum')
        ->getJson('/api/v1/jobs?q=Tailor')
        ->assertOk()
        ->json('data.0');

    expect($row['id'])->toBe($this->job->id)
        ->and($row['distance_km'])->toBeGreaterThan(10.5)->toBeLessThan(11.5);
});

it('clears an upcoming interview when the karigar is hired', function () {
    $application = $this->job->applications()->create([
        'worker_id' => $this->worker->id,
        'status' => ApplicationStatus::Pending->value,
        'interview_at' => now()->addDays(3),
        'interview_mode' => 'site',
        'interview_note' => 'Bring tools',
    ]);

    $this->actingAs($this->employer, 'sanctum')
        ->patchJson("/api/v1/employer/applicants/{$application->id}/status", ['status' => 'accepted', 'offered_wage' => 20000])
        ->assertOk();

    expect($application->fresh())
        ->status->toBe(ApplicationStatus::Accepted)
        ->interview_at->toBeNull()
        ->interview_note->toBeNull();
});

it('keeps an existing account\'s name when its number joins a team', function () {
    $existing = User::factory()->create(['role' => UserRole::Employer->value, 'name' => 'Lakshmi (Recruiter)', 'phone' => '9811122233']);

    $this->actingAs($this->employer, 'sanctum')
        ->postJson('/api/v1/employer/team', ['name' => 'Someone Else', 'phone' => '9811122233', 'role' => 'recruiter'])
        ->assertCreated();

    expect($existing->fresh()->name)->toBe('Lakshmi (Recruiter)');
});

it('does not notify the karigar again when an already-hired applicant is hired again', function () {
    Notification::fake();
    // Shortlisted, so the applicant is open without a plan.
    $application = $this->job->applications()->create([
        'worker_id' => $this->worker->id,
        'status' => ApplicationStatus::Pending->value,
        'shortlisted_at' => now(),
    ]);
    $hire = fn (array $extra = []) => $this->actingAs($this->employer, 'sanctum')
        ->patchJson("/api/v1/employer/applicants/{$application->id}/status", ['status' => 'accepted', 'offered_wage' => 16000, ...$extra])
        ->assertOk();

    $hire();
    $hire();
    Notification::assertSentToTimes($this->worker, ApplicationStatusNotification::class, 1);

    // A changed offer is news, so that one still goes out.
    $hire(['offered_wage' => 18000]);
    Notification::assertSentToTimes($this->worker, ApplicationStatusNotification::class, 2);
});

it('shows karigars the company name of the employer on their applications', function () {
    $this->employer->employerProfile()->create(['company_name' => 'Sri Sai Constructions']);
    $this->job->applications()->create([
        'worker_id' => $this->worker->id,
        'status' => ApplicationStatus::Pending->value,
    ]);

    $rows = $this->actingAs($this->worker, 'sanctum')
        ->getJson('/api/v1/worker/applications')
        ->assertOk()
        ->json('data');

    expect($rows[0]['job']['employer']['name'])->toBe('Sri Sai Constructions');
});

it('lists karigars nearest first when nothing was searched', function () {
    $sortBy = fn (array $filters) => (fn () => $this->buildSortBy($filters))
        ->call(new WorkerDirectoryController);
    $point = ['latitude' => 13.08, 'longitude' => 80.27];

    expect($sortBy($point))->toStartWith('location(')
        ->and($sortBy($point + ['q' => 'tailor']))->toBe('')
        ->and($sortBy($point + ['sort' => 'rating']))->toBe('rating:desc')
        ->and($sortBy([]))->toBe('');
});
