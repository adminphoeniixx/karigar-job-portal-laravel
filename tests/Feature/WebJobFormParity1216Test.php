<?php

use App\Enums\UserRole;
use App\Mail\TemplatedMail;
use App\Models\ContactEmailVerification;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

// The website's job form asks what the app asks (tester, 16 Dec 2026): the
// area, a bonus range, qualifications, who takes a fee, and the company's
// contact with its email proved by a code.

beforeEach(function () {
    config(['scout.driver' => 'null', 'services.ai.key' => null]);

    $this->employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $this->employer->employerProfile()->create([
        'company_name' => 'Ramesh Textiles', 'address' => '12 Industrial Area', 'area' => 'Sitapura', 'city' => 'Jaipur', 'state' => 'Rajasthan',
    ]);
    giveJobPlan($this->employer);
});

/** @return array<string, mixed> what the website's job form sends on Post job */
function webJobPayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'Block Printer', 'description' => "Prints fabric by **hand**.\n• Own tools\n• 2 years", 'category' => 'Block Printing',
        'vacancies' => 2, 'city' => 'Jaipur', 'state' => 'Rajasthan', 'area' => 'Malviya Nagar', 'wage_type' => 'monthly',
        'wage_min' => 18000, 'wage_max' => 22000, 'status' => 'active', 'contact_mode' => 'call',
        'requires_worker_fee' => true, 'worker_fee_amount' => 500, 'worker_fee_purpose' => 'other',
        'worker_fee_receiver' => 'contractor', 'worker_fee_note' => 'For the safety shoes.',
        'reach' => 'nearby', 'reach_km' => 5,
        'incentive_min' => 1000, 'incentive_max' => 2500, 'incentive_type' => 'Overtime',
        'qualifications' => ['10th pass'], 'certifications' => ['ITI trade certificate'],
        'hiring_urgency' => 'soon',
        'contact_name' => 'Ramesh', 'contact_designation' => 'Owner', 'contact_phone' => '9876543210',
        'contact_company' => 'Ramesh Textiles', 'contact_email' => 'hr@ramesh.in',
        'contact_address' => '12 Industrial Area, Jaipur 302017',
    ], $overrides);
}

test('the website verifies a contact email with a code, answering JSON', function () {
    Mail::fake();
    $this->actingAs($this->employer);

    // A bad email is a 422 in JSON, not a redirect.
    $this->postJson('/employer/contact-email/send-code', ['email' => 'not-an-email'])->assertStatus(422)->assertJsonValidationErrors(['email']);

    $this->postJson('/employer/contact-email/send-code', ['email' => 'HR@Ramesh.in'])->assertOk()->assertJsonPath('verified', false);

    $code = null;
    Mail::assertQueued(TemplatedMail::class, function (TemplatedMail $mail) use (&$code) {
        preg_match('/\d{6}/', $mail->subjectLine, $found);
        $code = $found[0] ?? null;

        return $mail->hasTo('hr@ramesh.in');
    });

    $this->postJson('/employer/contact-email/verify', ['email' => 'hr@ramesh.in', 'code' => '12'])->assertStatus(422);
    $this->postJson('/employer/contact-email/verify', ['email' => 'hr@ramesh.in', 'code' => $code === '111111' ? '222222' : '111111'])
        ->assertStatus(422)->assertJsonValidationErrors(['code']);
    $this->postJson('/employer/contact-email/verify', ['email' => 'hr@ramesh.in', 'code' => $code])->assertOk()->assertJsonPath('verified', true);

    $this->postJson('/employer/contact-email/send-code', ['email' => 'hr@ramesh.in'])->assertOk()->assertJsonPath('verified', true);
});

test('a job posted from the website needs the contact email proved, then keeps every app field', function () {
    $this->actingAs($this->employer)->post('/employer/jobs', webJobPayload())->assertSessionHasErrors('contact_email');
    expect(JobListing::count())->toBe(0);

    ContactEmailVerification::create(['user_id' => $this->employer->id, 'email' => 'hr@ramesh.in', 'verified_at' => now()]);

    $this->actingAs($this->employer)->post('/employer/jobs', webJobPayload())->assertSessionHasNoErrors();

    $job = JobListing::sole();
    expect($job->area)->toBe('Malviya Nagar')
        ->and((float) $job->incentive_min)->toBe(1000.0)
        ->and($job->qualifications)->toBe(['10th pass'])
        ->and($job->certifications)->toBe(['ITI trade certificate'])
        ->and($job->worker_fee_receiver)->toBe('contractor')
        ->and($job->worker_fee_note)->toBe('For the safety shoes.')
        ->and($job->contact_company)->toBe('Ramesh Textiles')
        ->and($job->contact_address)->toBe('12 Industrial Area, Jaipur 302017')
        ->and($job->description)->toContain('**hand**')->toContain('• Own tools');
});

test('an apply-only job from the website asks for no contact', function () {
    $this->actingAs($this->employer)->post('/employer/jobs', webJobPayload([
        'contact_mode' => 'apply', 'contact_name' => '', 'contact_designation' => '', 'contact_phone' => '',
        'contact_company' => '', 'contact_email' => '', 'contact_address' => '',
    ]))->assertSessionHasNoErrors();

    expect(JobListing::sole()->contact_mode)->toBe('apply');
});

test('the job form gets the business profile to fill from, and an edit knows a proved email', function () {
    $this->actingAs($this->employer)->get('/employer/jobs/create')->assertInertia(fn (Assert $page) => $page
        ->component('jobs/Form')
        ->where('savedCompany.name', 'Ramesh Textiles')
        ->where('savedCompany.address', '12 Industrial Area, Sitapura, Jaipur, Rajasthan')
        ->has('detailOptions.qualifications')
        ->has('detailOptions.certifications'));

    ContactEmailVerification::create(['user_id' => $this->employer->id, 'email' => 'hr@ramesh.in', 'verified_at' => now()]);
    $this->actingAs($this->employer)->post('/employer/jobs', webJobPayload())->assertSessionHasNoErrors();
    $job = JobListing::sole();

    $this->actingAs($this->employer)->get("/employer/jobs/{$job->id}/edit")->assertInertia(fn (Assert $page) => $page
        ->where('contactEmailVerified', true));
});

test('the website AI drafts read the details filled in so far, as the app sends them', function () {
    config(['services.ai.key' => 'test-key']);
    Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode(['suggestions' => ['A draft.']])]]]])]);

    $this->actingAs($this->employer)
        ->getJson('/employer/jobs/suggest-description?'.http_build_query([
            'title' => 'Block printer', 'details' => ['Shift: Day · 9:00 AM – 6:00 PM', 'Working days: Mon–Sat'],
        ]))
        ->assertOk();

    Http::assertSent(fn ($request) => str_contains($request->data()['messages'][1]['content'] ?? '', 'Working days: Mon–Sat'));
});
