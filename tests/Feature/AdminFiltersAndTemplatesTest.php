<?php

use App\Enums\KycStatus;
use App\Enums\ScreeningCallStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Jobs\SendTemplatedEmails;
use App\Mail\TemplatedMail;
use App\Models\AiCreditEntry;
use App\Models\EmailTemplate;
use App\Models\Invoice;
use App\Models\JobApplication;
use App\Models\JobListing;
use App\Models\KycDocument;
use App\Models\Plan;
use App\Models\PushCampaign;
use App\Models\PushTemplate;
use App\Models\Subscription;
use App\Models\User;
use App\Models\VerificationCall;
use App\Notifications\InterviewCancelledNotification;
use App\Notifications\KycReviewedNotification;
use App\Support\BroadcastAudience;
use App\Support\EmployerSetup;
use App\Support\PushSender;
use App\Support\RequiredLocation;
use Database\Seeders\EmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

/**
 * The points of the 26 Dec 2026 review built last: a filter for every column and
 * for dates on the admin lists, templates an admin can add for emails and pushes,
 * and whether an invoice went to its employer.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Mail::fake();
    config(['scout.driver' => 'null', 'billing.gst_percent' => 18]);
    $this->travelTo('2026-12-26 12:00:00');
});

/** @param array<string, mixed> $profile */
function filterKarigar(string $name, array $attributes = [], array $profile = []): User
{
    $user = User::factory()->create(['role' => UserRole::Worker, 'name' => $name, ...$attributes]);
    $user->workerProfile()->create(['skills' => ['Carpenter'], 'available' => true, ...$profile]);

    return $user;
}

/** @param array<string, mixed> $profile */
function filterEmployer(string $name, array $attributes = [], array $profile = []): User
{
    $user = User::factory()->create(['role' => UserRole::Employer, 'name' => $name, ...$attributes]);
    $user->employerProfile()->create(['company_name' => "$name Ltd", ...$profile]);

    return $user;
}

function filterJob(User $employer, array $attributes): JobListing
{
    return $employer->jobListings()->create(['title' => 'Carpenter', 'description' => 'Craft work', 'category' => 'Carpentry', 'vacancies' => 1, 'status' => 'active', ...$attributes]);
}

function filterKyc(User $user, KycStatus $status, array $attributes = []): KycDocument
{
    return KycDocument::forceCreate(['user_id' => $user->id, 'status' => $status, ...$attributes]);
}

function filterCall(User $user, ScreeningCallStatus $status, array $attributes = []): VerificationCall
{
    return VerificationCall::create([
        'user_id' => $user->id, 'kyc_state' => 'not_started', 'source' => 'auto', 'provider' => 'stub', 'status' => $status, 'attempt' => 1, ...$attributes,
    ]);
}

/** The ids a list shows for these filters. */
function listed(string $url, string $prop): array
{
    $ids = [];
    test()->actingAs(superAdmin())->get($url)->assertOk()
        ->assertInertia(function ($page) use ($prop, &$ids) {
            $ids = collect($page->toArray()['props'][$prop]['data'])->pluck('id')->sort()->values()->all();

            return $page;
        });

    return $ids;
}

function filterPlan(string $name, string $type = Plan::TYPE_JOB): Plan
{
    return Plan::create([
        'slug' => str($name)->slug(), 'name' => $name, 'type' => $type, 'price' => 499, 'currency' => 'INR', 'interval' => 'monthly',
        'features' => ['job_post_limit' => 10], 'is_active' => true,
    ]);
}

function filterSubscription(User $employer, Plan $plan, array $attributes = []): Subscription
{
    return Subscription::create([
        'employer_id' => $employer->id, 'plan_id' => $plan->id, 'status' => SubscriptionStatus::Active,
        'starts_at' => now(), 'ends_at' => now()->addMonth(),
        'subtotal_amount' => 499, 'gst_percent' => 18, 'gst_amount' => 89.82, 'total_amount' => 588.82, ...$attributes,
    ]);
}

it('filters karigars by every column of the list', function () {
    $ravi = filterKarigar('Ravi', ['phone' => '9876543210'], [
        'state' => 'Rajasthan', 'city' => 'Jaipur', 'experience_years' => 6, 'gender' => 'male', 'education' => '10th Pass',
        'spoken_languages' => ['Hindi', 'English'],
    ]);
    $sunita = filterKarigar('Sunita', ['phone' => '9000000002', 'suspended_at' => now()], [
        'skills' => ['Tailor'], 'phone' => '9811122233', 'state' => 'Gujarat', 'city' => 'Surat', 'experience_years' => 2, 'gender' => 'female', 'available' => false,
    ]);
    filterCall($ravi, ScreeningCallStatus::Completed);
    filterCall($sunita, ScreeningCallStatus::NoAnswer)->forceFill(['created_at' => now()->subHours(3)])->save();
    filterCall($sunita, ScreeningCallStatus::Scheduled, ['scheduled_at' => now()->addHour()]);

    foreach ([
        'q=ravi' => [$ravi->id],
        'q='.urlencode('+91 98765 43210') => [$ravi->id],
        // The number on the profile, which is the one that gets rung.
        'q=9811122233' => [$sunita->id],
        'skill=Tailor' => [$sunita->id],
        'state=Rajasthan&city=Jaipur' => [$ravi->id],
        'exp_min=3' => [$ravi->id],
        'exp_max=3' => [$sunita->id],
        'exp_min=2&exp_max=6' => [$ravi->id, $sunita->id],
        'gender=female' => [$sunita->id],
        'education=10th+Pass' => [$ravi->id],
        'language=English' => [$ravi->id],
        'available=0' => [$sunita->id],
        'status=suspended' => [$sunita->id],
        'status=active' => [$ravi->id],
        'call=called' => [$ravi->id, $sunita->id],
        'call=not_called' => [],
        'call=answered' => [$ravi->id],
        // She missed one and the next try is booked: she is under both.
        'call=booked' => [$sunita->id],
        'call=missed' => [$sunita->id],
    ] as $query => $expected) {
        expect(listed("/admin/karigars?$query", 'workers'))->toBe($expected, $query);
    }
});

it('counts the days a list is filtered by in Indian time, both ends included', function () {
    // 00:10 on 1 January and 23:50 on 31 December, in India.
    $first = filterKarigar('First', ['created_at' => '2025-12-31 18:40:00']);
    $last = filterKarigar('Last', ['created_at' => '2025-12-31 18:20:00']);

    expect(listed('/admin/karigars?from=2026-01-01&to=2026-12-31', 'workers'))->toBe([$first->id])
        ->and(listed('/admin/karigars?from=2025-01-01&to=2025-12-31', 'workers'))->toBe([$last->id])
        // A day that does not exist counts as no day at all.
        ->and(listed('/admin/karigars?from=2026-02-31&to[]=x', 'workers'))->toBe([$first->id, $last->id]);
});

it('filters employers by plan, jobs, what they hire as, and their AI call', function () {
    $pro = filterPlan('Pro');
    $basic = filterPlan('Basic', Plan::TYPE_DATABASE);
    $asha = filterEmployer('Asha', [], ['hiring_as' => 'business', 'industry' => 'Furniture']);
    $bimal = filterEmployer('Bimal', [], ['hiring_as' => 'individual']);
    filterSubscription($asha, $pro);
    filterSubscription($bimal, $basic, ['status' => SubscriptionStatus::Expired, 'ends_at' => now()->subDay()]);
    filterJob($asha, []);
    filterCall($bimal, ScreeningCallStatus::Failed);

    foreach ([
        'q=asha+ltd' => [$asha->id],
        'plan=any' => [$asha->id],
        'plan=none' => [$bimal->id],
        "plan={$pro->id}" => [$asha->id],
        // His plan ran out, so nobody has this one now.
        "plan={$basic->id}" => [],
        'jobs=posted' => [$asha->id],
        'jobs=none' => [$bimal->id],
        'hiring_as=individual' => [$bimal->id],
        'industry=Furniture' => [$asha->id],
        'call=failed' => [$bimal->id],
        'call=not_called' => [$asha->id],
    ] as $query => $expected) {
        expect(listed("/admin/employers?$query", 'employers'))->toBe($expected, $query);
    }
});

it('finds jobs, users and KYC by the employer, the place and the day', function () {
    $asha = filterEmployer('Asha', ['phone' => '9811100001', 'created_at' => now()->subYear()]);
    $bimal = filterEmployer('Bimal', ['phone' => '9811100002']);
    $table = filterJob($asha, ['title' => 'Table maker', 'state' => 'Rajasthan', 'city' => 'Jaipur']);
    $table->forceFill(['created_at' => now()->subDays(40)])->save();
    $dress = filterJob($bimal, ['title' => 'Dress maker', 'category' => 'Tailoring', 'state' => 'Gujarat', 'city' => 'Surat', 'status' => 'closed']);
    $kyc = filterKyc($bimal, KycStatus::Pending);

    foreach ([
        'q=maker' => [$table->id, $dress->id],
        'q=asha' => [$table->id],
        'q=9811100002' => [$dress->id],
        'category=Tailoring' => [$dress->id],
        'state=Rajasthan&city=Jaipur' => [$table->id],
        'from=2026-12-01' => [$dress->id],
        'to=2026-12-01' => [$table->id],
        'status=closed' => [$dress->id],
    ] as $query => $expected) {
        expect(listed("/admin/jobs?$query", 'jobs'))->toBe($expected, $query);
    }

    expect(listed('/admin/users?role=employer&from=2026-01-01', 'users'))->toBe([$bimal->id])
        ->and(listed('/admin/users?q=bimal+ltd', 'users'))->toBe([$bimal->id])
        ->and(listed('/admin/kyc?q=bimal', 'documents'))->toBe([$kyc->id])
        ->and(listed('/admin/kyc?q=asha', 'documents'))->toBe([])
        ->and(listed('/admin/kyc?from=2026-12-26&to=2026-12-26', 'documents'))->toBe([$kyc->id])
        ->and(listed('/admin/kyc?to=2026-12-25', 'documents'))->toBe([]);
});

it('filters plans, payments, credits and AI calls by plan and day', function () {
    $pro = filterPlan('Pro');
    $basic = filterPlan('Basic');
    $asha = filterEmployer('Asha');
    $old = filterSubscription($asha, $basic, ['starts_at' => now()->subMonths(3), 'ends_at' => now()->subMonths(2)]);
    $new = filterSubscription($asha, $pro);
    $new->activateWithInvoice('pay_new');
    $invoice = Invoice::sole();

    expect(listed("/admin/subscriptions?plan={$basic->id}", 'subscriptions'))->toBe([$old->id])
        ->and(listed('/admin/subscriptions?from=2026-12-01', 'subscriptions'))->toBe([$new->id])
        ->and(listed('/admin/transactions?plan=Pro', 'invoices'))->toBe([$invoice->id])
        ->and(listed('/admin/transactions?plan=Basic', 'invoices'))->toBe([])
        ->and(listed('/admin/transactions?to=2026-12-25', 'invoices'))->toBe([]);

    giveCredits($asha, 50);
    $entry = AiCreditEntry::query()->latest('id')->first();
    expect(listed('/admin/ai-credits?from=2026-12-26', 'ledger'))->toContain($entry->id)
        ->and(listed('/admin/ai-credits?to=2026-12-25', 'ledger'))->toBe([]);

    // Booked today for the 28th: it belongs to the 28th.
    $call = filterCall(filterKarigar('Ravi'), ScreeningCallStatus::Scheduled, ['scheduled_at' => '2026-12-28 04:30:00']);
    expect(listed('/admin/verification-calls?tab=calls&from=2026-12-28&to=2026-12-28', 'calls'))->toBe([$call->id])
        ->and(listed('/admin/verification-calls?tab=calls&to=2026-12-27', 'calls'))->toBe([]);
});

it('counts the jobs of a state and city beside its sign-ups', function () {
    $asha = filterEmployer('Asha', [], ['state' => 'Rajasthan', 'city' => 'Jaipur']);
    foreach (['Jaipur', 'Jaipur', 'Kota'] as $city) {
        filterJob($asha, ['state' => 'Rajasthan', 'city' => $city]);
    }

    $this->actingAs(superAdmin())->get('/admin/overview')->assertInertia(fn ($page) => $page
        ->where('signupsByLocation.0.state', 'Rajasthan')
        // Three jobs, but only one person: jobs are not sign-ups.
        ->where('signupsByLocation.0.total', 1)
        ->where('signupsByLocation.0.jobs', 3)
        ->where('signupsByLocation.0.cities.0.city', 'Jaipur')
        ->where('signupsByLocation.0.cities.0.jobs', 2)
        ->where('signupsByLocation.0.cities.1', ['city' => 'Kota', 'karigars' => 0, 'employers' => 0, 'total' => 0, 'jobs' => 1])
        ->etc());
});

it('lets an admin add an email template, change it, send it and delete it', function () {
    $ravi = filterKarigar('Ravi', ['email' => 'ravi@gmail.com']);
    filterKarigar('Karigar 0001', ['email' => 'first@gmail.com', 'phone' => '9000000001']);
    // No inbox, suspended, not available: none of them is written to.
    filterKarigar('Phone only', ['email' => '9000000009@phone.karigar']);
    filterKarigar('Suspended', ['email' => 'gone@gmail.com', 'suspended_at' => now()]);
    filterKarigar('Busy', ['email' => 'busy@gmail.com'], ['available' => false]);
    filterEmployer('Asha', ['email' => 'asha@gmail.com']);
    $this->actingAs(superAdmin());

    $this->post('/admin/email-templates', ['name' => '', 'subject' => 'Hello {{ name }}', 'body_html' => ''])->assertSessionHasErrors(['name', 'body_html']);
    $this->post('/admin/email-templates', ['name' => 'Offer', 'subject' => 'Hello {{ name }}', 'body_html' => "Namaste {{ name }},\nnaya kaam aaya hai."])->assertSessionHasNoErrors();
    $template = EmailTemplate::where('is_custom', true)->sole();

    $this->patch("/admin/email-templates/{$template->id}", [
        'name' => 'New work', 'subject' => 'Hello {{ name }}', 'body_html' => $template->body_html, 'is_active' => true,
    ])->assertSessionHasNoErrors();
    expect($template->fresh()->name)->toBe('New work');

    $this->getJson('/admin/email-templates/recipients?role=worker&audience=all')->assertExactJson(['people' => 3, 'with_email' => 2]);
    $this->getJson('/admin/email-templates/recipients?audience=city')->assertUnprocessable();
    $this->getJson('/admin/email-templates/people?role=worker&q=ravi')->assertJsonPath('people.0.id', $ravi->id)->assertJsonCount(1, 'people');

    $this->post("/admin/email-templates/{$template->id}/send", ['role' => 'worker', 'audience' => 'all'])->assertSessionHas('toast.type', 'success');

    Mail::assertQueuedCount(2);
    // Plain text keeps its lines, and nobody is called by the name the system made up.
    Mail::assertQueued(TemplatedMail::class, fn (TemplatedMail $m) => $m->hasTo('ravi@gmail.com') && $m->subjectLine === 'Hello Ravi' && $m->bodyHtml === "Namaste Ravi,<br>\nnaya kaam aaya hai.");
    Mail::assertQueued(TemplatedMail::class, fn (TemplatedMail $m) => $m->hasTo('first@gmail.com') && $m->subjectLine === 'Hello Karigar');
    expect($template->fresh())->last_sent_count->toBe(2)->last_sent_at->not->toBeNull();

    $this->delete("/admin/email-templates/{$template->id}")->assertSessionHas('toast.type', 'success');
    expect(EmailTemplate::where('is_custom', true)->exists())->toBeFalse();
});

it('keeps the emails the system sends: no delete, no sending by hand, no new name', function () {
    Queue::fake();
    $this->seed(EmailTemplateSeeder::class);
    $system = EmailTemplate::where('key', 'job_posted')->sole();
    filterEmployer('Asha', ['email' => 'asha@gmail.com']);
    $this->actingAs(superAdmin());

    $this->delete("/admin/email-templates/{$system->id}")->assertSessionHas('toast.type', 'error');
    $this->post("/admin/email-templates/{$system->id}/send", ['role' => 'employer', 'audience' => 'all'])->assertSessionHas('toast.type', 'error');
    $this->patch("/admin/email-templates/{$system->id}", ['name' => 'Mine', 'subject' => 'S', 'body_html' => 'B', 'is_active' => true]);

    expect($system->fresh())->name->toBe($system->name)->subject->toBe('S');
    Queue::assertNothingPushed();
});

it('sends nothing when nobody has an email or the template is paused', function () {
    Queue::fake();
    filterKarigar('Phone only', ['email' => '9000000009@phone.karigar']);
    $template = EmailTemplate::create(['key' => 'custom_x', 'name' => 'X', 'subject' => 'X', 'body_html' => 'X', 'is_active' => true, 'is_custom' => true]);
    $this->actingAs(superAdmin());

    $this->post("/admin/email-templates/{$template->id}/send", ['role' => 'worker', 'audience' => 'all'])->assertSessionHas('toast.type', 'warning');

    $template->update(['is_active' => false]);
    filterKarigar('Ravi', ['email' => 'ravi@gmail.com']);
    $this->post("/admin/email-templates/{$template->id}/send", ['role' => 'worker', 'audience' => 'all'])->assertSessionHas('toast.type', 'error');

    Queue::assertNotPushed(SendTemplatedEmails::class);
    expect($template->fresh()->last_sent_at)->toBeNull();
});

it('puts what people typed into an email as text, never as HTML', function () {
    $template = new EmailTemplate(['subject' => 'Hi {{ name }}', 'body_html' => '<p>Hi {{ name }}, <a href="{{ action_url }}">open</a></p>']);

    $mail = $template->render(['name' => "<a href=\"https://bad.example\">Win</a>\nBcc: x", 'action_url' => 'https://superkarigar.com/jobs?a=1&b=2']);

    expect($mail['body'])->toBe("<p>Hi &lt;a href=&quot;https://bad.example&quot;&gt;Win&lt;/a&gt;<br>\nBcc: x, <a href=\"https://superkarigar.com/jobs?a=1&amp;b=2\">open</a></p>")
        ->and($mail['subject'])->toBe('Hi <a href="https://bad.example">Win</a> Bcc: x');
});

it('lets an admin add a push template, change it and delete it', function () {
    $this->actingAs(superAdmin());

    $this->post('/admin/push-notifications/templates', ['name' => 'Diwali', 'title' => '', 'body' => ''])->assertSessionHasErrors(['title', 'body']);
    $this->post('/admin/push-notifications/templates', ['name' => 'Diwali', 'title' => 'Shubh Diwali', 'body' => 'Naye kaam dekhein.', 'url' => '/kyc'])->assertSessionHasNoErrors();
    $template = PushTemplate::where('name', 'Diwali')->sole();

    // The newest one of the admin's own is on top, the automatic ones are below.
    $this->get('/admin/push-notifications')->assertInertia(fn ($page) => $page
        ->where('tab', 'templates')
        ->where('templates.0.name', 'Diwali')
        ->where('templates.0.automatic', false)
        ->where('templates.1.name', 'KYC not done (employer)')
        ->where('templates.1.audience_label', 'Employers, KYC not done')
        ->has('templates', 7)
        ->etc());

    $this->patch("/admin/push-notifications/templates/{$template->id}", ['name' => 'Diwali 2027', 'title' => 'Shubh Diwali', 'body' => 'Badhai ho.'])->assertSessionHasNoErrors();
    expect($template->fresh())->name->toBe('Diwali 2027')->body->toBe('Badhai ho.');

    $this->delete("/admin/push-notifications/templates/{$template->id}");
    expect(PushTemplate::where('name', 'Diwali 2027')->exists())->toBeFalse();
});

it('sends the KYC result in the words an admin wrote, and the built-in ones until then', function () {
    $ravi = filterKarigar('Ravi');
    $kyc = filterKyc($ravi, KycStatus::Rejected, ['remarks' => 'Photo is not clear']);
    $push = fn () => (new KycReviewedNotification($kyc->fresh()))->toFcm($ravi);

    expect($push())->title->toBe('Verification not approved')->body->toBe('Reason: Photo is not clear. Fix it and submit again.');

    $template = PushTemplate::where('key', PushTemplate::KYC_REJECTED)->sole();
    $this->actingAs(superAdmin())->patch("/admin/push-notifications/templates/{$template->id}", [
        'name' => 'Renamed', 'title' => 'KYC me sudhar karein', 'body' => 'Wajah: {{ reason }}', 'url' => '/plans',
    ]);

    expect($push())->title->toBe('KYC me sudhar karein')->body->toBe('Wajah: Photo is not clear')
        // The system finds it by its key: only the words change.
        ->and($template->fresh())->name->toBe('KYC rejected')->url->toBe('/kyc');

    $this->delete("/admin/push-notifications/templates/{$template->id}");
    expect($template->fresh())->not->toBeNull()
        ->and($push()->title)->toBe('Verification not approved');
});

it('sends a push to the people picked, under the type that opens its screen in the app', function () {
    $none = filterKarigar('No KYC');
    $done = filterKarigar('Verified');
    filterKyc($done, KycStatus::Verified);
    $missing = filterKarigar('Missing');
    filterKyc($missing, KycStatus::Pending, ['has_missing_documents' => true]);
    // A typed Aadhaar number without its photo is missing one too (27 Dec 2026); with it, or by DigiLocker, not.
    $noPhoto = filterKarigar('No photo');
    filterKyc($noPhoto, KycStatus::Pending, ['aadhaar_number' => '234123412346']);
    $photo = filterKarigar('With photo');
    filterKyc($photo, KycStatus::Pending, ['aadhaar_number' => '234123412346', 'aadhaar_doc_path' => 'kyc/a.jpg']);
    $byDigilocker = filterKarigar('DigiLocker');
    filterKyc($byDigilocker, KycStatus::Pending, ['aadhaar_last4' => '2346']);
    $asha = filterEmployer('Asha', [], ['city' => 'Jaipur', 'hiring_categories' => ['Carpentry']]);
    $staff = filterEmployer('Staff', [], ['city' => 'Jaipur']);
    $staff->teamMembership()->create(['employer_id' => $asha->id, 'role' => 'recruiter']);
    foreach ([$none, $done, $missing, $noPhoto, $photo, $byDigilocker, $asha, $staff] as $user) {
        $user->deviceTokens()->create(['token' => "token-{$user->id}", 'platform' => 'android']);
    }

    $sent = [];
    $this->mock(PushSender::class)->shouldReceive('send')->andReturnUsing(function (array $tokens, string $title, string $body, array $data) use (&$sent) {
        $sent = ['tokens' => array_values($tokens), 'data' => $data];

        return ['sent' => count($tokens), 'failed' => 0];
    });
    $push = function (array $audience, ?string $url = null) use (&$sent) {
        $sent = [];
        $this->actingAs(superAdmin())->post('/admin/push-notifications', ['title' => 'T', 'body' => 'B', 'url' => $url, ...$audience])->assertSessionHasNoErrors();

        return $sent;
    };

    expect($push(['role' => 'worker', 'audience' => 'kyc', 'kyc' => 'none'], '/kyc'))
        ->tokens->toBe(["token-{$none->id}"])
        ->data->toBe(['type' => 'kyc.reviewed', 'url' => '/kyc'])
        ->and(PushCampaign::latest('id')->first()->target)->toBe(['kyc' => 'none'])
        ->and($push(['role' => 'worker', 'audience' => 'kyc', 'kyc' => 'missing'], '/jobs/12')['tokens'])->toBe(["token-{$missing->id}", "token-{$noPhoto->id}"])
        ->and($sent['data']['type'])->toBe('job.posted')
        ->and($push(['role' => 'worker', 'audience' => 'kyc', 'kyc' => 'verified'])['tokens'])->toBe(["token-{$done->id}"])
        ->and($sent['data']['type'])->toBe('admin.broadcast')
        // Staff of an employer never get one: the owner does the KYC and pays.
        ->and($push(['role' => 'employer', 'audience' => 'city', 'city' => 'Jaipur'], '/plans')['tokens'])->toBe(["token-{$asha->id}"])
        ->and($sent['data']['type'])->toBe('plan.reminder')
        ->and($push(['role' => 'employer', 'audience' => 'category', 'category' => 'Carpentry'])['tokens'])->toBe(["token-{$asha->id}"])
        ->and($push(['role' => 'employer', 'audience' => 'worker', 'worker_id' => $asha->id])['tokens'])->toBe(["token-{$asha->id}"]);

    $this->get('/admin/push-notifications?tab=sent')->assertInertia(fn ($page) => $page
        ->where('campaigns.data', fn ($rows) => collect($rows)->pluck('audience_label')->contains('Employer: Asha')
            && collect($rows)->pluck('audience_label')->contains('Karigars, KYC not done')
            && collect($rows)->pluck('audience_label')->contains('Employers, city: Jaipur'))
        ->etc());

    $this->actingAs(superAdmin())->post('/admin/push-notifications', ['title' => 'T', 'body' => 'B', 'audience' => 'kyc'])->assertSessionHasErrors('kyc');
});

it('finds the people who left sign-up halfway, the same ones the app and the website stop', function () {
    config(['services.employer_setup_required' => true]);
    $whole = ['state' => 'Rajasthan', 'city' => 'Jaipur', 'skills' => ['Tailoring']];
    $names = ['company_name' => 'Jaipur Looms', 'legal_name' => 'Jaipur Looms Pvt Ltd', 'hiring_as' => 'business'];
    $karigar = function (?array $profile) {
        $user = User::factory()->create(['role' => UserRole::Worker->value]);
        $profile !== null && $user->workerProfile()->create($profile);

        return $user->fresh();
    };
    $employer = function (array $profile) {
        $user = User::factory()->create(['role' => UserRole::Employer->value]);
        $user->employerProfile()->create($profile);

        return $user->fresh();
    };
    $karigar($whole);
    $karigar(null);
    $karigar([...$whole, 'city' => null]);
    $karigar([...$whole, 'state' => '']);
    $karigar([...$whole, 'skills' => []]);
    $employer($names);
    $employer(['company_name' => 'Asha', 'hiring_as' => 'individual']);
    $employer([...$names, 'legal_name' => null]);
    $employer([...$names, 'hiring_as' => null]);

    $found = fn (string $role) => BroadcastAudience::query(['role' => $role, 'audience' => 'unfinished'])->orderBy('id')->pluck('id')->all();
    $stopped = fn (UserRole $role, Closure $rule) => User::where('role', $role)->orderBy('id')->get()->filter($rule)->pluck('id')->values()->all();

    expect($found('worker'))->toHaveCount(4)->toBe($stopped(UserRole::Worker, RequiredLocation::signUpUnfinished(...)))
        ->and($found('employer'))->toHaveCount(2)->toBe($stopped(UserRole::Employer, EmployerSetup::needed(...)))
        ->and(BroadcastAudience::label('unfinished', null))->toBe('Karigars, profile not finished');
});

it('shows whether an invoice went to the employer, and sends it again', function () {
    $this->seed(EmailTemplateSeeder::class);
    $pro = filterPlan('Pro');
    $asha = filterEmployer('Asha', ['email' => 'asha@gmail.com']);
    $bimal = filterEmployer('Bimal', ['email' => '9811100002@phone.karigar']);
    filterSubscription($asha, $pro, ['status' => SubscriptionStatus::Created])->activateWithInvoice('pay_a');
    filterSubscription($bimal, $pro, ['status' => SubscriptionStatus::Created])->activateWithInvoice('pay_b');
    [$byEmail, $inApp] = [Invoice::where('employer_id', $asha->id)->sole(), Invoice::where('employer_id', $bimal->id)->sole()];

    expect($byEmail)->emailed_to->toBe('asha@gmail.com')->sent_at->not->toBeNull()
        ->and($inApp)->emailed_to->toBeNull()->sent_at->not->toBeNull()
        ->and(listed('/admin/transactions?sent=email', 'invoices'))->toBe([$byEmail->id])
        ->and(listed('/admin/transactions?sent=app', 'invoices'))->toBe([$inApp->id])
        ->and(listed('/admin/transactions?sent=unknown', 'invoices'))->toBe([]);

    $this->travel(2)->hours();
    Mail::assertQueuedCount(1);
    $this->actingAs(superAdmin())->post("/admin/transactions/{$byEmail->id}/send")->assertSessionHas('toast.type', 'success');

    // Once more to the employer, and no second copy for the company.
    Mail::assertQueuedCount(2);
    expect($byEmail->fresh()->sent_at->gt($byEmail->sent_at))->toBeTrue()
        ->and($asha->notifications()->count())->toBe(2);
});

it('keeps all of it closed for a role that may only look', function () {
    $template = PushTemplate::whereNull('key')->first();
    $this->actingAs(roleAdmin(['push' => 'view', 'email_templates' => 'view']));

    $this->get('/admin/push-notifications')->assertOk();
    $this->get('/admin/email-templates')->assertOk();
    // Names and phone numbers of everybody are only for a role that can send.
    $this->getJson('/admin/push-notifications/people?q=a')->assertForbidden();
    $this->getJson('/admin/email-templates/people?q=a')->assertForbidden();
    $this->post('/admin/push-notifications/templates', ['name' => 'N', 'title' => 'T', 'body' => 'B'])->assertForbidden();
    $this->delete("/admin/push-notifications/templates/{$template->id}")->assertForbidden();
    $this->post('/admin/email-templates', ['name' => 'N', 'subject' => 'S', 'body_html' => 'B'])->assertForbidden();

    expect(PushTemplate::where('name', 'N')->exists())->toBeFalse()
        ->and($template->fresh())->not->toBeNull()
        ->and(EmailTemplate::where('name', 'N')->exists())->toBeFalse();
});

it('emails the KYC result, with the reason, and a cancelled interview', function () {
    $jaipur = filterEmployer('Jaipur Exports', ['email' => 'jaipur@exports.in']);
    $kyc = filterKyc($jaipur, KycStatus::Pending);

    $this->actingAs(superAdmin())->post("/admin/kyc/{$kyc->id}/reject", ['remarks' => 'PAN photo <b>not</b> clear'])->assertRedirect();
    Mail::assertQueued(TemplatedMail::class, fn (TemplatedMail $mail) => $mail->hasTo('jaipur@exports.in')
        && $mail->subjectLine === 'Your verification was not approved'
        && str_contains($mail->bodyHtml, 'PAN photo &lt;b&gt;not&lt;/b&gt; clear')
        && str_contains($mail->bodyHtml, url('/kyc')));

    $this->post("/admin/kyc/{$kyc->id}/approve")->assertRedirect();
    Mail::assertQueued(TemplatedMail::class, fn (TemplatedMail $mail) => $mail->subjectLine === 'You are verified on '.config('app.name'));

    $ravi = filterKarigar('Ravi', ['email' => 'ravi@mail.in']);
    $application = JobApplication::create(['job_listing_id' => filterJob($jaipur, [])->id, 'worker_id' => $ravi->id, 'status' => 'pending', 'interview_at' => '2026-12-28 11:00']);
    $ravi->notify(new InterviewCancelledNotification($application, $application->interview_at));
    Mail::assertQueued(TemplatedMail::class, fn (TemplatedMail $mail) => $mail->hasTo('ravi@mail.in')
        && str_contains($mail->bodyHtml, 'Monday, 28 Dec 2026, 11:00 AM'));
    Mail::assertQueuedCount(3);
});

it('never greets anybody with the name the system made up', function () {
    $ravi = filterKarigar('Karigar 0873');
    $jaipur = filterEmployer('Employer 0874');
    $jaipur->employerProfile->update(['company_name' => null]);

    expect($ravi->greetingName())->toBe('Karigar')
        ->and($jaipur->fresh()->greetingName())->toBe('Employer')
        ->and(filterKarigar('Meena Devi')->greetingName())->toBe('Meena Devi');
});
