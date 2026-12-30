<?php

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Enums\KycStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WorkerContactUnlock;
use App\Services\Billing\SubscriptionCheckout;
use App\Services\ContactUnlocks;
use App\Support\EmployerVerification;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => 'null']);

    $this->employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $this->worker = User::factory()->create(['role' => UserRole::Worker->value]);
    $this->other = User::factory()->create(['role' => UserRole::Worker->value]);

    $this->profile = $this->worker->workerProfile()->create(['phone' => '9876543210', 'city' => 'Jaipur', 'state' => 'Rajasthan']);

    // One unlock in the plan, so the shared pool is easy to exhaust.
    $this->plan = Plan::create([
        'name' => 'Solo', 'slug' => 'solo', 'price' => 99, 'currency' => 'INR', 'interval' => 'monthly',
        'features' => ['job_post_limit' => 5, 'contact_unlock_limit' => 1, 'contact_database_limit' => 1000],
        'is_active' => true,
    ]);

    $this->job = $this->employer->jobListings()->create([
        'title' => 'Weaver', 'description' => 'Handloom', 'category' => 'Weaving',
        'status' => JobStatus::Active->value, 'vacancies' => 2, 'city' => 'Jaipur', 'state' => 'Rajasthan',
    ]);
});

function subscribeDirectory(User $employer, Plan $plan): void
{
    Subscription::create([
        'employer_id' => $employer->id, 'plan_id' => $plan->id,
        'status' => SubscriptionStatus::Active->value, 'starts_at' => now(), 'ends_at' => now()->addMonth(),
    ]);
}

it('keeps a directory karigar\'s number hidden until it is unlocked', function () {
    subscribeDirectory($this->employer, $this->plan);

    $this->actingAs($this->employer, 'sanctum')
        ->getJson("/api/v1/employer/workers/{$this->profile->id}")
        ->assertOk()
        ->assertJsonPath('worker.phone', null)
        ->assertJsonPath('worker.can_unlock', true);

    $this->actingAs($this->employer, 'sanctum')
        ->postJson("/api/v1/employer/workers/{$this->profile->id}/unlock")
        ->assertOk()
        ->assertJsonPath('worker.phone', '9876543210')
        ->assertJsonPath('unlocks.unlocks_used', 1);

    $this->actingAs($this->employer, 'sanctum')
        ->getJson("/api/v1/employer/workers/{$this->profile->id}")
        ->assertJsonPath('worker.phone', '9876543210')
        ->assertJsonPath('worker.contact_unlocked', true);
});

it('never spends an unlock on an applicant', function () {
    subscribeDirectory($this->employer, $this->plan);

    $application = $this->job->applications()->create(['worker_id' => $this->worker->id, 'status' => ApplicationStatus::Pending->value]);

    $this->actingAs($this->employer, 'sanctum')
        ->getJson("/api/v1/employer/applicants/{$application->id}")
        ->assertJsonPath('data.worker.phone', '9876543210')
        ->assertJsonPath('data.contact_unlocked', true);

    // The applicant shows as unlocked in the database too, for free.
    $this->actingAs($this->employer, 'sanctum')
        ->getJson("/api/v1/employer/workers/{$this->profile->id}")
        ->assertJsonPath('worker.phone', '9876543210')
        ->assertJsonPath('worker.can_unlock', false);

    $this->actingAs($this->employer, 'sanctum')->postJson("/api/v1/employer/workers/{$this->profile->id}/unlock")->assertOk();

    expect(ContactUnlocks::for($this->employer)->unlocksUsed())->toBe(0)
        ->and(WorkerContactUnlock::count())->toBe(0);
});

it('refuses a directory unlock once the pool is spent', function () {
    subscribeDirectory($this->employer, $this->plan);
    $otherProfile = $this->other->workerProfile()->create(['phone' => '9000000099']);

    $this->actingAs($this->employer, 'sanctum')->postJson("/api/v1/employer/workers/{$this->profile->id}/unlock")->assertOk();

    $this->actingAs($this->employer, 'sanctum')
        ->postJson("/api/v1/employer/workers/{$otherProfile->id}/unlock")
        ->assertStatus(422)
        ->assertJsonPath('code', 'unlock_limit_reached');
});

it('refuses a directory unlock without a plan', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->postJson("/api/v1/employer/workers/{$this->profile->id}/unlock")
        ->assertStatus(422)
        ->assertJsonPath('code', 'no_plan');

    expect(WorkerContactUnlock::count())->toBe(0);
});

it('renews the unlock allowance every billing cycle', function () {
    // Mid-month, so adding and taking away a month lands on the same day.
    $this->travelTo('2026-03-10 10:00:00');
    subscribeDirectory($this->employer, $this->plan);
    $otherProfile = $this->other->workerProfile()->create(['phone' => '9000000099']);

    $this->actingAs($this->employer, 'sanctum')->postJson("/api/v1/employer/workers/{$this->profile->id}/unlock")->assertOk();
    $this->actingAs($this->employer, 'sanctum')->postJson("/api/v1/employer/workers/{$otherProfile->id}/unlock")->assertStatus(422);

    // The plan renews: Razorpay's webhook moves ends_at a month on.
    $this->travelTo('2026-04-11 10:00:00');
    Subscription::first()->update(['ends_at' => now()->addMonth()]);

    $this->actingAs($this->employer, 'sanctum')
        ->postJson("/api/v1/employer/workers/{$otherProfile->id}/unlock")
        ->assertOk()
        ->assertJsonPath('unlocks.unlocks_used', 1);

    // The karigar unlocked last cycle stays unlocked.
    expect(ContactUnlocks::for($this->employer)->hasUnlocked($this->worker->id))->toBeTrue();
});

it('backfills unlock records for applicants unlocked before', function () {
    $application = $this->job->applications()->create([
        'worker_id' => $this->worker->id, 'status' => ApplicationStatus::Pending->value, 'contact_unlocked' => true,
    ]);

    $migration = require database_path('migrations/2026_09_29_000002_backfill_worker_contact_unlocks_from_applications.php');
    $migration->up();
    $migration->up(); // safe to run twice

    expect(WorkerContactUnlock::count())->toBe(1)
        ->and(WorkerContactUnlock::first()->employer_id)->toBe($this->employer->id)
        ->and($application->fresh()->contact_unlocked)->toBeTrue();
});

it('lets the employer message a karigar unlocked from the directory', function () {
    subscribeDirectory($this->employer, $this->plan);

    $this->actingAs($this->employer, 'sanctum')
        ->postJson('/api/v1/conversations', ['worker_id' => $this->worker->id, 'body' => 'Namaste'])
        ->assertStatus(422);

    $this->actingAs($this->employer)->post("/employer/workers/{$this->profile->id}/unlock");

    $this->actingAs($this->employer, 'sanctum')
        ->postJson('/api/v1/conversations', ['worker_id' => $this->worker->id, 'body' => 'Namaste'])
        ->assertCreated();
});

it('opens numbers only for a verified business once an admin asks for it', function () {
    subscribeDirectory($this->employer, $this->plan);
    $unlock = fn () => $this->actingAs($this->employer->fresh(), 'sanctum')->postJson("/api/v1/employer/workers/{$this->profile->id}/unlock");
    $kyc = fn (KycStatus $status) => $this->employer->kyc()->updateOrCreate([], ['status' => $status->value]);
    Setting::set(EmployerVerification::UNLOCK_KEY, '1');

    $unlock()->assertUnprocessable()
        ->assertJsonPath('code', 'verification_required')
        ->assertJsonPath('message', 'Verify your business to open karigar numbers. GST is not compulsory.');

    $kyc(KycStatus::Pending);
    $unlock()->assertUnprocessable()->assertJsonPath('code', 'verification_required');
    $this->actingAs($this->employer->fresh())->from('/employer/workers')->post("/employer/workers/{$this->profile->id}/unlock")
        ->assertSessionHas('toast.type', 'error');
    expect(WorkerContactUnlock::count())->toBe(0);

    $kyc(KycStatus::Verified);
    $unlock()->assertOk()->assertJsonPath('worker.phone', '9876543210');

    // What is already open stays open, and nothing changes with the whole feature off.
    $kyc(KycStatus::Rejected);
    $unlock()->assertOk();
    Setting::set('kyc_verification_enabled', '0');
    WorkerContactUnlock::query()->delete();
    $unlock()->assertOk();
});

it('takes no money for a database plan whose numbers would stay closed', function () {
    config(['services.razorpay.key' => 'rzp_test_x', 'services.razorpay.secret' => 'x']);
    $this->mock(SubscriptionCheckout::class)->shouldReceive('start')->andThrow(new RuntimeException('reached the payment'));
    $jobPlan = $this->plan;
    $databasePlan = $this->plan->replicate()->fill(['name' => 'Karigar Database', 'slug' => 'karigar-database', 'type' => Plan::TYPE_DATABASE]);
    $databasePlan->save();
    $buy = fn (Plan $plan) => $this->actingAs($this->employer->fresh(), 'sanctum')
        ->postJson("/api/v1/employer/plans/{$plan->id}/subscribe", ['email' => 'shop@example.com']);

    // Off: straight on to the payment.
    $buy($databasePlan)->assertStatus(502);

    Setting::set(EmployerVerification::UNLOCK_KEY, '1');
    $buy($databasePlan)->assertUnprocessable()
        ->assertJsonPath('code', 'verification_required')
        ->assertJsonPath('message', 'Verify your business to open karigar numbers. GST is not compulsory.');
    $this->actingAs($this->employer->fresh())->from('/subscription')->post("/subscription/{$databasePlan->id}/subscribe", ['email' => 'shop@example.com'])
        ->assertSessionHas('toast.message', 'Verify your business to open karigar numbers. GST is not compulsory.');

    // A job plan is for posting and applicants, and is sold as before.
    $buy($jobPlan)->assertStatus(502);

    $this->employer->kyc()->updateOrCreate([], ['status' => KycStatus::Verified->value]);
    $buy($databasePlan)->assertStatus(502);
});

it('needs only the plan until an admin turns that on', function () {
    subscribeDirectory($this->employer, $this->plan);
    $admin = superAdmin();
    $this->actingAs($admin)->get('/admin/settings')
        ->assertInertia(fn ($page) => $page->where('settings.employer_unlock_verification_required', false));

    $this->actingAs($this->employer, 'sanctum')->postJson("/api/v1/employer/workers/{$this->profile->id}/unlock")->assertOk();

    $form = [
        'first_post_free_enabled' => true, 'kyc_verification_enabled' => true, 'ai_auto_shortlist_enabled' => false,
        'ai_auto_shortlist_threshold' => 70, 'ai_auto_reject_enabled' => false, 'ai_auto_reject_below' => 30, 'ai_screening_call_enabled' => false,
    ];
    $this->actingAs($admin)->patch('/admin/settings', [...$form, 'employer_unlock_verification_required' => true])->assertSessionHasNoErrors();
    expect(EmployerVerification::unlockBlockMessage($this->employer->fresh()))->not->toBeNull();
});
