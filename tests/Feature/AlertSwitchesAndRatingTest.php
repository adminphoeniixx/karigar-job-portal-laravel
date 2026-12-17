<?php

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\JobApplication;
use App\Models\Review;
use App\Models\User;
use App\Notifications\Channels\FcmChannel;
use App\Notifications\Channels\TemplatedMailChannel;
use App\Notifications\NewApplicationNotification;
use App\Notifications\NewJobNotification;
use Inertia\Testing\AssertableInertia;

/**
 * 17 Dec 2026 app → web check: the apps' alert switches were saved but never
 * obeyed and had no web page; a karigar could rate the employer only in the app.
 */
beforeEach(function () {
    config(['scout.driver' => 'null']);
    $this->employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $this->employer->employerProfile()->create(['company_name' => 'Rare Threads', 'city' => 'Jaipur', 'hiring_as' => 'business']);
    $this->worker = User::factory()->create(['role' => UserRole::Worker->value]);
    $this->worker->workerProfile()->create(['skills' => ['Tailoring'], 'city' => 'Jaipur', 'available' => true]);
    $this->job = $this->employer->jobListings()->create([
        'title' => 'Tailor', 'description' => 'Stitching', 'category' => 'Tailoring',
        'city' => 'Jaipur', 'state' => 'Rajasthan', 'vacancies' => 2, 'status' => JobStatus::Active,
    ]);
});

it('stops the push and email of a switched-off alert but keeps it in the list', function () {
    $application = JobApplication::create(['job_listing_id' => $this->job->id, 'worker_id' => $this->worker->id, 'status' => ApplicationStatus::Pending]);

    expect((new NewApplicationNotification($application))->via($this->employer))->toContain(FcmChannel::class);

    $this->actingAs($this->employer)->patch('/settings/notifications', ['applicant_alerts' => false])->assertRedirect();
    expect((new NewApplicationNotification($application))->via($this->employer->fresh()))->toBe(['database']);

    $this->worker->update(['preferences' => ['job_alerts' => false]]);
    expect((new NewJobNotification($this->job))->via($this->worker->fresh()))
        ->toBe(['database'])
        ->not->toContain(TemplatedMailChannel::class);
});

it('shows the same switches on the web as the app saves, by role', function () {
    $this->actingAs($this->worker)->putJson('/api/v1/preferences', ['message_alerts' => false, 'theme' => 'dark'])->assertOk();

    $this->actingAs($this->worker)->get('/settings/notifications')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('settings/Notifications')
            ->where('role', 'worker')
            ->where('preferences.message_alerts', false)
            ->where('preferences.job_alerts', true));

    // A web change keeps the app's theme.
    $this->actingAs($this->worker)->patch('/settings/notifications', ['job_alerts' => false]);
    expect($this->worker->fresh()->preferences)->toMatchArray(['theme' => 'dark', 'job_alerts' => false, 'message_alerts' => false]);
});

it('lets a hired karigar rate the employer once on the web', function () {
    $application = JobApplication::create(['job_listing_id' => $this->job->id, 'worker_id' => $this->worker->id, 'status' => ApplicationStatus::Accepted]);

    $this->actingAs($this->worker)->get('/worker/applications')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('applications.data.0.can_review', true)
            ->where('applications.data.0.has_reviewed', false));

    $this->actingAs($this->worker)->post("/applications/{$application->id}/review", ['rating' => 4, 'comment' => 'Paid on time'])
        ->assertRedirect();

    expect(Review::where('reviewer_id', $this->worker->id)->where('reviewee_id', $this->employer->id)->value('rating'))->toBe(4);

    $this->actingAs($this->worker)->get('/worker/applications')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('applications.data.0.can_review', false)
            ->where('applications.data.0.has_reviewed', true));
});
