<?php

use App\Enums\ApplicationStatus;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config(['scout.driver' => 'null']);
});

it('shows how many applied, were shortlisted and hired on each job', function () {
    $employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $job = $employer->jobListings()->create(['title' => 'Tailor', 'description' => 'Stitching', 'vacancies' => 1, 'status' => 'active']);

    foreach ([
        ['status' => ApplicationStatus::Pending],
        ['status' => ApplicationStatus::Pending, 'shortlisted_at' => now()],
        ['status' => ApplicationStatus::Accepted, 'shortlisted_at' => now()],
        ['status' => ApplicationStatus::Withdrawn],
    ] as $application) {
        $job->applications()->forceCreate(['job_listing_id' => $job->id, 'worker_id' => User::factory()->create(['role' => UserRole::Worker->value])->id, ...$application]);
    }

    $this->actingAs(superAdmin())->get('/admin/jobs')
        ->assertInertia(fn ($page) => $page
            ->where('jobs.data.0.applied', 4)
            ->where('jobs.data.0.shortlisted', 2)
            ->where('jobs.data.0.hired', 1));
});
