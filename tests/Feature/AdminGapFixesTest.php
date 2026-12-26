<?php

use App\Enums\KycStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Mail\TemplatedMail;
use App\Models\EmailTemplate;
use App\Models\Plan;
use App\Models\PushCampaign;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\InvoiceReadyNotification;
use App\Support\Csv;
use Database\Seeders\EmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

/**
 * The gaps found in the admin panel check of 26 Dec 2026: wrong numbers on the
 * employer profile, buttons a view-only role cannot use, page sizes, and the
 * invoice an employer without an email never heard about.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Mail::fake();
    config(['scout.driver' => 'null', 'billing.gst_percent' => 18]);
});

function gapEmployer(array $attributes = []): User
{
    $employer = User::factory()->create(['role' => UserRole::Employer, 'name' => 'Sharma Textiles', 'phone' => '9800000021', ...$attributes]);
    $employer->employerProfile()->create(['company_name' => 'Sharma Textiles', 'state' => 'Rajasthan']);

    return $employer->fresh();
}

function gapSubscription(User $employer, string $type = Plan::TYPE_JOB): Subscription
{
    $plan = Plan::firstOrCreate(['slug' => "gap-{$type}"], [
        'name' => $type === Plan::TYPE_JOB ? 'Pro' : 'Database 500', 'type' => $type, 'price' => 499, 'currency' => 'INR', 'interval' => 'monthly',
        'features' => ['job_post_limit' => 10, 'contact_unlock_limit' => 50, 'contact_database_limit' => 500], 'is_active' => true,
    ]);

    return Subscription::create([
        'employer_id' => $employer->id, 'plan_id' => $plan->id, 'status' => SubscriptionStatus::Created,
        'subtotal_amount' => 499, 'gst_percent' => 18, 'gst_amount' => 89.82, 'total_amount' => 588.82,
    ]);
}

it('tells an employer who has no email that the invoice is ready', function () {
    Notification::fake();
    $employer = gapEmployer(['email' => '9800000021@phone.karigar']);
    $subscription = gapSubscription($employer);

    $subscription->activateWithInvoice('pay_1');
    $invoice = $subscription->invoices()->sole();

    Notification::assertSentTo($employer, InvoiceReadyNotification::class, function (InvoiceReadyNotification $n) use ($employer, $invoice) {
        $data = $n->toArray($employer);

        return $data['type'] === 'invoice.ready'
            && $data['url'] === "/invoices/{$invoice->id}"
            && $data['message'] === "We received ₹588.82 for Pro. Invoice {$invoice->number} is in your order history.";
    });
    Mail::assertNothingOutgoing();

    // The same payment reported again says it once.
    $subscription->fresh()->activateWithInvoice('pay_1');
    Notification::assertCount(1);
});

it('keeps the payment when the invoice notification cannot be sent', function () {
    $subscription = gapSubscription(gapEmployer());
    Notification::shouldReceive('send')->andThrow(new RuntimeException('push is down'));

    $subscription->activateWithInvoice('pay_1');

    expect($subscription->fresh()->status)->toBe(SubscriptionStatus::Active)
        ->and($subscription->invoices()->count())->toBe(1);
});

it('shows the real credit balance, the money paid and both plans on an employer profile', function () {
    Notification::fake();
    $employer = gapEmployer();
    // The old column, which nothing spends from any more.
    $employer->employerProfile->forceFill(['credit_balance' => 7])->save();
    giveCredits($employer, 120);
    gapSubscription($employer)->activateWithInvoice('pay_1');
    gapSubscription($employer, Plan::TYPE_DATABASE)->activateWithInvoice('pay_2');
    $unpaid = gapSubscription($employer);
    $unpaid->forceFill(['created_at' => now()->addMinute()])->save();

    $this->actingAs(superAdmin())->get("/admin/employers/{$employer->id}")
        ->assertInertia(fn ($page) => $page
            ->where('profile.ai_credit_balance', 120)
            ->has('plans', 2)
            ->where('plans.0.name', 'Pro')
            ->where('plans.1.name', 'Database 500')
            // A checkout left half way paid nothing.
            ->where('subscriptions.0.status_label', 'Not paid')
            ->where('subscriptions.0.paid', 0)
            ->where('subscriptions.1.paid', 588.82));

    $this->get('/admin/employers')->assertInertia(fn ($page) => $page
        ->where('employers.data.0.plan', fn (string $plan) => str_contains($plan, 'Pro') && str_contains($plan, 'Database 500')));
    $this->get('/admin/subscriptions')->assertInertia(fn ($page) => $page
        ->where('subscriptions.data', fn ($rows) => $rows->pluck('status_label')->contains('Not paid')));
});

it('filters both directories by KYC, rejected included', function () {
    $worker = User::factory()->create(['role' => UserRole::Worker, 'name' => 'Rejected Karigar']);
    $worker->workerProfile()->create(['city' => 'Jaipur']);
    $worker->kyc()->create(['aadhaar_number' => '123412341234', 'status' => KycStatus::Rejected, 'reviewed_at' => now()]);
    User::factory()->create(['role' => UserRole::Worker])->workerProfile()->create(['city' => 'Jaipur']);
    gapEmployer();

    $this->actingAs(superAdmin());
    $this->get('/admin/karigars?kyc=rejected')->assertInertia(fn ($page) => $page
        ->has('workers.data', 1)->where('workers.data.0.name', 'Rejected Karigar'));
    $this->get('/admin/karigars?kyc=none')->assertInertia(fn ($page) => $page->has('workers.data', 1));
    $this->get('/admin/employers?kyc=none')->assertInertia(fn ($page) => $page->has('employers.data', 1));
    $this->get('/admin/employers?kyc=verified')->assertInertia(fn ($page) => $page->has('employers.data', 0));
});

it('shows 50 rows, or the size the admin picked, on every list', function () {
    $this->actingAs(superAdmin());

    $this->get('/admin/users')->assertInertia(fn ($page) => $page->where('users.per_page', 50));
    $this->get('/admin/users?per_page=100')->assertInertia(fn ($page) => $page->where('users.per_page', 100));
    // The choice holds on the next list, and a size we do not offer is ignored.
    $this->get('/admin/jobs')->assertInertia(fn ($page) => $page->where('jobs.per_page', 100));
    $this->get('/admin/jobs?per_page=99999')->assertInertia(fn ($page) => $page->where('jobs.per_page', 100));
});

it('counts every push, not only the last 30', function () {
    $admin = superAdmin();
    foreach (range(1, 55) as $n) {
        PushCampaign::create(['created_by' => $admin->id, 'title' => "Push {$n}", 'body' => 'Text', 'audience' => 'all', 'recipients_count' => 1, 'sent_count' => 1, 'failed_count' => 0]);
    }

    $this->actingAs($admin)->get('/admin/push-notifications')->assertInertia(fn ($page) => $page
        ->where('campaigns.total', 55)->has('campaigns.data', 50));
});

it('tells the page whether this role may change it, and refuses a change with a message', function () {
    $viewer = roleAdmin(['users' => 'view', 'jobs' => 'manage']);
    $target = User::factory()->create(['role' => UserRole::Worker]);

    $this->actingAs($viewer)->get('/admin/users')->assertInertia(fn ($page) => $page->where('adminAccess.can_manage', false));
    $this->get('/admin/jobs')->assertInertia(fn ($page) => $page->where('adminAccess.can_manage', true));

    // From the page (Inertia) the refusal comes back as a message, and nothing changes.
    $this->from('/admin/users')->withHeader('X-Inertia', 'true')->post("/admin/users/{$target->id}/suspend")
        ->assertRedirect('/admin/users')
        ->assertSessionHas('toast.message', 'Your admin role can view this page but not change it.');
    expect($target->fresh()->isSuspended())->toBeFalse();
});

it('keeps typed names as text in the CSV files, with the time and without placeholder emails', function () {
    $worker = User::factory()->create([
        'role' => UserRole::Worker, 'name' => '=HYPERLINK("http://bad.example","x")', 'phone' => '9876500091',
        'email' => '9876500091@phone.karigar', 'created_at' => now()->subHour(),
    ]);
    $worker->workerProfile()->create(['city' => 'Jaipur', 'state' => 'Rajasthan']);

    $csv = $this->actingAs(superAdmin())->get('/admin/reports/export?type=workers')->streamedContent();
    $row = str_getcsv(explode("\n", trim($csv))[1]);

    expect($row[1])->toBe('\'=HYPERLINK("http://bad.example","x")')
        ->and($row[3])->toBe('')
        ->and($row[6])->toBe($worker->created_at->timezone('Asia/Kolkata')->format('Y-m-d H:i'))
        ->and(Csv::row(['+91', 'Ramesh', 12.5, null]))->toBe(["'+91", 'Ramesh', 12.5, null]);
});

it('still emails the invoice to an employer who has an address, beside the notification', function () {
    Notification::fake();
    $this->seed(EmailTemplateSeeder::class);
    $employer = gapEmployer(['email' => 'owner@example.com']);
    $subscription = gapSubscription($employer);

    $subscription->activateWithInvoice('pay_1');

    Mail::assertQueued(TemplatedMail::class, fn (TemplatedMail $mail) => $mail->hasTo('owner@example.com'));
    Notification::assertSentTo($employer, InvoiceReadyNotification::class);
});

it('gives every email button the brand colour and leaves the wording alone', function () {
    $this->seed(EmailTemplateSeeder::class);
    expect(EmailTemplate::query()->pluck('body_html')->filter(fn (string $body) => preg_match('/background:#(?!bf3a16)/i', $body) === 1)->all())->toBe([]);

    // The live rows: old colours, and a line an admin wrote.
    $row = EmailTemplate::query()->where('key', 'job_posted')->sole();
    $row->update(['body_html' => '<p>Admin wrote this: #0d9488</p><a style="background:#0D9488;color:#ffffff">View</a>']);
    $migration = require database_path('migrations/2026_12_26_000003_use_the_brand_colour_on_email_buttons.php');

    $migration->up();
    expect($row->fresh()->body_html)->toBe('<p>Admin wrote this: #0d9488</p><a style="background:#bf3a16;color:#ffffff">View</a>');

    $migration->down();
    expect($row->fresh()->body_html)->toContain('background:#0d9488');
});

it('says so when a push reached nobody', function () {
    User::factory()->create(['role' => UserRole::Worker]);

    $this->actingAs(superAdmin())->post('/admin/push-notifications', ['title' => 'Hello', 'body' => 'Text', 'audience' => 'all'])
        ->assertSessionHas('toast.type', 'warning')
        ->assertSessionHas('toast.message', 'The push reached nobody: none of these people has the app with notifications on.');
});

it('tells an employer whose plan ran out that it ended, not that they never had one', function () {
    Notification::fake();
    $new = gapEmployer();
    $lapsed = gapEmployer(['phone' => '9800000022']);
    $subscription = gapSubscription($lapsed);
    $subscription->activateWithInvoice('pay_1');
    $subscription->fresh()->forceFill(['starts_at' => now()->subDays(40), 'ends_at' => now()->subDays(10)])->save();

    $this->actingAs($new)->get('/dashboard')->assertInertia(fn ($page) => $page->where('employerPlan', null)->where('employerPlanEnded', false));
    $this->actingAs($lapsed)->get('/dashboard')->assertInertia(fn ($page) => $page->where('employerPlan', null)->where('employerPlanEnded', true));
});

it('names a phone-only sign-up "Karigar", on the website as in the apps', function () {
    config(['services.msg91.test_phone' => '9811100077', 'services.msg91.test_otp' => '1234']);

    $this->post('/worker/otp/verify', ['phone' => '9811100077', 'otp' => '1234'])->assertSessionHasNoErrors();

    expect(User::query()->where('phone', '9811100077')->sole()->name)->toBe('Karigar 0077')
        ->and(UserRole::Employer->autoName('9811100088'))->toBe('Employer 0088');
});

it('renames only the names the system made', function () {
    $worker = fn (string $name, string $phone, UserRole $role = UserRole::Worker) => User::factory()->create(['role' => $role, 'name' => $name, 'phone' => $phone]);
    $auto = $worker('Worker 9077', '9910829077');
    $typed = $worker('Worker 1111', '9910822222');
    $person = $worker('Worker Singh', '9910823333');
    $employer = $worker('Worker 4444', '9910824444', UserRole::Employer);
    $auto->workerProfile()->create(['city' => 'Jaipur', 'skills' => ['Tailoring'], 'available' => true]);
    $before = $auto->fresh()->updated_at;
    $migration = require database_path('migrations/2026_12_26_000004_rename_automatic_worker_names.php');

    $this->travel(5)->minutes();
    $migration->up();

    expect($auto->fresh()->name)->toBe('Karigar 9077')
        ->and($auto->fresh()->updated_at->equalTo($before))->toBeTrue()
        ->and($typed->fresh()->name)->toBe('Worker 1111')
        ->and($person->fresh()->name)->toBe('Worker Singh')
        ->and($employer->fresh()->name)->toBe('Worker 4444');
});
