<?php

use App\Enums\UserRole;
use App\Models\Setting;
use App\Models\User;

/** 27 Dec 2026: a company was saved as an email and had no legal name; both are now mandatory. */
beforeEach(function () {
    config(['scout.driver' => 'null', 'services.employer_setup_required' => true, 'services.employer_kyc_at_sign_up_since' => '2099-01-01']);
    Setting::set('employer_verification_enabled', '1');
});

function namedEmployer(array $profile = []): User
{
    $user = User::factory()->create(['role' => UserRole::Employer->value, 'name' => 'Naina Kapoor']);
    $user->employerProfile()->create(['hiring_as' => 'business', 'company_name' => 'Rare Threads', 'legal_name' => 'Rare Threads LLP', ...$profile]);

    return $user;
}

function namedSetup(array $extra = []): array
{
    return [
        'name' => 'Naina Kapoor', 'hiring_as' => 'business', 'company_name' => 'Rare Threads', 'legal_name' => 'Rare Threads LLP',
        'industry' => 'Manufacturing', 'hiring_categories' => ['Tailoring'], 'state' => 'Uttar Pradesh', 'city' => 'Noida', 'area' => 'Sector 63',
        ...$extra,
    ];
}

it('needs a business name and a legal name on sign-up', function (string $hiringAs) {
    $employer = User::factory()->create(['role' => UserRole::Employer->value]);

    $this->actingAs($employer)->post('/employer/setup', namedSetup(['hiring_as' => $hiringAs, 'company_name' => '', 'legal_name' => '']))
        ->assertSessionHasErrors(['company_name', 'legal_name']);
    $this->post('/employer/setup', namedSetup(['hiring_as' => $hiringAs, 'pan_number' => 'AAACH7409R']))->assertRedirect('/kyc');

    expect($employer->fresh()->employerProfile->legal_name)->toBe('Rare Threads LLP');
})->with(['business', 'contractor']);

it('asks neither of someone hiring for their home', function () {
    $employer = User::factory()->create(['role' => UserRole::Employer->value]);

    $this->actingAs($employer)->post('/employer/setup', namedSetup([
        'hiring_as' => 'individual', 'company_name' => '', 'legal_name' => '', 'hiring_frequency' => 'occasional',
    ]))->assertSessionHasNoErrors()->assertRedirect('/kyc');

    // Past the form: only the proofs are left.
    $this->actingAs($employer->fresh())->get('/kyc')->assertOk();
});

it('refuses an email, phone number or link as a name', function (string $value) {
    $this->actingAs(namedEmployer())->patch('/employer/profile', ['company_name' => $value, 'legal_name' => $value])
        ->assertSessionHasErrors(['company_name', 'legal_name']);
})->with(['shop0189@example.com', '9876543210', '+91 98765-43210', 'https://shop.example.com', 'www.shop.in']);

it('refuses them on the verification form too, in the app and on the web', function (string $value) {
    $form = ['business_type' => 'private_limited', 'legal_name' => $value, 'registered_address' => '12 MG Road, Noida'];
    $employer = namedEmployer();

    $this->actingAs($employer, 'sanctum')->postJson('/api/v1/employer/kyc', $form)->assertJsonValidationErrors('legal_name');
    $this->actingAs($employer)->post('/kyc', $form)->assertSessionHasErrors('legal_name');

    expect($employer->fresh()->employerProfile->legal_name)->toBe('Rare Threads LLP');
})->with(['shop0189@example.com', '9876543210', 'www.shop.in']);

it('accepts ordinary names', function (string $value) {
    $this->actingAs(namedEmployer())->patch('/employer/profile', ['company_name' => $value, 'legal_name' => $value])
        ->assertSessionHasNoErrors();
})->with(['99 Store', 'श्री साई कंस्ट्रक्शंस', 'M/s A. K. & Sons (Regd.)', 'Cafe @ 42']);

it('sends an existing business without the names back to setup once', function (array $profile) {
    $employer = namedEmployer($profile);

    $this->actingAs($employer)->get('/dashboard')->assertRedirect('/employer/setup');
    $this->get('/employer/setup')->assertOk()->assertInertia(fn ($page) => $page->where('saved.hiring_as', 'business'));
    $this->post('/employer/setup', namedSetup())->assertRedirect('/dashboard');
    $this->actingAs($employer->fresh())->get('/dashboard')->assertOk();
})->with([[['legal_name' => null]], [['company_name' => 'shop0189@example.com']], [['company_name' => null]]]);

it('will not blank the legal name on Edit profile, nor change it once verified', function () {
    $employer = namedEmployer();

    $this->actingAs($employer)->patch('/employer/profile', ['legal_name' => ''])->assertSessionHasErrors('legal_name');
    $this->patch('/employer/profile', ['legal_name' => 'Rare Threads Pvt Ltd'])->assertSessionHasNoErrors();

    $employer->kyc()->create(['status' => 'verified']);
    $this->actingAs($employer->fresh())->patch('/employer/profile', ['legal_name' => 'Someone Else'])->assertSessionHasErrors('legal_name');
    $this->patch('/employer/profile', ['legal_name' => 'Rare Threads Pvt Ltd', 'about' => 'Boutique'])->assertSessionHasNoErrors();

    expect($employer->fresh()->employerProfile->legal_name)->toBe('Rare Threads Pvt Ltd');
});

it('needs both on the admin edit too', function () {
    $employer = namedEmployer();

    $this->actingAs(superAdmin())
        ->post("/admin/employers/{$employer->id}/profile", ['name' => 'Naina', 'hiring_as' => 'business', 'company_name' => 'a@b.com', 'legal_name' => ''])
        ->assertSessionHasErrors(['company_name', 'legal_name']);
});

it('takes the legal name from the app, and lets builds without the box finish', function () {
    $employer = namedEmployer(['legal_name' => null]);

    $this->actingAs($employer, 'sanctum')->patchJson('/api/v1/employer/profile', [
        ...collect(namedSetup())->except('legal_name', 'area')->all(), 'pan_number' => 'ABCDE1234F', 'finish' => true,
    ])->assertOk();
    $this->patchJson('/api/v1/employer/profile', ['legal_name' => 'Rare Threads LLP'])->assertOk()->assertJsonPath('data.legal_name', 'Rare Threads LLP');
    $this->patchJson('/api/v1/employer/profile', ['company_name' => 'a@b.com'])->assertJsonValidationErrors('company_name');
});
