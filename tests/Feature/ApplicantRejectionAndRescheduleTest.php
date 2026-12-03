<?php

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Jobs\ScoreApplication;
use App\Models\JobApplication;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\InterviewScheduledNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

// 3 Dec 2026: the employer sees who rejected an applicant (AI or them) and
// why, can overrule it with Shortlist again, and can move an interview.
// The karigar is never told the reason.

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
    config(['services.ai.key' => null, 'scout.driver' => 'null']);

    $this->employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $this->employer->employerProfile()->create(['company_name' => 'Sri Sai', 'city' => 'Chennai']);
    // A job plan, so the applicants are open to the employer.
    $plan = Plan::create([
        'name' => 'Starter', 'slug' => 'starter', 'type' => Plan::TYPE_JOB, 'price' => 699, 'currency' => 'INR',
        'interval' => 'monthly', 'job_live_days' => 30, 'features' => ['job_post_limit' => 1], 'is_active' => true,
    ]);
    Subscription::create([
        'employer_id' => $this->employer->id, 'plan_id' => $plan->id,
        'status' => SubscriptionStatus::Active->value, 'starts_at' => now(), 'ends_at' => now()->addMonth(),
    ]);
    $this->worker = User::factory()->create(['role' => UserRole::Worker->value]);
    $this->worker->workerProfile()->create(['skills' => ['Weaving'], 'city' => 'Delhi', 'available' => true]);

    $this->job = $this->employer->jobListings()->create([
        'title' => 'Plumber', 'description' => 'Site work', 'category' => 'Plumbing', 'skills' => ['Plumbing', 'Pipe Fitting'],
        'city' => 'Chennai', 'state' => 'Tamil Nadu', 'vacancies' => 1, 'contact_mode' => 'apply',
        'requires_worker_fee' => false, 'status' => JobStatus::Active,
    ]);
    $this->application = JobApplication::create([
        'job_listing_id' => $this->job->id, 'worker_id' => $this->worker->id, 'status' => ApplicationStatus::Pending,
    ]);
});

it('keeps the employer’s reason and note on a reject and shows it on the applicant', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->patchJson("/api/v1/employer/applicants/{$this->application->id}/status", [
            'status' => 'rejected', 'reason' => 'wage_too_high', 'note' => 'Wants ₹30,000',
        ])
        ->assertOk()
        ->assertJsonPath('applicant.rejection.by', 'employer')
        ->assertJsonPath('applicant.rejection.reason', 'wage_too_high')
        ->assertJsonPath('applicant.rejection.label', 'Asks for more pay')
        ->assertJsonPath('applicant.rejection.note', 'Wants ₹30,000');

    // Older app builds send no reason: still a reject, by the employer.
    $other = JobApplication::create(['job_listing_id' => $this->job->id, 'worker_id' => User::factory()->create(['role' => UserRole::Worker->value])->id, 'status' => ApplicationStatus::Pending]);
    $this->actingAs($this->employer, 'sanctum')
        ->patchJson("/api/v1/employer/applicants/{$other->id}/status", ['status' => 'rejected'])
        ->assertOk()
        ->assertJsonPath('applicant.rejection.by', 'employer')
        ->assertJsonPath('applicant.rejection.reason', null);

    $this->actingAs($this->employer, 'sanctum')
        ->patchJson("/api/v1/employer/applicants/{$other->id}/status", ['status' => 'rejected', 'reason' => 'ai_low_match'])
        ->assertUnprocessable();
});

it('marks an AI auto-reject with the match score and lets Shortlist again clear it', function () {
    Setting::set(ScoreApplication::REJECT_ENABLED_KEY, '1');
    Setting::set(ScoreApplication::REJECT_BELOW_KEY, '40');

    dispatch_sync(new ScoreApplication($this->application->id));

    $application = $this->application->fresh();
    expect($application->status)->toBe(ApplicationStatus::Rejected)
        ->and($application->rejected_by)->toBe('ai')
        ->and($application->rejection_reason)->toBe('ai_low_match')
        ->and($application->rejection_note)->toStartWith('AI match '.$application->ai_score.'%');

    $this->actingAs($this->employer, 'sanctum')
        ->postJson("/api/v1/employer/applicants/{$application->id}/shortlist")
        ->assertOk()
        ->assertJsonPath('applicant.stage', 'shortlisted')
        ->assertJsonPath('applicant.rejection', null);

    expect($application->fresh())
        ->rejected_by->toBeNull()
        ->rejection_reason->toBeNull()
        ->rejection_note->toBeNull();
});

it('never shows the karigar why they were rejected', function () {
    $this->application->update(JobApplication::rejectionFields('employer', 'too_far', 'Lives in Delhi'));

    $body = $this->actingAs($this->worker, 'sanctum')
        ->getJson('/api/v1/worker/applications')
        ->assertOk()
        ->getContent();

    expect($body)->not->toContain('too_far')
        ->not->toContain('Lives in Delhi')
        ->not->toContain('rejection');
});

it('tells the karigar the old and new time when an interview is moved, and re-arms the reminder', function () {
    $api = fn (string $at) => $this->actingAs($this->employer, 'sanctum')
        ->postJson("/api/v1/employer/applicants/{$this->application->id}/interview", ['interview_at' => $at, 'mode' => 'site']);

    $api('2027-01-10 11:00:00')->assertOk()->assertJsonPath('message', 'Interview invite sent.');
    $this->application->update(['interview_reminded_at' => now()]);

    $api('2027-01-12 15:30:00')
        ->assertOk()
        ->assertJsonPath('message', 'Interview rescheduled. The karigar has been told the new time.')
        ->assertJsonPath('applicant.interview.at_label', '12 Jan 2027, 3:30 PM');

    expect($this->application->fresh()->interview_reminded_at)->toBeNull();

    Notification::assertSentTo($this->worker, InterviewScheduledNotification::class, function ($n) {
        if ($n->previousAt === null) {
            return false;
        }
        $data = $n->toArray($this->worker);

        return $data['rescheduled'] === true
            && str_contains($data['message'], 'moved from 10 Jan, 11:00 AM to 12 Jan, 3:30 PM');
    });
});

it('does the same on the web panel: reason on reject, rejection on the page, schedule and move', function () {
    $this->actingAs($this->employer)
        ->patch("/employer/applications/{$this->application->id}", ['status' => 'rejected', 'reason' => 'too_far', 'note' => 'Lives in Delhi'])
        ->assertRedirect();

    expect($this->application->fresh())
        ->rejected_by->toBe('employer')
        ->rejection_reason->toBe('too_far')
        ->rejection_note->toBe('Lives in Delhi');

    $this->actingAs($this->employer)
        ->get("/employer/jobs/{$this->job->id}/applicants")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('applications.0.rejection.by', 'employer')
            ->where('applications.0.rejection.reason', 'too_far')
            ->where('applications.0.rejection.note', 'Lives in Delhi'));

    // Shortlist again clears it, as in the app.
    $this->actingAs($this->employer)->post("/employer/applications/{$this->application->id}/shortlist")->assertRedirect();
    expect($this->application->fresh()->rejection_reason)->toBeNull();

    $this->actingAs($this->employer)
        ->post("/employer/applications/{$this->application->id}/interview", ['interview_at' => '2027-02-01 10:00', 'mode' => 'site', 'note' => 'Gate 2'])
        ->assertRedirect()
        ->assertSessionHas('toast.message', 'Interview invite sent.');
    $this->actingAs($this->employer)
        ->post("/employer/applications/{$this->application->id}/interview", ['interview_at' => '2027-02-03 16:00', 'mode' => 'phone'])
        ->assertSessionHas('toast.message', 'Interview rescheduled. The karigar has been told the new time.');

    $this->actingAs($this->employer)
        ->get("/employer/jobs/{$this->job->id}/applicants")
        ->assertInertia(fn ($page) => $page
            ->where('applications.0.interview.at_input', '2027-02-03T16:00')
            ->where('applications.0.interview.mode', 'phone'));

    Notification::assertSentTo($this->worker, InterviewScheduledNotification::class, fn ($n) => $n->previousAt !== null);

    $this->actingAs($this->employer)
        ->post("/employer/applications/{$this->application->id}/interview", ['interview_at' => '2020-01-01 10:00', 'mode' => 'site'])
        ->assertSessionHasErrors('interview_at');

    $this->actingAs($this->employer)->delete("/employer/applications/{$this->application->id}/interview")->assertRedirect();
    expect($this->application->fresh()->interview_at)->toBeNull();
});
