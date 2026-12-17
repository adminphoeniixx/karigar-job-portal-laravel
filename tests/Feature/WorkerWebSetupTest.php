<?php

use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\Setting;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

/**
 * QA 17 Dec 2026: a karigar who signed up on the website landed on an empty
 * profile as "Worker 0042". Now the app's registration steps come first, the
 * web profile edits what the app's does, and Browse Jobs has the app's
 * "Jobs near …" picker.
 */
beforeEach(function () {
    config(['scout.driver' => 'null', 'services.worker_setup_required' => true]);
    Setting::set('kyc_verification_enabled', '1');
    Setting::set('worker_verification_enabled', '1');

    $this->worker = User::factory()->create(['role' => UserRole::Worker->value, 'name' => 'Worker 0042', 'phone' => '9000000042']);
});

function workerAnswers(array $extra = []): array
{
    return [
        'name' => 'Rakesh Kumar',
        'gender' => 'male',
        'state' => 'Rajasthan',
        'city' => 'Jaipur',
        'travel_radius_km' => 15,
        'spoken_languages' => ['Hindi', 'Marwari'],
        'education' => '10th Pass',
        'category' => 'Tailoring',
        'skills' => ['Blouse stitching', 'tailoring'],
        'experience_years' => 6,
        'expected_wage' => 18000,
        ...$extra,
    ];
}

it('sends a new web karigar to the setup wizard before any karigar page', function () {
    foreach (['/dashboard', '/worker/jobs', '/worker/profile', '/messages', '/kyc'] as $page) {
        $this->actingAs($this->worker)->get($page)->assertRedirect('/worker/setup');
    }

    // Public pages stay open.
    $this->actingAs($this->worker)->get('/jobs')->assertOk();

    $this->actingAs($this->worker)->get('/worker/setup')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('worker/Setup')
            ->where('saved.name', '')
            ->where('options.verification', true)
            ->has('options.education_levels', 6));
});

it('asks for what the app requires', function () {
    $this->actingAs($this->worker)->post('/worker/setup', ['name' => 'Worker 0042'])
        ->assertSessionHasErrors(['name', 'gender', 'state', 'city', 'spoken_languages', 'education', 'category']);

    expect($this->worker->fresh()->workerProfile)->toBeNull();
});

it('saves the profile with the main craft first and opens the job feed', function () {
    $this->actingAs($this->worker)->post('/worker/setup', workerAnswers())->assertRedirect('/worker/jobs');

    $this->worker->refresh();
    $profile = $this->worker->workerProfile;
    expect($this->worker->name)->toBe('Rakesh Kumar')
        ->and($profile->gender)->toBe('male')
        ->and($profile->skills)->toBe(['Tailoring', 'Blouse stitching'])
        ->and($profile->spoken_languages)->toBe(['Hindi', 'Marwari'])
        ->and($profile->education)->toBe('10th Pass')
        ->and($profile->travel_radius_km)->toBe(15)
        ->and((float) $profile->expected_wage)->toBe(18000.0)
        ->and($profile->wage_type)->toBe('monthly')
        ->and($profile->available)->toBeTrue();

    // Done: the wizard steps aside, and cannot be posted again.
    $this->actingAs($this->worker)->get('/worker/setup')->assertRedirect('/worker/jobs');
    $this->actingAs($this->worker)->get('/worker/jobs')->assertOk();
    $this->actingAs($this->worker)->post('/worker/setup', workerAnswers())->assertNotFound();
});

it('goes on to verification when asked, only while it is on', function () {
    $this->actingAs($this->worker)->post('/worker/setup', workerAnswers(['verify' => true]))->assertRedirect('/kyc');

    $other = User::factory()->create(['role' => UserRole::Worker->value, 'name' => 'Worker 0043']);
    Setting::set('worker_verification_enabled', '0');
    $this->actingAs($other)->post('/worker/setup', workerAnswers(['verify' => true]))->assertRedirect('/worker/jobs');
});

it('edits name, gender, education, languages and travel distance on the web profile', function () {
    $this->actingAs($this->worker)->post('/worker/setup', workerAnswers());

    $this->actingAs($this->worker)->patch('/worker/profile', [
        'name' => 'Rakesh K', 'gender' => 'male', 'education' => '12th Pass',
        'spoken_languages' => ['Hindi'], 'travel_radius_km' => 100, 'skills' => ['Tailoring'], 'available' => true,
    ])->assertSessionHasNoErrors();

    $this->worker->refresh();
    expect($this->worker->name)->toBe('Rakesh K')
        ->and($this->worker->workerProfile->education)->toBe('12th Pass')
        ->and($this->worker->workerProfile->spoken_languages)->toBe(['Hindi'])
        ->and($this->worker->workerProfile->travel_radius_km)->toBe(100);

    $this->actingAs($this->worker)->patch('/worker/profile', ['name' => 'Worker 0042', 'available' => true])->assertSessionHasErrors('name');
});

it('shows jobs near a place the karigar picks on Browse Jobs, and goes back', function () {
    $this->actingAs($this->worker)->post('/worker/setup', workerAnswers());

    $employer = User::factory()->create(['role' => UserRole::Employer->value]);
    giveJobPlan($employer);
    foreach ([['Jaipur tailor', 26.91, 75.79], ['Varanasi tailor', 25.32, 82.97]] as [$title, $lat, $lng]) {
        $employer->jobListings()->create([
            'title' => $title, 'description' => 'Work', 'category' => 'Tailoring', 'skills' => ['Tailoring'],
            'latitude' => $lat, 'longitude' => $lng, 'vacancies' => 1, 'contact_mode' => 'apply',
            'requires_worker_fee' => false, 'status' => JobStatus::Active,
        ]);
    }

    $this->actingAs($this->worker)->put('/worker/feed-location', ['latitude' => 25.3176, 'longitude' => 82.9739, 'label' => 'Varanasi, Uttar Pradesh'])
        ->assertRedirect();

    $this->actingAs($this->worker)->get('/worker/jobs')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('feedLocation.source', 'chosen')
            ->where('feedLocation.label', 'Varanasi, Uttar Pradesh')
            ->where('jobs.data.0.title', 'Varanasi tailor'));

    $this->actingAs($this->worker)->delete('/worker/feed-location')->assertRedirect();
    expect($this->worker->workerProfile->fresh()->feed_latitude)->toBeNull();

    // The search box is JSON, and says why it refused.
    $this->actingAs($this->worker)->getJson('/worker/places?q=a')->assertStatus(422);
    $this->actingAs($this->worker)->getJson('/worker/places?q=Varanasi')->assertOk()->assertJsonStructure(['places']);
});
