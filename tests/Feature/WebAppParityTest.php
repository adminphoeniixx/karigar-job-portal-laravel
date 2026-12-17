<?php

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\JobApplication;
use App\Models\JobInvite;
use App\Models\Review;
use App\Models\User;
use App\Notifications\ApplicationStatusNotification;
use App\Notifications\JobInviteNotification;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

/**
 * QA 17 Dec 2026: what the apps can do and the web panel could not — hire
 * offer, invite, matched karigars, close + share, profile fields, reviews,
 * signed-in devices and deleting an OTP account.
 */
beforeEach(function () {
    config(['scout.driver' => 'null']);
    $this->employer = User::factory()->create(['role' => UserRole::Employer->value, 'name' => 'Naina Kapoor']);
    giveJobPlan($this->employer);
    $this->employer->employerProfile()->create(['company_name' => 'Rare Threads', 'city' => 'Jaipur', 'hiring_as' => 'business']);

    $this->worker = User::factory()->create(['role' => UserRole::Worker->value]);
    $this->profile = $this->worker->workerProfile()->create(['skills' => ['Tailoring'], 'city' => 'Jaipur', 'available' => true, 'experience_years' => 4]);

    $this->job = $this->employer->jobListings()->create([
        'title' => 'Tailor', 'description' => 'Stitching', 'category' => 'Tailoring', 'skills' => ['Tailoring'],
        'city' => 'Jaipur', 'state' => 'Rajasthan', 'vacancies' => 2, 'contact_mode' => 'apply',
        'requires_worker_fee' => false, 'status' => JobStatus::Active,
    ]);
});

it('hires on the web with the salary, joining date and note the app sends', function () {
    Notification::fake();
    $application = JobApplication::create(['job_listing_id' => $this->job->id, 'worker_id' => $this->worker->id, 'status' => ApplicationStatus::Pending]);

    $this->actingAs($this->employer)->patch("/employer/applications/{$application->id}", [
        'status' => 'accepted', 'offered_wage' => 18000, 'start_date' => now()->addWeek()->toDateString(), 'message' => 'Bring Aadhaar',
    ])->assertRedirect();

    $application->refresh();
    expect($application->status)->toBe(ApplicationStatus::Accepted)
        ->and((float) $application->offered_wage)->toBe(18000.0)
        ->and($application->offer_message)->toBe('Bring Aadhaar');
    Notification::assertSentToTimes($this->worker, ApplicationStatusNotification::class, 1);

    // A changed offer tells the karigar again; the same one does not.
    $this->actingAs($this->employer)->patch("/employer/applications/{$application->id}", ['status' => 'accepted', 'offered_wage' => 20000]);
    $this->actingAs($this->employer)->patch("/employer/applications/{$application->id}", ['status' => 'accepted', 'offered_wage' => 20000]);
    expect((float) $application->fresh()->offered_wage)->toBe(20000.0);
    Notification::assertSentToTimes($this->worker, ApplicationStatusNotification::class, 2);

    $this->actingAs($this->employer)->get("/employer/jobs/{$this->job->id}/applicants")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('applications.0.offer.message', 'Bring Aadhaar'));
});

it('lists matched karigars and invites one from the web', function () {
    Notification::fake();

    $this->actingAs($this->employer)->get("/employer/jobs/{$this->job->id}/matches")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('jobs/Matches')
            ->where('workers.0.user_id', $this->worker->id)
            ->where('workers.0.invited', false));

    $this->actingAs($this->employer)->post("/employer/jobs/{$this->job->id}/invite", ['worker_id' => $this->worker->id])
        ->assertRedirect()->assertSessionHas('toast.type', 'success');
    $this->actingAs($this->employer)->post("/employer/jobs/{$this->job->id}/invite", ['worker_id' => $this->worker->id]);

    expect(JobInvite::where('worker_id', $this->worker->id)->count())->toBe(1);
    Notification::assertSentToTimes($this->worker, JobInviteNotification::class, 1);

    // The karigar's profile offers the job, now marked invited.
    $this->actingAs($this->employer)->get("/employer/workers/{$this->profile->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('inviteJobs.0.id', $this->job->id)->where('inviteJobs.0.invited', true));
});

it('refuses an invite to a closed job and lets another employer do nothing', function () {
    $this->actingAs($this->employer)->post("/employer/jobs/{$this->job->id}/close")->assertRedirect();
    expect($this->job->fresh()->status)->toBe(JobStatus::Closed);

    $this->actingAs($this->employer)->post("/employer/jobs/{$this->job->id}/invite", ['worker_id' => $this->worker->id])
        ->assertSessionHas('toast.type', 'error');
    expect(JobInvite::count())->toBe(0);

    $other = User::factory()->create(['role' => UserRole::Employer->value]);
    $this->actingAs($other)->post("/employer/jobs/{$this->job->id}/close")->assertForbidden();
    $this->actingAs($other)->get("/employer/jobs/{$this->job->id}/matches")->assertForbidden();
});

it('saves the contact person, industry and usual karigars on the web profile', function () {
    $this->actingAs($this->employer)->patch('/employer/profile', [
        'name' => 'Naina K', 'company_name' => 'Rare Threads', 'industry' => 'Manufacturing',
        'company_size' => '11–50', 'hiring_categories' => ['Tailor', 'Embroidery'],
    ])->assertSessionHasNoErrors();

    $this->employer->refresh();
    expect($this->employer->name)->toBe('Naina K')
        ->and($this->employer->employerProfile->industry)->toBe('Manufacturing')
        ->and($this->employer->employerProfile->hiring_categories)->toBe(['Tailor', 'Embroidery']);

    $this->actingAs($this->employer)->patch('/employer/profile', ['name' => 'Employer 1720', 'company_name' => 'Rare Threads'])
        ->assertSessionHasErrors('name');
});

it('shows the reviews an account received', function () {
    Review::create(['job_listing_id' => $this->job->id, 'reviewer_id' => $this->worker->id, 'reviewee_id' => $this->employer->id, 'rating' => 4, 'comment' => 'Paid on time']);

    $this->actingAs($this->employer)->get('/reviews')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('reviews/Received')
            ->where('summary.count', 1)
            ->where('reviews.data.0.comment', 'Paid on time')
            ->where('reviews.data.0.job', 'Tailor'));

    $this->actingAs($this->worker)->get('/reviews')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('summary.count', 0));
});

it('lists the phones signed in to the app and signs one out', function () {
    $token = $this->employer->createToken('Pixel 8');
    $theirs = $this->worker->createToken('Redmi');

    $this->actingAs($this->employer)->get('/settings/devices')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('settings/Devices')->has('apps', 1)->where('apps.0.device', 'Pixel 8'));

    $this->actingAs($this->employer)->delete("/settings/devices/app/{$theirs->accessToken->id}")->assertNotFound();
    $this->actingAs($this->employer)->delete("/settings/devices/app/{$token->accessToken->id}")->assertRedirect();

    expect($this->employer->tokens()->count())->toBe(0)
        ->and($this->worker->tokens()->count())->toBe(1);
});

it('deletes an OTP account on the web with a typed DELETE, no password', function () {
    $user = User::factory()->create(['role' => UserRole::Worker->value]);

    $this->actingAs($user)->delete('/settings/profile', ['confirm' => 'nope'])->assertSessionHasErrors('confirm');
    expect(User::find($user->id))->not->toBeNull();

    $this->actingAs($user)->delete('/settings/profile', ['confirm' => 'DELETE'])->assertRedirect('/');
    expect(User::find($user->id))->toBeNull();
});
