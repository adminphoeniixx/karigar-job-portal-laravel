<?php

use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Api\Employer\WorkerDirectoryController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Karigar Database "Matching skills" (3 Dec 2026): karigars whose craft is
// that of one of the employer's live jobs, or of all of them.

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => 'collection']);
    $this->employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $this->employer->employerProfile()->create(['company_name' => 'Sri Sai', 'city' => 'Jaipur', 'state' => 'Rajasthan']);
    $job = fn (string $title, ?string $category, JobStatus $status = JobStatus::Active) => $this->employer->jobListings()->create([
        'title' => $title, 'category' => $category, 'description' => 'Work', 'status' => $status->value, 'vacancies' => 1,
        'city' => 'Jaipur', 'state' => 'Rajasthan', 'latitude' => 26.85, 'longitude' => 75.81, 'published_at' => now(),
    ]);
    $this->tailor = $job('Blouse Tailor', 'Tailoring');
    $this->embroidery = $job('Machine Embroidery', 'Kadhai / Embroidery');
    $job('Driver', null);
    $job('Old Weaver', 'Weaving', JobStatus::Closed);
});

function matchFilter(array $filters): string
{
    $method = new ReflectionMethod(WorkerDirectoryController::class, 'buildFilterBy');

    return $method->invoke(new WorkerDirectoryController, $filters, null);
}

it('offers the live jobs that have a craft as matching choices', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->getJson('/api/v1/employer/workers')
        ->assertOk()
        ->assertJsonCount(2, 'match_jobs')
        ->assertJsonPath('match_jobs.0.title', 'Machine Embroidery')
        ->assertJsonPath('match_jobs.1.category', 'Tailoring');
});

it('measures distances from the job picked under matching skills', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->getJson('/api/v1/employer/workers?match_job='.$this->tailor->id)
        ->assertOk()
        ->assertJsonPath('origin.job_id', $this->tailor->id);

    $this->actingAs($this->employer, 'sanctum')
        ->getJson('/api/v1/employer/workers?match_job=nonsense')
        ->assertUnprocessable();
});

it('filters on the crafts of the picked job or of every live job', function () {
    expect(matchFilter(['match_crafts' => ['Tailoring']]))->toBe('skills:=[`Tailoring`]')
        ->and(matchFilter(['match_crafts' => ['Kadhai / Embroidery', 'Tailoring']]))->toBe('skills:=[`Kadhai / Embroidery`,`Tailoring`]')
        // A job of another employer's (or one without a craft) matches nobody.
        ->and(matchFilter(['match_crafts' => []]))->toBe('user_id:=[`0`]')
        ->and(matchFilter([]))->toBe('');
});
