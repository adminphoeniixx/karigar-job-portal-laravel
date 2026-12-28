<?php

use App\Enums\UserRole;
use App\Models\Setting;
use App\Models\User;
use App\Support\KycRequirements;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * QA 17 Dec 2026: on the website an employer signed up with only a mobile
 * number and OTP, was named "Employer 1720" and could post jobs without ever
 * giving a company name. Now "Set up your profile" (the app's sign-up steps)
 * comes first.
 */
beforeEach(function () {
    config(['scout.driver' => 'null', 'services.employer_setup_required' => true, 'services.employer_kyc_at_sign_up_since' => '2026-12-28 00:00:00']);
    Setting::set('employer_verification_enabled', '1');
});

function newWebEmployer(string $phone = '9582371720'): User
{
    return User::factory()->create(['role' => UserRole::Employer->value, 'name' => 'Employer '.substr($phone, -4), 'phone' => $phone]);
}

function setupAnswers(array $extra = []): array
{
    return [
        'name' => 'Naina Kapoor',
        'hiring_as' => 'business',
        'company_name' => 'Rare Threads By Naina',
        'legal_name' => 'Naina Kapoor',
        'industry' => 'Manufacturing',
        'company_size' => '11–50',
        'hiring_categories' => ['Tailoring', 'Kadhai / Embroidery'],
        'state' => 'Uttar Pradesh',
        'city' => 'Noida',
        'area' => 'Sector 63',
        'address' => 'B-12',
        ...$extra,
    ];
}

it('sends a new employer from the OTP straight to Set up your profile', function () {
    $this->post('/otp/send', ['phone' => '9876501299']);

    $this->post('/employer/otp/verify', ['phone' => '9876501299', 'otp' => Cache::get('phone_otp.9876501299')])
        ->assertRedirect('/employer/setup');

    $this->get('/employer/setup')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('employer/Setup')
            // "Employer 1299" is not offered as their name.
            ->where('saved.name', '')
            ->has('options.industries')
            ->has('options.hiring_skills'));
});

it('keeps the dashboard, job posting and other employer pages closed until setup is done', function () {
    $employer = newWebEmployer();

    $this->actingAs($employer);
    $this->get('/dashboard')->assertRedirect('/employer/setup');
    $this->get('/employer/jobs/create')->assertRedirect('/employer/setup');
    $this->get('/employer/profile')->assertRedirect('/employer/setup');
    $this->post('/employer/jobs', ['title' => 'Tailor'])->assertRedirect('/employer/setup');
    $this->getJson('/employer/jobs/suggest-category?title=Tailor')->assertStatus(409)->assertJsonPath('code', 'setup_required');

    // Buying a plan (the /pricing "Buy" flow) and public pages stay open.
    $this->get('/subscription')->assertOk();
    $this->get('/jobs')->assertOk();
});

it('will not finish without a company name or a real name', function () {
    $employer = newWebEmployer();

    $this->actingAs($employer)->post('/employer/setup', setupAnswers(['company_name' => '']))
        ->assertSessionHasErrors('company_name');

    $this->actingAs($employer)->post('/employer/setup', setupAnswers(['name' => 'Employer 1720']))
        ->assertSessionHasErrors('name');

    $this->actingAs($employer)->post('/employer/setup', setupAnswers(['area' => '', 'hiring_categories' => []]))
        ->assertSessionHasErrors(['area', 'hiring_categories']);

    expect($employer->fresh()->employerProfile?->hiring_as)->toBeNull();
});

it('saves the profile and opens the panel while verification is off', function () {
    Setting::set('kyc_verification_enabled', '0');
    $employer = newWebEmployer();

    $this->actingAs($employer)->post('/employer/setup', setupAnswers(['gstin' => '09AAACH7409R1ZZ']))
        ->assertRedirect('/dashboard');

    $employer->refresh();
    $profile = $employer->employerProfile;
    expect($employer->name)->toBe('Naina Kapoor')
        ->and($profile->company_name)->toBe('Rare Threads By Naina')
        ->and($profile->hiring_as)->toBe('business')
        ->and($profile->area)->toBe('Sector 63')
        ->and($profile->hiring_categories)->toBe(['Tailoring', 'Kadhai / Embroidery'])
        // No step 5, no GST.
        ->and($profile->gstin)->toBeNull();

    $this->get('/employer/setup')->assertRedirect('/dashboard');
    // Past setup: the job form opens (a plan is only needed to go live).
    $this->get('/employer/jobs/create')->assertOk();
});

it('asks a business for GST or PAN, with no way to skip it', function () {
    $employer = newWebEmployer();

    $this->actingAs($employer)->post('/employer/setup', setupAnswers())
        ->assertSessionHasErrors('pan_number');

    // On to the document photos, as the app opens its KYC screen (17 Dec QA).
    $this->actingAs($employer)->post('/employer/setup', setupAnswers(['pan_number' => 'AAACH7409R']))
        ->assertRedirect('/kyc');

    expect($employer->fresh()->employerProfile->hiring_as)->toBe('business');

    // The proofs page already holds the PAN typed on step 5.
    $this->actingAs($employer->fresh())->get('/kyc')->assertInertia(fn ($page) => $page
        ->where('business.pan_number', 'AAACH7409R'));
});

it('lets someone hiring for their home finish without a company name', function () {
    $employer = newWebEmployer();

    $this->actingAs($employer)->post('/employer/setup', setupAnswers([
        'hiring_as' => 'individual', 'company_name' => '', 'industry' => 'Clothes & stitching',
        'hiring_frequency' => 'occasional', 'company_size' => '',
    ]))->assertRedirect('/kyc');

    $profile = $employer->fresh()->employerProfile;
    expect($profile->hiring_as)->toBe('individual')
        ->and($profile->company_name)->toBeNull()
        ->and($profile->hiring_frequency)->toBe('occasional');

    // The proofs form already knows the type and the name.
    $this->actingAs($employer->fresh())->get('/kyc')->assertInertia(fn ($page) => $page
        ->where('business.business_type', 'individual')
        ->where('business.legal_name', 'Naina Kapoor'));

    // Their public name is their own.
    expect($employer->fresh()->businessName())->toBe('Naina Kapoor');
});

it('asks a household how often they hire', function () {
    $this->actingAs(newWebEmployer())->post('/employer/setup', setupAnswers([
        'hiring_as' => 'individual', 'company_name' => '', 'industry' => 'Clothes & stitching',
    ]))->assertSessionHasErrors('hiring_frequency');
});

it('does not stop an employer who finished sign-up in the app', function () {
    $owner = newWebEmployer();
    $owner->forceFill(['created_at' => '2026-12-20 10:00:00'])->save();
    $owner->employerProfile()->create(['company_name' => 'Rare Threads', 'legal_name' => 'Naina Kapoor', 'hiring_as' => 'business']);

    $this->actingAs($owner)->get('/employer/jobs/create')->assertOk();
    $this->actingAs($owner)->get('/employer/profile')->assertOk();
});

it('keeps the company name on the profile page for a business', function () {
    $employer = newWebEmployer();
    $employer->forceFill(['created_at' => '2026-12-20 10:00:00'])->save();
    $employer->employerProfile()->create(['company_name' => 'Rare Threads', 'legal_name' => 'Naina Kapoor', 'hiring_as' => 'business']);

    $this->actingAs($employer)->patch('/employer/profile', ['company_name' => ''])
        ->assertSessionHasErrors('company_name');

    expect($employer->fresh()->employerProfile->company_name)->toBe('Rare Threads');
});

it('ends sign-up with the documents: the panel stays closed until they are sent', function () {
    Storage::fake('private');
    $employer = newWebEmployer();
    $this->actingAs($employer)->post('/employer/setup', setupAnswers(['pan_number' => 'AAACH7409R']))->assertRedirect('/kyc');
    $employer->refresh();

    foreach (['/dashboard', '/employer/jobs/create', '/employer/profile', '/messages'] as $page) {
        $this->actingAs($employer)->get($page)->assertRedirect('/kyc');
    }
    $this->actingAs($employer)->get('/subscription')->assertOk();
    $this->actingAs($employer)->get('/kyc')->assertOk()->assertInertia(fn ($page) => $page->where('signingUp', true));

    $this->actingAs($employer)->post('/kyc', [
        'business_type' => 'individual', 'legal_name' => 'Naina Kapoor', 'registered_address' => 'B-12, Noida',
        'aadhaar_number' => '234123412346', 'aadhaar_doc' => UploadedFile::fake()->image('a.jpg', 800, 500),
        'address_proof_type' => array_key_first(KycRequirements::ADDRESS_PROOF_TYPES), 'address_proof_doc' => UploadedFile::fake()->image('b.jpg', 800, 500),
    ])->assertSessionHasNoErrors()->assertRedirect('/dashboard');

    // Sent is enough: nobody waits for the admin.
    $this->actingAs($employer->fresh())->get('/dashboard')->assertOk();
});

it('tells the app whether the KYC is still owed', function () {
    $employer = newWebEmployer();
    $needed = fn () => $this->actingAs($employer->fresh(), 'sanctum')->getJson('/api/v1/employer/kyc')->assertOk()->json('kyc_needed');
    expect($needed())->toBeTrue();
    $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('user.kyc_needed', true);

    // Finished before the rule: not asked, not even while its legal name is missing.
    $employer->employerProfile()->create(['company_name' => 'Rare Threads', 'hiring_as' => 'business']);
    expect($needed())->toBeTrue();
    $employer->forceFill(['created_at' => '2026-12-20 10:00:00'])->save();
    expect($needed())->toBeFalse();
    $this->actingAs($employer->fresh())->get('/employer/setup')->assertInertia(fn ($page) => $page->where('options.verification', false));
    $this->actingAs($employer->fresh())->post('/employer/setup', setupAnswers())->assertRedirect('/dashboard');

    $employer->forceFill(['created_at' => now()])->save();
    config(['services.msg91.test_phone' => $employer->phone]);
    expect($needed())->toBeFalse();
});
