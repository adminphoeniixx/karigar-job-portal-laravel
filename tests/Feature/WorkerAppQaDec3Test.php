<?php

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\Rupees;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Worker app QA, 3 Dec 2026: the karigar never reads "Rejected", the job
// page keeps the card's distance, and big rupee amounts use Indian commas.

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => 'null']);

    $this->employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $this->worker = User::factory()->create(['role' => UserRole::Worker->value]);
    $this->worker->workerProfile()->create([
        'city' => 'Jaipur', 'state' => 'Rajasthan', 'skills' => ['Tailoring'],
        'latitude' => 26.9124, 'longitude' => 75.7873, 'available' => true,
    ]);

    $this->job = $this->employer->jobListings()->create([
        'title' => 'Tailor', 'description' => 'Boutique', 'category' => 'Tailoring',
        'status' => JobStatus::Active->value, 'vacancies' => 1, 'published_at' => now(),
        'city' => 'Ajmer', 'state' => 'Rajasthan', 'latitude' => 26.4499, 'longitude' => 74.6399,
    ]);
});

it('shows the karigar Applied / Selected / Not selected, never Rejected', function () {
    expect(ApplicationStatus::Rejected->workerLabel())->toBe('Not selected')
        ->and(ApplicationStatus::Accepted->workerLabel())->toBe('Selected')
        ->and(ApplicationStatus::Pending->workerLabel())->toBe('Applied')
        // The employer keeps the plain words.
        ->and(ApplicationStatus::Rejected->label())->toBe('Rejected');

    $this->job->applications()->create(['worker_id' => $this->worker->id, 'status' => ApplicationStatus::Rejected->value]);

    $this->actingAs($this->worker, 'sanctum')
        ->getJson('/api/v1/worker/applications')
        ->assertOk()
        ->assertJsonPath('data.0.status', 'rejected')
        ->assertJsonPath('data.0.status_label', 'Not selected');

    $this->actingAs($this->worker, 'sanctum')
        ->getJson("/api/v1/jobs/{$this->job->id}")
        ->assertOk()
        ->assertJsonPath('meta.application.status_label', 'Not selected');
});

it('sends the distance on the job page, as on the card', function () {
    $km = $this->actingAs($this->worker, 'sanctum')
        ->getJson("/api/v1/jobs/{$this->job->id}")
        ->assertOk()
        ->json('data.distance_km');

    // Jaipur to Ajmer is about 120 km as the crow flies.
    expect($km)->toBeGreaterThan(110)->toBeLessThan(135);

    $this->actingAs($this->worker)
        ->get("/worker/jobs/{$this->job->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('job.distance_km', $km));
});

it('writes rupees with Indian digit grouping', function () {
    expect(Rupees::format(208000))->toBe('₹2,08,000')
        ->and(Rupees::format(23400))->toBe('₹23,400')
        ->and(Rupees::format(999))->toBe('₹999')
        ->and(Rupees::format(12345678.5, 2))->toBe('₹1,23,45,678.50');

    $this->job->update(['wage_min' => 150000, 'wage_max' => 250000, 'wage_type' => 'monthly']);
    expect($this->job->fresh()->wageLabel())->toContain('₹1,50,000')->toContain('₹2,50,000');
});
