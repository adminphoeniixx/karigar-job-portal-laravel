<?php

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\JobApplication;
use App\Models\JobListing;
use App\Models\User;
use App\Notifications\InterviewCancelledNotification;
use App\Services\InterviewScheduling;
use App\Support\NotificationTitle;
use App\Support\Rupees;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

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

// Second QA round, 3 Dec 2026.

it('tells the karigar when an interview is cancelled', function () {
    Notification::fake();
    $employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $worker = User::factory()->create(['role' => UserRole::Worker->value]);
    $job = $employer->jobListings()->create([
        'title' => 'Blouse Tailor', 'description' => 'Work', 'category' => 'Tailoring', 'city' => 'Jaipur',
        'vacancies' => 1, 'status' => JobStatus::Active,
    ]);
    $application = JobApplication::create([
        'job_listing_id' => $job->id, 'worker_id' => $worker->id, 'status' => ApplicationStatus::Pending,
        'interview_at' => '2026-12-22 16:00:00', 'interview_mode' => 'site',
    ]);

    InterviewScheduling::cancel($application);

    Notification::assertSentTo($worker, InterviewCancelledNotification::class, function ($n) use ($worker) {
        $data = $n->toArray($worker);

        return $data['type'] === 'application.interview_cancelled'
            && str_contains($data['message'], '22 Dec, 4:00 PM')
            && $data['title'] === 'Interview cancelled';
    });

    // Nothing booked: nothing to tell.
    InterviewScheduling::cancel($application->fresh());
    Notification::assertSentToTimes($worker, InterviewCancelledNotification::class, 1);
});

it('sends the interview mode in words to the app and the web page', function () {
    $employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $worker = User::factory()->create(['role' => UserRole::Worker->value]);
    $job = $employer->jobListings()->create([
        'title' => 'Blouse Tailor', 'description' => 'Work', 'category' => 'Tailoring', 'city' => 'Jaipur',
        'vacancies' => 1, 'status' => JobStatus::Active,
    ]);
    JobApplication::create([
        'job_listing_id' => $job->id, 'worker_id' => $worker->id, 'status' => ApplicationStatus::Pending,
        'interview_at' => '2026-12-20 11:30:00', 'interview_mode' => 'site', 'interview_note' => 'Gate 2',
    ]);

    $this->actingAs($worker, 'sanctum')->getJson('/api/v1/worker/applications')
        ->assertOk()
        ->assertJsonPath('data.0.interview.mode_label', 'In person, at the workplace')
        ->assertJsonPath('data.0.interview.at_label', '20 Dec 2026, 11:30 AM');

    $this->actingAs($worker)->get('/worker/applications')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('applications.data.0.interview.mode', 'site')
            ->where('applications.data.0.interview.note', 'Gate 2'));
});

it('gives every alert a title, old ones too', function () {
    expect(NotificationTitle::for(['type' => 'application.rejected']))->toBe('Not selected this time')
        ->and(NotificationTitle::for(['type' => 'chat.message', 'sender' => 'Sri Sai']))->toBe('Sri Sai')
        ->and(NotificationTitle::for(['type' => 'application.interview', 'rescheduled' => true]))->toBe('Interview time changed')
        ->and(NotificationTitle::for(['type' => 'x', 'title' => 'Stored']))->toBe('Stored')
        ->and(NotificationTitle::for(['type' => 'unknown']))->toBeNull();
});

it('treats "Freshers welcome" as open to everyone', function () {
    $job = new JobListing(['experience_min' => 0, 'experience_max' => null]);

    expect($job->experienceLabel())->toBe('Freshers welcome')
        ->and($job->experienceLevel())->toBe('any');
});
