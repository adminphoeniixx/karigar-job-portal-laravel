<?php

use App\Enums\UserRole;
use App\Mail\TemplatedMail;
use App\Models\ContactEmailVerification;
use App\Models\JobListing;
use App\Models\User;
use App\Support\IndiaAreas;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config(['scout.driver' => 'null']);

    $this->employer = User::factory()->create([
        'role' => UserRole::Employer->value, 'email' => '9000011111@phone.karigar', 'email_verified_at' => null,
    ]);
    $this->employer->employerProfile()->create(['company_name' => 'Boutique']);
    giveJobPlan($this->employer);
});

/** @return array<string, mixed> what the 2026-12-01 app sends on Post job */
function fullJobPayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'Block Printer', 'description' => 'Prints fabric by hand.', 'category' => 'Block Printing',
        'vacancies' => 2, 'city' => 'Jaipur', 'state' => 'Rajasthan', 'area' => 'Malviya Nagar',
        'wage_min' => 18000, 'wage_max' => 22000, 'status' => 'active', 'contact_mode' => 'apply',
        'requires_worker_fee' => false, 'reach' => 'nearby', 'reach_km' => 5,
        'incentive_min' => 1000, 'incentive_max' => 2500, 'incentive_type' => 'Overtime',
        'qualifications' => ['10th pass', ' 10th  pass ', 'ITI'], 'certifications' => ['Skill India (PMKVY) certificate'],
        'hiring_urgency' => 'soon',
        'contact_name' => 'Ramesh', 'contact_designation' => 'Owner', 'contact_phone' => '9876543210',
        'contact_company' => 'Ramesh Textiles', 'contact_email' => 'hr@ramesh.in',
        'contact_address' => '12 Industrial Area, Jaipur 302017',
    ], $overrides);
}

function verifyContactEmail(User $employer, string $email = 'hr@ramesh.in'): void
{
    ContactEmailVerification::create(['user_id' => $employer->id, 'email' => $email, 'verified_at' => now()]);
}

test('a city lists its areas, each with a point, and the reference offers them', function () {
    $areas = collect($this->getJson('/api/v1/reference/areas?state=rajasthan&city=jaipur')->assertOk()->json('areas'));

    expect($areas->pluck('name'))->toContain('Malviya Nagar', 'Mansarovar', 'Vaishali Nagar')
        ->and($areas->firstWhere('name', 'Malviya Nagar')['latitude'])->toBeGreaterThan(26)
        ->and(IndiaAreas::find('malviya nagar', 'Jaipur', 'Rajasthan'))->not->toBeNull();

    // A town whose post offices have no map point still gets them, by name and PIN.
    expect(collect(IndiaAreas::for('Maharashtra', 'Bhusawal'))->pluck('name'))->toContain('Bhusawal', 'Bhusawal Kutchery');

    $this->getJson('/api/v1/reference/areas?state=Nowhere&city=Jaipur')->assertOk()->assertJson(['areas' => []]);
    $this->getJson('/api/v1/reference')->assertOk()->assertJsonPath('qualifications.0', 'Not required');
});

test('a job posts with its area, pin, bonus range, qualifications and full contact', function () {
    verifyContactEmail($this->employer);
    Sanctum::actingAs($this->employer);

    $id = $this->postJson('/api/v1/employer/jobs', fullJobPayload())->assertSuccessful()->json('job.id');

    $job = JobListing::findOrFail($id);
    $area = IndiaAreas::find('Malviya Nagar', 'Jaipur', 'Rajasthan');

    expect($job->area)->toBe('Malviya Nagar')
        ->and((float) $job->latitude)->toEqualWithDelta($area['latitude'], 0.0001)
        ->and($job->qualifications)->toBe(['10th pass', 'ITI'])
        ->and($job->contact_company)->toBe('Ramesh Textiles');

    $this->getJson("/api/v1/employer/jobs/{$id}")->assertOk()
        ->assertJsonPath('data.area', 'Malviya Nagar')
        ->assertJsonPath('data.incentive_label', '₹1,000 – ₹2,500 a month · Overtime')
        ->assertJsonPath('data.hiring_urgency_label', 'Within 1–2 weeks')
        ->assertJsonPath('data.contact_email', 'hr@ramesh.in')
        ->assertJsonPath('data.contact_email_verified', true);
});

test('a client that asks for the whole contact must fill it on a live job karigars may call', function () {
    Sanctum::actingAs($this->employer);

    $this->postJson('/api/v1/employer/jobs', fullJobPayload([
        'contact_mode' => 'both', 'contact_name' => '', 'contact_designation' => '', 'contact_phone' => null,
        'contact_company' => '', 'contact_email' => '', 'contact_address' => '',
    ]))->assertStatus(422)->assertJsonValidationErrors([
        'contact_name', 'contact_designation', 'contact_phone', 'contact_company', 'contact_email', 'contact_address',
    ]);

    // The email must be proved.
    $this->postJson('/api/v1/employer/jobs', fullJobPayload(['contact_mode' => 'call']))
        ->assertStatus(422)->assertJsonValidationErrors(['contact_email']);

    // Apply in the app shows no contact, so it asks for none (tester, 2 Dec).
    $this->postJson('/api/v1/employer/jobs', fullJobPayload([
        'contact_name' => '', 'contact_designation' => '', 'contact_phone' => null,
        'contact_company' => '', 'contact_email' => '', 'contact_address' => '',
    ]))->assertSuccessful();

    // A draft waits, and an older client that sends no company is left alone.
    $this->postJson('/api/v1/employer/jobs', fullJobPayload(['status' => 'draft', 'contact_company' => '', 'contact_email' => '']))
        ->assertSuccessful();
    $old = fullJobPayload();
    unset($old['contact_company'], $old['contact_email'], $old['contact_address'], $old['contact_name'], $old['contact_designation'], $old['contact_phone']);
    $this->postJson('/api/v1/employer/jobs', $old)->assertSuccessful();
});

test('karigars see the contact only on a job that takes calls, and no urgent tag', function () {
    verifyContactEmail($this->employer);
    Sanctum::actingAs($this->employer);
    $apply = $this->postJson('/api/v1/employer/jobs', fullJobPayload())->json('job.id');
    $call = $this->postJson('/api/v1/employer/jobs', fullJobPayload(['contact_mode' => 'both', 'hiring_urgency' => 'immediate']))->json('job.id');
    JobListing::whereKey([$apply, $call])->update(['status' => 'active', 'published_at' => now()]);

    Sanctum::actingAs(User::factory()->create(['role' => UserRole::Worker->value]));

    $this->getJson("/api/v1/jobs/{$apply}")->assertOk()
        ->assertJsonMissingPath('data.contact_company')->assertJsonMissingPath('data.contact_email')
        ->assertJsonMissingPath('data.contact_address')->assertJsonMissingPath('data.contact_phone')
        ->assertJsonPath('data.qualifications', ['10th pass', 'ITI']);
    $this->getJson("/api/v1/jobs/{$call}")->assertOk()->assertJsonPath('data.contact_company', 'Ramesh Textiles');

    expect(collect($this->getJson('/api/v1/jobs?category=Block%20Printing')->json('data'))->pluck('urgent')->unique()->all())
        ->each->toBeFalse();
    expect(JobListing::findOrFail($apply)->forPublicPage()->toArray())->not->toHaveKeys(['contact_company', 'contact_email', 'contact_address']);
});

test('a fee needs its receiver, and an "other" fee its reason', function () {
    verifyContactEmail($this->employer);
    Sanctum::actingAs($this->employer);
    $fee = ['requires_worker_fee' => true, 'worker_fee_amount' => 500, 'worker_fee_purpose' => 'other', 'worker_fee_receiver' => '', 'worker_fee_note' => ''];

    $this->postJson('/api/v1/employer/jobs', fullJobPayload($fee))
        ->assertStatus(422)->assertJsonValidationErrors(['worker_fee_receiver', 'worker_fee_note']);

    $id = $this->postJson('/api/v1/employer/jobs', fullJobPayload([...$fee, 'worker_fee_receiver' => 'contractor', 'worker_fee_note' => 'Safety gear deposit']))
        ->assertSuccessful()->json('job.id');

    expect(JobListing::findOrFail($id)->detailFields())
        ->toMatchArray(['worker_fee_receiver' => 'contractor', 'worker_fee_receiver_label' => 'Contractor / Agent', 'worker_fee_note' => 'Safety gear deposit']);

    // The reason goes with another purpose; the receiver with no fee at all.
    $id = $this->postJson('/api/v1/employer/jobs', fullJobPayload([...$fee, 'worker_fee_purpose' => 'uniform', 'worker_fee_receiver' => 'employer', 'worker_fee_note' => 'x']))
        ->assertSuccessful()->json('job.id');
    expect(JobListing::findOrFail($id)->worker_fee_note)->toBeNull();

    $this->postJson('/api/v1/employer/jobs', fullJobPayload(['incentive_min' => 5000]))
        ->assertStatus(422)->assertJsonValidationErrors(['incentive_min']);
});

test('a contact email is verified with the code sent to it', function () {
    Mail::fake();
    Sanctum::actingAs($this->employer);

    $this->postJson('/api/v1/employer/contact-email/send-code', ['email' => 'HR@Ramesh.in'])
        ->assertOk()->assertJsonPath('verified', false);

    $code = null;
    Mail::assertQueued(TemplatedMail::class, function (TemplatedMail $mail) use (&$code) {
        preg_match('/\d{6}/', $mail->subjectLine, $found);
        $code = $found[0] ?? null;

        return $mail->hasTo('hr@ramesh.in');
    });

    $this->postJson('/api/v1/employer/contact-email/send-code', ['email' => 'hr@ramesh.in'])->assertStatus(429);
    $this->postJson('/api/v1/employer/contact-email/verify', ['email' => 'hr@ramesh.in', 'code' => $code === '111111' ? '222222' : '111111'])
        ->assertStatus(422)->assertJsonValidationErrors(['code']);
    $this->postJson('/api/v1/employer/contact-email/verify', ['email' => 'hr@ramesh.in', 'code' => $code])
        ->assertOk()->assertJsonPath('verified', true);

    $this->postJson('/api/v1/employer/contact-email/send-code', ['email' => 'hr@ramesh.in'])->assertOk()->assertJsonPath('verified', true);
    $this->postJson('/api/v1/employer/jobs', fullJobPayload())->assertSuccessful();
});

test('filling in the job form does not use up the contact email code limit', function () {
    // Every numeric throttle used to share one counter per user, so the
    // category suggestions typed into the form refused the code with a 429
    // before any was sent (employer 3965, 2 Dec).
    Mail::fake();
    Sanctum::actingAs($this->employer);

    foreach (range(1, 8) as $i) {
        $this->getJson('/api/v1/employer/jobs/suggest-category?title=Tailor')->assertOk();
    }

    $this->postJson('/api/v1/employer/contact-email/send-code', ['email' => 'hr@ramesh.in'])
        ->assertOk()->assertJsonPath('verified', false);
    Mail::assertQueued(TemplatedMail::class, fn (TemplatedMail $mail) => $mail->hasTo('hr@ramesh.in'));
});

test('an email typed into the profile still needs its code on a job', function () {
    // Phone sign-ups start with a verified placeholder; the app's profile
    // save used to carry that mark over to the real email (employer 3965).
    Mail::fake();
    $this->employer->forceFill(['email' => '9582371720@phone.karigar', 'email_verified_at' => now()])->save();
    Sanctum::actingAs($this->employer);

    $this->putJson('/api/v1/employer/profile', ['email' => 'kriti@phoeniixx.com'])->assertOk();

    expect($this->employer->fresh()->email_verified_at)->toBeNull();
    $this->postJson('/api/v1/employer/contact-email/send-code', ['email' => 'kriti@phoeniixx.com'])
        ->assertOk()->assertJsonPath('verified', false);
    $this->postJson('/api/v1/employer/jobs', fullJobPayload(['contact_mode' => 'both', 'contact_email' => 'kriti@phoeniixx.com']))
        ->assertStatus(422)->assertJsonValidationErrors(['contact_email']);
});

test('the sign-up area is kept, and dropped when the city changes without one', function () {
    Sanctum::actingAs($this->employer);

    $this->putJson('/api/v1/employer/profile', ['state' => 'Rajasthan', 'city' => 'Jaipur', 'area' => ' Malviya  Nagar '])
        ->assertOk()->assertJsonPath('data.area', 'Malviya Nagar');
    $this->putJson('/api/v1/employer/profile', ['about' => 'We print.'])->assertOk()->assertJsonPath('data.area', 'Malviya Nagar');
    $this->putJson('/api/v1/employer/profile', ['state' => 'Rajasthan', 'city' => 'Ajmer'])->assertOk()->assertJsonPath('data.area', null);
});
