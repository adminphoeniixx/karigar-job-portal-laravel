<?php

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\Conversation;
use App\Models\JobApplication;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\ApplicationStatusNotification;
use App\Notifications\InterviewScheduledNotification;
use App\Notifications\JobInviteNotification;
use App\Notifications\Messages\FcmMessage;
use App\Notifications\NewMessageNotification;
use App\Services\ResumeStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->employer = User::factory()->create(['role' => UserRole::Employer->value]);
    giveJobPlan($this->employer);
    $this->employer->employerProfile()->create(['company_name' => 'Sri Sai Constructions', 'city' => 'Chennai']);

    $this->worker = User::factory()->create(['role' => UserRole::Worker->value]);
    $this->worker->workerProfile()->create([
        'skills' => ['Plumbing'],
        'city' => 'Chennai',
        'available' => true,
        'experience_years' => 5,
    ]);

    $this->job = $this->employer->jobListings()->create([
        'title' => 'Plumber for apartment project',
        'description' => 'Site work',
        'category' => 'Plumbing',
        'skills' => ['Plumbing'],
        'city' => 'Chennai',
        'state' => 'Tamil Nadu',
        'vacancies' => 3,
        'experience_min' => 1,
        'contact_mode' => 'apply',
        'requires_worker_fee' => false,
        'status' => JobStatus::Active,
    ]);
});

function applyToJob(): JobApplication
{
    return JobApplication::create([
        'job_listing_id' => test()->job->id,
        'worker_id' => test()->worker->id,
        'status' => ApplicationStatus::Pending,
    ]);
}

it('accepts the post-job fields the app sends', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->postJson('/api/v1/employer/jobs', [
            'title' => 'Electrician needed',
            'description' => 'Wiring for a new floor',
            'vacancies' => 2,
            'experience_min' => 3,
            'shift' => 'flexible',
            'contact_mode' => 'apply',
            'requires_worker_fee' => false,
            'status' => 'active',
        ])
        ->assertCreated()
        ->assertJsonPath('job.experience_min', 3)
        ->assertJsonPath('job.shift', 'flexible');
});

it('saves the registration wizard fields on the business profile', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->patchJson('/api/v1/employer/profile', [
            'hiring_as' => 'business',
            'industry' => 'Construction & Real Estate',
            'company_size' => '11–50',
            'hiring_categories' => ['Plumbing', 'Electrical'],
        ])
        ->assertOk()
        ->assertJsonPath('data.hiring_as', 'business')
        ->assertJsonPath('data.company_size', '11–50')
        ->assertJsonPath('data.hiring_categories.1', 'Electrical');
});

it('schedules an interview and moves the applicant into the interview stage', function () {
    Notification::fake();
    $application = applyToJob();

    $this->actingAs($this->employer, 'sanctum')
        ->postJson("/api/v1/employer/applicants/{$application->id}/interview", [
            'interview_at' => now()->addDay()->toIso8601String(),
            'mode' => 'site',
            'note' => 'Report to gate 2',
        ])
        ->assertOk()
        ->assertJsonPath('applicant.stage', 'interview');

    Notification::assertSentTo($this->worker, InterviewScheduledNotification::class);

    $this->actingAs($this->employer, 'sanctum')
        ->getJson("/api/v1/employer/jobs/{$this->job->id}/applicants?stage=interview")
        ->assertOk()
        ->assertJsonPath('counts.interview', 1)
        ->assertJsonPath('counts.pending', 0);
});

it('cancels an interview back to the shortlisted stage', function () {
    Notification::fake();
    $application = applyToJob();

    $this->actingAs($this->employer, 'sanctum')
        ->postJson("/api/v1/employer/applicants/{$application->id}/interview", [
            'interview_at' => now()->addDay()->toIso8601String(),
            'mode' => 'phone',
        ])->assertOk();

    $this->actingAs($this->employer, 'sanctum')
        ->deleteJson("/api/v1/employer/applicants/{$application->id}/interview")
        ->assertOk()
        ->assertJsonPath('applicant.stage', 'shortlisted');
});

it('stores the hire sheet offer when accepting an applicant', function () {
    Notification::fake();
    $application = applyToJob();

    $this->actingAs($this->employer, 'sanctum')
        ->patchJson("/api/v1/employer/applicants/{$application->id}/status", [
            'status' => 'accepted',
            'offered_wage' => 900,
            'start_date' => '2026-08-05',
            'message' => 'Report by 9 AM',
        ])
        ->assertOk()
        ->assertJsonPath('applicant.stage', 'hired')
        ->assertJsonPath('applicant.offer.start_date', '2026-08-05')
        ->assertJsonPath('applicant.offer.message', 'Report by 9 AM');

    expect((float) $application->fresh()->offered_wage)->toBe(900.0);
});

it('sends the hired worker the offer: pay, start date, note, address and a number to call', function () {
    Notification::fake();
    $this->employer->employerProfile->update(['phone' => '9000000555']);
    $this->job->update(['address' => '12 Anna Salai']);
    $application = applyToJob();

    $this->actingAs($this->employer, 'sanctum')
        ->patchJson("/api/v1/employer/applicants/{$application->id}/status", [
            'status' => 'accepted', 'offered_wage' => 23400, 'start_date' => '2026-10-12', 'message' => 'Report by 9 AM',
        ])
        ->assertOk();

    Notification::assertSentTo($this->worker, ApplicationStatusNotification::class, function ($notification) {
        $push = $notification->toFcm($this->worker);
        $data = $notification->toArray($this->worker);

        return $data['title'] === 'You\'re hired! 🎉'
            && $data['message'] === 'Sri Sai Constructions hired you for "Plumber for apartment project". ₹23,400 / month · Joining 12 Oct 2026'
            && $data['offer']['contact_phone'] === '9000000555'
            && $push instanceof FcmMessage;
    });

    $this->actingAs($this->worker, 'sanctum')
        ->getJson('/api/v1/worker/applications')
        ->assertOk()
        ->assertJsonPath('data.0.offer.wage_label', '₹23,400 / month')
        ->assertJsonPath('data.0.offer.start_date', '2026-10-12')
        ->assertJsonPath('data.0.offer.start_date_label', '12 Oct 2026')
        ->assertJsonPath('data.0.offer.message', 'Report by 9 AM')
        ->assertJsonPath('data.0.offer.employer_name', 'Sri Sai Constructions')
        ->assertJsonPath('data.0.offer.address', '12 Anna Salai, Chennai, Tamil Nadu')
        ->assertJsonPath('data.0.offer.contact_phone', '9000000555');
});

it('gives the hired worker the job\'s call contact over the employer\'s number', function () {
    $this->job->update(['contact_mode' => 'call', 'contact_phone' => '9000000777', 'contact_name' => 'Ramesh']);
    $application = applyToJob();
    $application->update(['status' => ApplicationStatus::Accepted]);

    expect($application->fresh()->offerForWorker())
        ->toMatchArray(['contact_name' => 'Ramesh', 'contact_phone' => '9000000777', 'wage' => null, 'message' => null]);

    $application->update(['status' => ApplicationStatus::Pending]);
    expect($application->fresh()->offerForWorker())->toBeNull();
});

it('suggests matched workers and invites them once', function () {
    Notification::fake();

    $this->actingAs($this->employer, 'sanctum')
        ->getJson("/api/v1/employer/jobs/{$this->job->id}/matches")
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('workers.0.user_id', $this->worker->id)
        ->assertJsonPath('workers.0.invited', false);

    $this->actingAs($this->employer, 'sanctum')
        ->postJson("/api/v1/employer/jobs/{$this->job->id}/invite", ['worker_id' => $this->worker->id])
        ->assertCreated();

    Notification::assertSentTo($this->worker, JobInviteNotification::class);

    // Second invite is a no-op, not a duplicate.
    $this->actingAs($this->employer, 'sanctum')
        ->postJson("/api/v1/employer/jobs/{$this->job->id}/invite", ['worker_id' => $this->worker->id])
        ->assertOk();

    expect($this->job->invites()->count())->toBe(1);
});

it('drops applicants who already applied out of the matches list', function () {
    applyToJob();

    $this->actingAs($this->employer, 'sanctum')
        ->getJson("/api/v1/employer/jobs/{$this->job->id}/matches")
        ->assertOk()
        ->assertJsonPath('total', 0);
});

it('shows a Buy Database card instead of contact credits', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->getJson('/api/v1/employer/dashboard')
        ->assertOk()
        ->assertJsonMissingPath('credits')
        // The test job plan opens 1,000 contacts and does not meter unlocks.
        ->assertJsonPath('database.active', true)
        ->assertJsonPath('database.plan_type', 'job')
        ->assertJsonPath('database.contacts', 1000)
        ->assertJsonPath('database.unlocks_remaining', null);

    $this->employer->subscriptions()->delete();

    $this->actingAs($this->employer, 'sanctum')
        ->getJson('/api/v1/employer/dashboard')
        ->assertJsonPath('database.active', false)
        ->assertJsonPath('database.cta', 'Buy Database');

    $this->actingAs($this->employer, 'sanctum')
        ->getJson('/api/v1/employer/plans')
        ->assertOk()
        ->assertJsonMissingPath('credit_packs')
        ->assertJsonMissingPath('boost_tiers')
        ->assertJsonStructure(['plans', 'unlocks', 'database', 'payment' => ['configured', 'gst_percent']]);
});

it('no longer sells credit top-ups or boosts', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->postJson('/api/v1/employer/credits/top-up', ['pack' => 'topup_25'])
        ->assertNotFound();

    $this->actingAs($this->employer, 'sanctum')
        ->postJson("/api/v1/employer/jobs/{$this->job->id}/boost", ['tier' => 'standard'])
        ->assertNotFound();
});

it('counts a job view for the funnel', function () {
    $this->actingAs($this->worker, 'sanctum')
        ->getJson("/api/v1/jobs/{$this->job->id}")
        ->assertOk();

    $this->actingAs($this->employer, 'sanctum')
        ->getJson("/api/v1/employer/jobs/{$this->job->id}")
        ->assertOk()
        ->assertJsonPath('data.stats.views', 1);
});

it('lets an employer chat with an applicant and the worker reply', function () {
    Notification::fake();
    applyToJob();

    $created = $this->actingAs($this->employer, 'sanctum')
        ->postJson('/api/v1/conversations', [
            'worker_id' => $this->worker->id,
            'job_id' => $this->job->id,
            'body' => 'Can you start Monday?',
        ])
        ->assertCreated()
        ->json('conversation.id');

    Notification::assertSentTo($this->worker, NewMessageNotification::class);

    $this->actingAs($this->worker, 'sanctum')
        ->getJson('/api/v1/conversations')
        ->assertOk()
        ->assertJsonPath('unread_total', 1)
        ->assertJsonPath('data.0.unread', 1);

    $this->actingAs($this->worker, 'sanctum')
        ->postJson("/api/v1/conversations/{$created}/messages", ['body' => 'Yes, I can.'])
        ->assertCreated();

    // Reading the thread clears the employer's unread count.
    $this->actingAs($this->employer, 'sanctum')
        ->getJson("/api/v1/conversations/{$created}")
        ->assertOk()
        ->assertJsonCount(2, 'messages');

    expect(Conversation::find($created)->unreadCountFor($this->employer))->toBe(0);
});

it('rejects a chat request that names the wrong side', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->postJson('/api/v1/conversations', ['employer_id' => $this->employer->id])
        ->assertStatus(422);
});

it('blocks chatting with a worker who never applied', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->postJson('/api/v1/conversations', ['worker_id' => $this->worker->id])
        ->assertStatus(422)
        ->assertJsonPath('code', 'chat_not_allowed');
});

it('keeps other people out of a thread', function () {
    applyToJob();
    $outsider = User::factory()->create(['role' => UserRole::Employer->value]);

    $conversation = Conversation::create([
        'employer_id' => $this->employer->id,
        'worker_id' => $this->worker->id,
    ]);

    $this->actingAs($outsider, 'sanctum')
        ->getJson("/api/v1/conversations/{$conversation->id}")
        ->assertForbidden();
});

it('saves settings toggles and lists signed-in devices', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->patchJson('/api/v1/preferences', ['theme' => 'dark', 'applicant_alerts' => false])
        ->assertOk()
        ->assertJsonPath('preferences.theme', 'dark')
        ->assertJsonPath('preferences.applicant_alerts', false);

    $this->employer->createToken('iPhone 15');

    $this->actingAs($this->employer, 'sanctum')
        ->getJson('/api/v1/auth/sessions')
        ->assertOk()
        ->assertJsonPath('sessions.0.device', 'iPhone 15');
});

it('exposes the new reference lists to the app', function () {
    $this->getJson('/api/v1/reference')
        ->assertOk()
        ->assertJsonPath('hiring_as.0', 'business')
        ->assertJsonPath('interview_modes.0', 'site')
        ->assertJsonFragment(['flexible']);
});

it('drafts a job description for the post-job screen', function () {
    // With no AI key the writer falls back to a template — still a draft the
    // app can drop into the textarea.
    config(['services.ai.key' => null]);

    $this->actingAs($this->employer, 'sanctum')
        ->getJson('/api/v1/employer/jobs/suggest-description?'.http_build_query([
            'title' => 'Plumber for apartment project',
            'category' => 'Plumbing',
            'city' => 'Chennai',
        ]))
        ->assertOk()
        ->assertJsonCount(1, 'suggestions');
});

it('does not mistake the suggest-description path for a job id', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->getJson('/api/v1/employer/jobs/suggest-description?title=ab')
        ->assertStatus(422);
});

it('streams an applicant resume to the employer holding the application', function () {
    Storage::fake(ResumeStore::DISK);

    // resume_* are guarded on the model — ResumeStore force-fills them.
    $this->worker->workerProfile->forceFill([
        'resume_path' => 'resumes/sample.pdf',
        'resume_name' => 'suresh-plumber.pdf',
        'resume_uploaded_at' => now(),
    ])->save();
    Storage::disk(ResumeStore::DISK)->put('resumes/sample.pdf', "%PDF-1.4\n%%EOF\n");

    $application = applyToJob();

    $this->actingAs($this->employer, 'sanctum')
        ->get("/api/v1/employer/applicants/{$application->id}/resume")
        ->assertOk()
        ->assertDownload('suresh-plumber.pdf');

    // The payload points at this token-auth route, not the web session one.
    $this->actingAs($this->employer, 'sanctum')
        ->getJson("/api/v1/employer/applicants/{$application->id}")
        ->assertOk()
        ->assertJsonPath('data.resume.download_url', route('api.employer.applicants.resume', $application->id));
});

it('keeps another employer away from an applicant resume', function () {
    $other = User::factory()->create(['role' => UserRole::Employer->value]);
    $application = applyToJob();

    $this->actingAs($other, 'sanctum')
        ->get("/api/v1/employer/applicants/{$application->id}/resume")
        ->assertForbidden();
});

it('404s the resume download when the worker has not uploaded one', function () {
    $application = applyToJob();

    $this->actingAs($this->employer, 'sanctum')
        ->get("/api/v1/employer/applicants/{$application->id}/resume")
        ->assertNotFound();
});

it('lists everyone shortlisted across all of the employer jobs', function () {
    $application = applyToJob();

    $secondJob = $this->employer->jobListings()->create([
        'title' => 'Mason for boundary wall',
        'description' => 'Site work',
        'city' => 'Chennai',
        'state' => 'Tamil Nadu',
        'vacancies' => 1,
        'contact_mode' => 'apply',
        'requires_worker_fee' => false,
        'status' => JobStatus::Active,
    ]);
    $secondApplication = JobApplication::create([
        'job_listing_id' => $secondJob->id,
        'worker_id' => $this->worker->id,
        'status' => ApplicationStatus::Pending,
        'shortlisted_at' => now(),
    ]);

    // Only the shortlisted one shows up, and it carries its job.
    $this->actingAs($this->employer, 'sanctum')
        ->getJson('/api/v1/employer/shortlisted')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $secondApplication->id)
        ->assertJsonPath('data.0.job.title', 'Mason for boundary wall');

    $application->update(['shortlisted_at' => now()->addMinute()]);

    $this->actingAs($this->employer, 'sanctum')
        ->getJson('/api/v1/employer/shortlisted')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $application->id);
});

it('returns an invoice as data the app can render', function () {
    $plan = Plan::create([
        'name' => 'Starter', 'slug' => 'starter', 'price' => 399,
        'currency' => 'INR', 'interval' => 'monthly', 'is_active' => true,
    ]);
    $subscription = Subscription::create([
        'employer_id' => $this->employer->id,
        'plan_id' => $plan->id,
        'status' => 'active',
        'subtotal_amount' => 399, 'gst_percent' => 18, 'gst_amount' => 71.82,
        'total_amount' => 470.82,
        'starts_at' => now(), 'ends_at' => now()->addMonth(),
    ]);
    $invoice = $subscription->invoices()->create([
        'employer_id' => $this->employer->id, 'cycle' => 1, 'number' => 'KRG/26-27/00001', 'issued_at' => now(),
        'plan_name' => 'Starter', 'subtotal_amount' => 399, 'gst_percent' => 18, 'gst_amount' => 71.82, 'total_amount' => 470.82,
    ]);

    $this->actingAs($this->employer, 'sanctum')
        ->getJson("/api/v1/employer/invoices/{$invoice->id}")
        ->assertOk()
        ->assertJsonPath('invoice.number', 'KRG/26-27/00001')
        ->assertJsonPath('invoice.total', 470.82)
        ->assertJsonPath('invoice.plan.name', 'Starter')
        ->assertJsonPath('buyer.name', 'Sri Sai Constructions');

    // And it is listed on the plans screen pointing at this endpoint.
    $this->actingAs($this->employer, 'sanctum')
        ->getJson('/api/v1/employer/plans')
        ->assertOk()
        ->assertJsonPath('invoices.0.url', route('api.employer.invoices.show', $invoice))
        ->assertJsonPath('invoices.0.invoice_number', 'KRG/26-27/00001');
});

it('keeps another employer out of an invoice', function () {
    $other = User::factory()->create(['role' => UserRole::Employer->value]);
    $plan = Plan::create([
        'name' => 'Starter', 'slug' => 'starter-2', 'price' => 399,
        'currency' => 'INR', 'interval' => 'monthly', 'is_active' => true,
    ]);
    $subscription = Subscription::create([
        'employer_id' => $this->employer->id,
        'plan_id' => $plan->id,
        'status' => 'active',
    ]);
    $invoice = $subscription->invoices()->create([
        'employer_id' => $this->employer->id, 'cycle' => 1, 'number' => 'KRG/26-27/00002', 'issued_at' => now(),
        'plan_name' => 'Starter', 'subtotal_amount' => 399, 'total_amount' => 470.82,
    ]);

    $this->actingAs($other, 'sanctum')
        ->getJson("/api/v1/employer/invoices/{$invoice->id}")
        ->assertForbidden();
});

it('takes a rejection back when the employer shortlists a rejected applicant', function () {
    Notification::fake();
    $application = applyToJob();
    // As the AI auto-reject leaves it.
    $application->update(['status' => ApplicationStatus::Rejected, 'status_changed_at' => now()]);

    $this->actingAs($this->employer, 'sanctum')
        ->postJson("/api/v1/employer/applicants/{$application->id}/shortlist")
        ->assertOk()
        ->assertJsonPath('applicant.stage', 'shortlisted')
        ->assertJsonPath('applicant.status', 'pending');

    expect($application->fresh()->status)->toBe(ApplicationStatus::Pending)
        ->and($application->fresh()->shortlisted_at)->not->toBeNull();
});

it('takes the rejection back even when the applicant was shortlisted before it', function () {
    Notification::fake();
    $application = applyToJob();
    $application->update(['status' => ApplicationStatus::Rejected, 'shortlisted_at' => now()->subDay()]);

    $this->actingAs($this->employer, 'sanctum')
        ->postJson("/api/v1/employer/applicants/{$application->id}/shortlist")
        ->assertOk()
        ->assertJsonPath('applicant.stage', 'shortlisted');

    expect($application->fresh()->status)->toBe(ApplicationStatus::Pending);
});

it('tells the app whether the employer has finished sign-up', function () {
    $fresh = User::factory()->create(['role' => UserRole::Employer->value]);
    $fresh->employerProfile()->create([]);

    $this->actingAs($fresh, 'sanctum')->getJson('/api/v1/auth/me')
        ->assertJsonPath('user.hiring_as', null);

    $fresh->employerProfile->update(['hiring_as' => 'individual']);

    $this->actingAs($fresh->fresh(), 'sanctum')->getJson('/api/v1/auth/me')
        ->assertJsonPath('user.hiring_as', 'individual')
        ->assertJsonPath('user.company_name', null);
});

it('gives the app the legal name to ask a business for', function () {
    $employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $employer->employerProfile()->create(['hiring_as' => 'business', 'company_name' => 'Jaipur Looms']);

    $this->actingAs($employer, 'sanctum')->getJson('/api/v1/auth/me')
        ->assertJsonPath('user.legal_name', null)
        ->assertJsonPath('user.company_name', 'Jaipur Looms');

    // The app sends both names back on their own.
    $this->patchJson('/api/v1/employer/profile', ['company_name' => 'Jaipur Looms', 'legal_name' => 'Jaipur Looms Pvt Ltd'])->assertOk();
    $this->getJson('/api/v1/auth/me')->assertJsonPath('user.legal_name', 'Jaipur Looms Pvt Ltd');
});

it('shows a team member the company they work for, not an empty sign-up', function () {
    $owner = User::factory()->create(['role' => UserRole::Employer->value]);
    $owner->employerProfile()->create(['hiring_as' => 'contractor', 'company_name' => 'Jaipur Looms']);
    $member = User::factory()->create(['role' => UserRole::Employer->value]);
    $member->employerProfile()->create([]);
    $owner->teamMembers()->create(['user_id' => $member->id, 'role' => 'recruiter']);

    $this->actingAs($member, 'sanctum')->getJson('/api/v1/auth/me')
        ->assertJsonPath('user.hiring_as', 'contractor')
        ->assertJsonPath('user.company_name', 'Jaipur Looms')
        ->assertJsonMissingPath('user.legal_name');
});
