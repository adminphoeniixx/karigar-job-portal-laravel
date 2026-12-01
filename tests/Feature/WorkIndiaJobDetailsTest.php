<?php

use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\JobListing;
use App\Models\User;
use App\Models\WorkerRejection;
use App\Notifications\NewJobNotification;
use App\Support\JobDetailLabels;
use App\Support\JobRequirementDefaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

/**
 * The job details (2026-11-19, redone 2026-11-22): English (Basic / Good /
 * Fluent), age, languages and must-have items (the employer may add their
 * own), "Get karigars from" (a km range, or a picked city), relocation,
 * bonus, fee purpose, working and interview days, urgency, the note. Job
 * type and minimum education are no longer asked. Also the title lock, the
 * suggested requirements per category, the matching karigars preview, the
 * reach in the feed and alerts, and the required designation on the website.
 */
uses(RefreshDatabase::class);

// Jaipur, and points 5 and 25 km north of it.
const WI_LAT = 26.9124;
const WI_LNG = 75.7873;
const WI_5KM = 26.9574;
const WI_25KM = 27.1374;
// Jodhpur, 280 km away.
const WI_JODHPUR_LAT = 26.2389;
const WI_JODHPUR_LNG = 73.0243;

beforeEach(function () {
    config(['scout.driver' => 'null']);
    JobRequirementDefaults::flush();

    $this->employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $this->employer->employerProfile()->create(['company_name' => 'Jaipur Darzi House']);
    giveJobPlan($this->employer);
});

function wiPayload(array $overrides = []): array
{
    return [
        'title' => 'Ladies Tailor', 'description' => 'Stitching blouses and suits for a boutique.', 'category' => 'Tailoring',
        'vacancies' => 2, 'status' => 'active', 'city' => 'Jaipur', 'state' => 'Rajasthan',
        'latitude' => WI_LAT, 'longitude' => WI_LNG,
        ...$overrides,
    ];
}

function wiDetails(): array
{
    return [
        'english' => 'basic',
        'age_min' => 18,
        'age_max' => 40,
        // The usual ones in any case, and the employer's own.
        'languages' => ['Hindi', 'hindi', 'Urdu', 'Marwari'],
        'assets' => ['aadhaar', 'Own tools', 'Sewing machine'],
        'reach' => 'nearby',
        'reach_km' => 15,
        'relocation_allowed' => true,
        'incentive_max' => 2000,
        'incentive_type' => '  Per-piece rate ',
        'requires_worker_fee' => true,
        'worker_fee_amount' => 500,
        'worker_fee_purpose' => 'uniform',
        'work_days' => ['mon', 'tue', 'wed', 'thu', 'fri', 'sat'],
        'interview_days' => ['mon', 'wed', 'fri'],
        'interview_start' => '11:00',
        'interview_end' => '16:00',
        'interview_address' => 'Shop 12, MI Road',
        'hiring_urgency' => 'immediate',
        'other_requirements' => 'Must know hand embroidery on silk.',
    ];
}

function wiKarigar(string $name, array $profile): User
{
    $worker = User::factory()->create(['role' => UserRole::Worker->value, 'name' => $name, 'phone' => '98'.random_int(10000000, 99999999)]);
    $worker->workerProfile()->create([
        'skills' => ['Tailoring'], 'city' => 'Jaipur', 'state' => 'Rajasthan', 'available' => true,
        ...$profile,
    ]);

    return $worker;
}

// ───────────────────────── SAVING ─────────────────────────

it('saves every new detail and returns it with labels to both apps', function () {
    // No fee here: the safety check holds a job that charges one for a look.
    $created = $this->actingAs($this->employer, 'sanctum')->postJson('/api/v1/employer/jobs', wiPayload([...wiDetails(), 'requires_worker_fee' => false]))
        ->assertCreated()
        ->assertJsonPath('job.status', 'active')
        ->assertJsonPath('job.english', 'basic')
        ->assertJsonPath('job.english_label', 'Basic')
        ->assertJsonPath('job.age_label', '18–40 yrs')
        ->assertJsonPath('job.languages', ['Hindi', 'Urdu', 'Marwari'])
        ->assertJsonPath('job.assets', ['aadhaar', 'own_tools', 'Sewing machine'])
        ->assertJsonPath('job.asset_labels', ['Aadhaar card', 'Own tools', 'Sewing machine'])
        ->assertJsonPath('job.reach', 'nearby')
        ->assertJsonPath('job.reach_km', 15)
        ->assertJsonPath('job.reach_city', null)
        ->assertJsonPath('job.reach_label', 'Karigars within 15 km')
        ->assertJsonPath('job.relocation_allowed', true)
        ->assertJsonPath('job.incentive_label', 'Up to ₹2,000 a month · Per-piece rate')
        ->assertJsonPath('job.worker_fee_purpose', null)
        ->assertJsonPath('job.work_days_label', 'Mon–Sat')
        ->assertJsonPath('job.interview_days_label', 'Mon, Wed, Fri')
        ->assertJsonPath('job.interview_hours_label', '11:00 AM – 4:00 PM')
        ->assertJsonPath('job.interview_address', 'Shop 12, MI Road')
        ->assertJsonPath('job.hiring_urgency_label', 'Hiring immediately')
        ->assertJsonPath('job.other_requirements', 'Must know hand embroidery on silk.')
        ->assertJsonPath('job.title_locked', true);

    // Job type and minimum education are gone from the job.
    expect($created->json('job'))->not->toHaveKeys(['job_type', 'job_type_label', 'education', 'education_label']);

    $job = JobListing::firstOrFail();
    expect($job->incentive_type)->toBe('Per-piece rate');

    $worker = wiKarigar('Sunita Devi', ['latitude' => WI_5KM, 'longitude' => WI_LNG]);
    $this->actingAs($worker, 'sanctum')->getJson("/api/v1/jobs/{$job->id}")
        ->assertOk()
        ->assertJsonPath('data.english_label', 'Basic')
        ->assertJsonPath('data.reach_label', 'Karigars within 15 km')
        ->assertJsonPath('data.interview_hours_label', '11:00 AM – 4:00 PM')
        ->assertJsonPath('data.hiring_urgency', 'immediate');

    // No urgent tag (2026-12-01: only plans that include it, none yet); the bonus goes with the pay.
    $card = $this->actingAs($worker, 'sanctum')->getJson('/api/v1/jobs?all=1')
        ->assertJsonPath('data.0.urgent', false)
        ->assertJsonPath('data.0.incentive_label', 'Up to ₹2,000 a month · Per-piece rate');
    expect($card->json('data.0'))->not->toHaveKey('job_type');
});

it('says what a fee is for', function () {
    $this->actingAs($this->employer, 'sanctum')->postJson('/api/v1/employer/jobs', wiPayload([...wiDetails(), 'status' => 'draft']))
        ->assertCreated()
        ->assertJsonPath('job.worker_fee_purpose', 'uniform')
        ->assertJsonPath('job.worker_fee_purpose_label', 'Uniform / T-shirt / bag');
});

it('tidies what does not apply, and ignores job type and education from older builds', function () {
    $this->actingAs($this->employer, 'sanctum')->postJson('/api/v1/employer/jobs', wiPayload([
        'requires_worker_fee' => false, 'worker_fee_purpose' => 'uniform',
        'incentive_max' => '', 'incentive_type' => 'Commission',
        'interview_mode' => 'remote', 'interview_address' => 'Shop 12',
        'languages' => [], 'work_days' => ['', null],
        'job_type' => 'part_time', 'education' => 'Graduate', 'english' => 'none',
    ]))->assertCreated();

    expect(JobListing::firstOrFail())
        // The column keeps its default; nobody reads it any more.
        ->job_type->toBe('full_time')
        ->education->toBeNull()
        // "No English needed" is Basic now.
        ->english->toBe('basic')
        ->worker_fee_purpose->toBeNull()
        ->incentive_type->toBeNull()
        ->interview_address->toBeNull()
        ->languages->toBeNull()
        ->work_days->toBeNull();
});

it('refuses details it does not know or that do not add up', function (array $details, array $errors) {
    $this->actingAs($this->employer, 'sanctum')->postJson('/api/v1/employer/jobs', wiPayload($details))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($errors);
})->with([
    'under 18' => [['age_min' => 16], ['age_min']],
    'max age below min' => [['age_min' => 30, 'age_max' => 25], ['age_max']],
    'interview ends first' => [['interview_start' => '16:00', 'interview_end' => '11:00'], ['interview_end']],
    'one interview time' => [['interview_start' => '11:00'], ['interview_end']],
    'a must-have item too long' => [['assets' => [str_repeat('a', 41)]], ['assets.0']],
    'a language too long' => [['languages' => [str_repeat('a', 31)]], ['languages.0']],
    'too many languages' => [['languages' => array_map(fn ($i) => "Bhasha {$i}", range(1, 16))], ['languages']],
    'unknown english' => [['english' => 'native'], ['english']],
    'english none is gone' => [['english' => 'thoda'], ['english']],
    'unknown reach' => [['reach' => 'state'], ['reach']],
    'range too far' => [['reach' => 'nearby', 'reach_km' => 80], ['reach_km']],
    'range too short' => [['reach' => 'nearby', 'reach_km' => 0], ['reach_km']],
    'city reach with no city picked' => [['reach' => 'city', 'reach_city' => ''], ['reach_city']],
    'unknown fee purpose' => [['requires_worker_fee' => true, 'worker_fee_amount' => 100, 'worker_fee_purpose' => 'bribe'], ['worker_fee_purpose']],
]);

it('keeps the details on an edit from an older app build that does not send them', function () {
    $id = $this->actingAs($this->employer, 'sanctum')->postJson('/api/v1/employer/jobs', wiPayload(wiDetails()))->json('job.id');

    $this->actingAs($this->employer, 'sanctum')->patchJson("/api/v1/employer/jobs/{$id}", wiPayload([
        'description' => 'Blouses, suits and lehengas.', 'requires_worker_fee' => true, 'worker_fee_amount' => 500,
    ]))->assertOk();

    expect(JobListing::findOrFail($id))
        ->description->toBe('Blouses, suits and lehengas.')
        ->assets->toBe(['aadhaar', 'own_tools', 'Sewing machine'])
        ->reach->toBe('nearby')
        ->reach_km->toBe(15)
        ->interview_start->toBe('11:00')
        ->hiring_urgency->toBe('immediate');
});

it('keeps an older build\'s nearby job at its range, and its city job on its own city', function () {
    // An older build sends the reach but no range or city.
    $nearby = $this->actingAs($this->employer, 'sanctum')->postJson('/api/v1/employer/jobs', wiPayload(['reach' => 'nearby']))
        ->assertCreated()->json('job');
    expect($nearby['reach_km'])->toBe(10);

    $city = $this->actingAs($this->employer, 'sanctum')->postJson('/api/v1/employer/jobs', wiPayload(['title' => 'Blouse Tailor', 'reach' => 'city']))
        ->assertCreated()
        ->assertJsonPath('job.reach_city', 'Jaipur')
        ->assertJsonPath('job.reach_state', 'Rajasthan')
        ->assertJsonPath('job.reach_label', 'Karigars from anywhere in Jaipur')
        ->json('job');

    // A newer build moved the range to 25 km; an older build's edit keeps it.
    $this->actingAs($this->employer, 'sanctum')->patchJson("/api/v1/employer/jobs/{$nearby['id']}", wiPayload(['reach' => 'nearby', 'reach_km' => 25]))->assertOk();
    $this->actingAs($this->employer, 'sanctum')->patchJson("/api/v1/employer/jobs/{$nearby['id']}", wiPayload(['reach' => 'nearby']))->assertOk();
    expect(JobListing::findOrFail($nearby['id'])->reach_km)->toBe(25);

    // Switching to a city clears the range; the city is written as the list has it.
    $this->actingAs($this->employer, 'sanctum')->patchJson("/api/v1/employer/jobs/{$nearby['id']}", wiPayload([
        'reach' => 'city', 'reach_city' => 'jodhpur', 'reach_state' => 'rajasthan',
    ]))->assertOk();
    expect(JobListing::findOrFail($nearby['id']))
        ->reach_km->toBeNull()
        ->reach_city->toBe('Jodhpur')
        ->reach_state->toBe('Rajasthan');

    expect(JobListing::findOrFail($city['id'])->reach_km)->toBeNull();
});

it('follows where the work is for the interview, unless an older build says', function () {
    $made = fn (array $data) => JobListing::findOrFail($this->actingAs($this->employer, 'sanctum')
        ->postJson('/api/v1/employer/jobs', wiPayload(['title' => 'Tailor '.uniqid(), ...$data]))->assertCreated()->json('job.id'));

    expect($made(['work_mode' => 'on_site'])->interview_mode)->toBe('on_site')
        ->and($made(['work_mode' => 'remote'])->interview_mode)->toBe('remote')
        ->and($made(['work_mode' => 'both'])->interview_mode)->toBe('both')
        ->and($made(['work_mode' => 'remote', 'interview_mode' => 'on_site'])->interview_mode)->toBe('on_site');

    // The website no longer sends it: work from home is a phone / video interview, with no address.
    $this->actingAs($this->employer)->post('/employer/jobs', wiPayload([
        'title' => 'Home Tailor', 'work_mode' => 'remote', 'interview_address' => 'Shop 12', 'contact_designation' => 'Owner',
    ]))->assertSessionHasNoErrors();
    expect(JobListing::where('title', 'Home Tailor')->firstOrFail())
        ->interview_mode->toBe('remote')
        ->interview_address->toBeNull();
});

it('asks for the contact person\'s designation on a job that takes calls, from the website and the app', function () {
    $call = ['contact_mode' => 'call', 'contact_phone' => '9876543210'];

    // A call job going live needs it, from both.
    $this->actingAs($this->employer)->post('/employer/jobs', wiPayload([...$call, 'contact_designation' => '']))
        ->assertSessionHasErrors('contact_designation');
    $this->actingAs($this->employer, 'sanctum')->postJson('/api/v1/employer/jobs', wiPayload(['title' => 'Call Tailor', ...$call, 'contact_mode' => 'both']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['contact_designation' => 'Enter the contact person’s designation, e.g. Owner or Supervisor.']);

    // A draft can wait.
    $this->actingAs($this->employer)->post('/employer/jobs', wiPayload([...$call, 'status' => 'draft', 'contact_designation' => '']))
        ->assertSessionHasNoErrors();

    $this->actingAs($this->employer, 'sanctum')->postJson('/api/v1/employer/jobs', wiPayload(['title' => 'Blouse Tailor', ...$call, 'contact_designation' => '  Supervisor ']))
        ->assertCreated()
        ->assertJsonPath('job.contact_designation', 'Supervisor');

    // An apply-only job does not need it, from either.
    $this->actingAs($this->employer)->post('/employer/jobs', wiPayload(['title' => 'Web Tailor', 'contact_mode' => 'apply']))
        ->assertSessionHasNoErrors();
    $this->actingAs($this->employer, 'sanctum')->postJson('/api/v1/employer/jobs', wiPayload(['title' => 'App Tailor']))
        ->assertCreated();
});

it('labels a freshers-only job and reads the three experience choices', function () {
    $job = new JobListing(['experience_min' => 0, 'experience_max' => 0]);
    expect($job->experienceLabel())->toBe('Freshers only')
        ->and($job->experienceLevel())->toBe('fresher')
        ->and((new JobListing)->experienceLevel())->toBe('any')
        ->and((new JobListing(['experience_min' => 2]))->experienceLevel())->toBe('experienced');
});

it('says days the way people do', function () {
    expect(JobDetailLabels::days(['mon', 'tue', 'wed', 'thu', 'fri', 'sat']))->toBe('Mon–Sat')
        ->and(JobDetailLabels::days(['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat']))->toBe('Every day')
        ->and(JobDetailLabels::days(['fri', 'mon', 'wed']))->toBe('Mon, Wed, Fri')
        ->and(JobDetailLabels::days([]))->toBeNull();
});

// ───────────────────────── TITLE LOCK ─────────────────────────

it('keeps the title of a job that has been live', function () {
    $id = $this->actingAs($this->employer, 'sanctum')->postJson('/api/v1/employer/jobs', wiPayload())->json('job.id');

    $this->actingAs($this->employer, 'sanctum')->patchJson("/api/v1/employer/jobs/{$id}", wiPayload(['title' => 'Embroidery karigar']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title']);

    // Case and spacing can still be fixed.
    $this->actingAs($this->employer, 'sanctum')->patchJson("/api/v1/employer/jobs/{$id}", wiPayload(['title' => '  ladies   TAILOR ']))
        ->assertOk();

    // The website refuses it too.
    $this->actingAs($this->employer)->patch("/employer/jobs/{$id}", wiPayload(['title' => 'Embroidery karigar']))
        ->assertSessionHasErrors('title');

    expect(JobListing::findOrFail($id)->title)->not->toBe('Embroidery karigar');
});

it('lets a draft change its title', function () {
    $id = $this->actingAs($this->employer, 'sanctum')->postJson('/api/v1/employer/jobs', wiPayload(['status' => 'draft']))
        ->assertCreated()
        ->assertJsonPath('job.title_locked', false)
        ->json('job.id');

    $this->actingAs($this->employer, 'sanctum')->patchJson("/api/v1/employer/jobs/{$id}", wiPayload(['title' => 'Embroidery karigar', 'status' => 'draft']))
        ->assertOk();

    expect(JobListing::findOrFail($id)->title)->toBe('Embroidery karigar');
});

it('gives someone else 403 before telling them anything about the job', function () {
    $id = $this->actingAs($this->employer, 'sanctum')->postJson('/api/v1/employer/jobs', wiPayload())->json('job.id');
    $other = User::factory()->create(['role' => UserRole::Employer->value]);

    $this->actingAs($other, 'sanctum')->patchJson("/api/v1/employer/jobs/{$id}", wiPayload(['title' => 'Mine now']))
        ->assertForbidden();
});

// ───────────────────────── SUGGESTED REQUIREMENTS ─────────────────────────

it('suggests what most jobs in a category ask, and the usual values below three answers', function () {
    foreach (['none', 'none', 'good'] as $i => $english) {
        $this->employer->jobListings()->create(wiPayload([
            'title' => "Tailor {$i}", 'status' => JobStatus::Active->value, 'english' => $english, 'gender' => 'female',
        ]));
    }
    $this->employer->jobListings()->create(wiPayload(['title' => 'Weaver', 'category' => 'Weaving', 'status' => JobStatus::Active->value, 'english' => 'fluent']));
    JobRequirementDefaults::flush();

    expect(JobRequirementDefaults::for('Tailoring'))
        ->values->gender->toBe('female')
        // "No English needed" counts as Basic.
        ->values->english->toBe('basic')
        ->values->not->toHaveKey('education')
        ->jobs->toBe(3)
        // Reach was never answered: the usual value, tagged as such.
        ->from_jobs->toContain('gender', 'english')->not->toContain('reach')
        // One answer is not enough: Weaving keeps the usual value.
        ->and(JobRequirementDefaults::for('Weaving')['values']['english'])->toBe('basic')
        ->and(JobRequirementDefaults::for('Pottery')['values'])->toBe(JobRequirementDefaults::FALLBACK);

    $options = $this->actingAs($this->employer, 'sanctum')->getJson('/api/v1/employer/jobs/form-options')
        ->assertOk()
        ->assertJsonPath('requirement_defaults.Tailoring.values.english', 'basic')
        ->assertJsonPath('details.english_levels', [
            ['value' => 'basic', 'label' => 'Basic'], ['value' => 'good', 'label' => 'Good'], ['value' => 'fluent', 'label' => 'Fluent'],
        ])
        ->assertJsonPath('details.reach', [['value' => 'nearby', 'label' => 'Nearby'], ['value' => 'city', 'label' => 'From a city']])
        ->assertJsonPath('details.nearby_km', 10)
        ->assertJsonPath('details.reach_km_min', 1)
        ->assertJsonPath('details.reach_km_max', 50)
        ->assertJsonPath('details.reach_km_quick', [5, 10, 20, 30])
        ->assertJsonPath('details.max_languages', 15)
        ->assertJsonPath('details.age_min', 18);
    expect($options->json('details'))->not->toHaveKeys(['job_types', 'education_levels']);
});

it('gives the web job form its detail options, defaults, support line and business name', function () {
    $this->actingAs($this->employer)->get('/employer/jobs/create')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('jobs/Form')
            ->has('detailOptions.english_levels', 3)
            ->where('detailOptions.reach_km_max', 50)
            ->has('requirementDefaults')
            ->has('support.phone')
            ->where('companyName', 'Jaipur Darzi House'));
});

// ───────────────────────── MATCHING KARIGARS ─────────────────────────

it('counts the karigars who fit the job, and shows five without their numbers', function () {
    wiKarigar('Sunita Devi', ['latitude' => WI_5KM, 'longitude' => WI_LNG, 'gender' => 'female', 'education' => '12th Pass', 'experience_years' => 4]);
    wiKarigar('Rekha Sharma', ['latitude' => WI_25KM, 'longitude' => WI_LNG, 'gender' => 'female', 'education' => '10th Pass']);
    wiKarigar('Ramesh Kumar', ['latitude' => WI_5KM, 'longitude' => WI_LNG, 'gender' => 'male']);
    wiKarigar('Meena Bai', ['city' => 'Jaipur', 'latitude' => null, 'longitude' => null, 'gender' => 'female', 'education' => 'Below 10th']);
    wiKarigar('Potter Lal', ['skills' => ['Pottery'], 'latitude' => WI_5KM, 'longitude' => WI_LNG]);
    wiKarigar('Away Devi', ['available' => false, 'latitude' => WI_5KM, 'longitude' => WI_LNG]);
    wiKarigar('Jodhpur Devi', ['city' => 'Jodhpur', 'latitude' => WI_JODHPUR_LAT, 'longitude' => WI_JODHPUR_LNG, 'gender' => 'female']);

    $query = fn (array $q) => '/employer/jobs/matching-karigars?'.http_build_query([
        'category' => 'Tailoring', 'latitude' => WI_LAT, 'longitude' => WI_LNG, 'city' => 'Jaipur', ...$q,
    ]);

    // A city job with no city picked yet: 30 km of the pin, or the same city without a pin.
    $all = $this->actingAs($this->employer)->getJson($query(['reach' => 'city']))->assertOk();
    expect($all->json('count'))->toBe(4)->and($all->json('radius_km'))->toBe(30)->and($all->json('reach_city'))->toBeNull();
    $cards = collect($all->json('karigars'));
    expect($cards->pluck('name'))->toContain('Sunita D.', 'Rekha S.', 'Meena B.')
        ->and($cards->every(fn (array $card) => ! array_key_exists('phone', $card)))->toBeTrue()
        ->and(json_encode($cards))->not->toContain('Sharma');

    // Nearby: 10 km when no range is given, plus same-city karigars without a pin.
    $nearby = $this->actingAs($this->employer)->getJson($query(['reach' => 'nearby']));
    expect($nearby->json('count'))->toBe(3)->and($nearby->json('radius_km'))->toBe(10);

    // A 30 km range takes in Rekha, 25 km away.
    $wide = $this->actingAs($this->employer)->getJson($query(['reach' => 'nearby', 'reach_km' => 30]));
    expect($wide->json('count'))->toBe(4)->and($wide->json('radius_km'))->toBe(30);

    // A picked city: the karigars living there, whatever the distance.
    $jodhpur = $this->actingAs($this->employer)->getJson($query(['reach' => 'city', 'reach_city' => 'Jodhpur', 'reach_state' => 'Rajasthan']));
    expect($jodhpur->json('count'))->toBe(1)
        ->and($jodhpur->json('radius_km'))->toBeNull()
        ->and($jodhpur->json('reach_city'))->toBe('Jodhpur')
        ->and($jodhpur->json('karigars.0.name'))->toBe('Jodhpur D.');
    expect($this->actingAs($this->employer)->getJson($query(['reach' => 'city', 'reach_city' => 'Jaipur']))->json('count'))->toBe(4);

    // Women only (a karigar who never said passes); education is not asked any more.
    expect($this->actingAs($this->employer)->getJson($query(['reach' => 'city', 'gender' => 'female', 'education' => '12th Pass']))->json('count'))->toBe(3);

    // Experienced: 3 years or more.
    expect($this->actingAs($this->employer)->getJson($query(['experience_level' => 'experienced', 'experience_min' => 3]))->json('count'))->toBe(1);

    // A karigar the employer turned down in the Worker Database is left out.
    WorkerRejection::create(['employer_id' => $this->employer->id, 'worker_id' => User::where('name', 'Sunita Devi')->value('id')]);
    expect($this->actingAs($this->employer)->getJson($query(['reach' => 'city']))->json('count'))->toBe(3);

    // Nothing to match on yet: no craft, or no place.
    expect($this->actingAs($this->employer)->getJson('/employer/jobs/matching-karigars?city=Jaipur')->json('count'))->toBe(0);

    // The app gets the same.
    $this->actingAs($this->employer, 'sanctum')->getJson('/api/v1/employer/jobs/matching-karigars?'.http_build_query(['category' => 'Tailoring', 'city' => 'Jaipur']))
        ->assertOk()
        ->assertJsonStructure(['count', 'radius_km', 'reach_city', 'karigars']);
});

// ───────────────────────── GET KARIGARS FROM ─────────────────────────

it('shows a nearby-only job to karigars within 10 km, and alerts only them', function () {
    Notification::fake();

    $near = wiKarigar('Near Devi', ['latitude' => WI_5KM, 'longitude' => WI_LNG]);
    $far = wiKarigar('Far Devi', ['latitude' => WI_25KM, 'longitude' => WI_LNG]);

    $this->actingAs($this->employer, 'sanctum')->postJson('/api/v1/employer/jobs', wiPayload(['reach' => 'nearby']))->assertCreated();
    $this->employer->jobListings()->create(wiPayload(['title' => 'Blouse Tailor', 'status' => JobStatus::Active->value, 'reach' => 'city']));

    Notification::assertSentTo($near, NewJobNotification::class);
    Notification::assertNotSentTo($far, NewJobNotification::class);

    $titles = fn (User $worker) => collect($this->actingAs($worker, 'sanctum')->getJson('/api/v1/jobs')->json('data'))->pluck('title')->all();

    expect($titles($near))->toContain('Ladies Tailor', 'Blouse Tailor')
        ->and($titles($far))->toContain('Blouse Tailor')->not->toContain('Ladies Tailor');
});

it('reaches as far as the range the employer set', function () {
    Notification::fake();

    $near = wiKarigar('Near Devi', ['latitude' => WI_5KM, 'longitude' => WI_LNG]);
    $far = wiKarigar('Far Devi', ['latitude' => WI_25KM, 'longitude' => WI_LNG]);

    $this->actingAs($this->employer, 'sanctum')->postJson('/api/v1/employer/jobs', wiPayload(['reach' => 'nearby', 'reach_km' => 30]))->assertCreated();

    Notification::assertSentTo([$near, $far], NewJobNotification::class);

    $titles = fn (User $worker) => collect($this->actingAs($worker, 'sanctum')->getJson('/api/v1/jobs')->json('data'))->pluck('title')->all();
    expect($titles($far))->toContain('Ladies Tailor');

    // Pulled back to 6 km, the far karigar loses it (the near one is 5 km away).
    JobListing::firstOrFail()->update(['reach_km' => 6]);
    expect($titles($far))->not->toContain('Ladies Tailor')
        ->and($titles($near))->toContain('Ladies Tailor');
});

it('shows a city job to karigars living in that city only, unless karigars may move there', function () {
    Notification::fake();

    $jaipur = wiKarigar('Jaipur Devi', ['latitude' => WI_5KM, 'longitude' => WI_LNG]);
    $jodhpur = wiKarigar('Jodhpur Devi', ['city' => 'Jodhpur', 'latitude' => WI_JODHPUR_LAT, 'longitude' => WI_JODHPUR_LNG]);
    $noPin = wiKarigar('Jodhpur Bai', ['city' => 'jodhpur', 'latitude' => null, 'longitude' => null]);

    // The job is in Jaipur; its karigars must come from Jodhpur.
    $this->actingAs($this->employer, 'sanctum')->postJson('/api/v1/employer/jobs', wiPayload([
        'reach' => 'city', 'reach_city' => 'Jodhpur', 'reach_state' => 'Rajasthan',
    ]))->assertCreated()->assertJsonPath('job.reach_label', 'Karigars from anywhere in Jodhpur');

    Notification::assertSentTo([$jodhpur, $noPin], NewJobNotification::class);
    Notification::assertNotSentTo($jaipur, NewJobNotification::class);

    $titles = fn (User $worker) => collect($this->actingAs($worker, 'sanctum')->getJson('/api/v1/jobs')->json('data'))->pluck('title')->all();
    expect($titles($jodhpur))->toContain('Ladies Tailor')
        ->and($titles($noPin))->toContain('Ladies Tailor')
        ->and($titles($jaipur))->not->toContain('Ladies Tailor');

    // Karigars from other cities who will move there may apply: everyone sees it.
    JobListing::firstOrFail()->update(['relocation_allowed' => true]);
    expect($titles($jaipur))->toContain('Ladies Tailor');
});

it('reaches karigars a few km over the city line when a city job names its own city', function () {
    // Her profile spells the city differently, but she lives 5 km from the pin.
    $karigar = wiKarigar('Sanganer Devi', ['city' => 'Sanganer', 'latitude' => WI_5KM, 'longitude' => WI_LNG]);

    $this->employer->jobListings()->create(wiPayload([
        'status' => JobStatus::Active->value, 'published_at' => now(), 'reach' => 'city', 'reach_city' => 'Jaipur', 'reach_state' => 'Rajasthan',
    ]));

    expect(collect($this->actingAs($karigar, 'sanctum')->getJson('/api/v1/jobs')->json('data'))->pluck('title'))->toContain('Ladies Tailor');
});

it('finds a city of any state by name for the city box, bigger places first', function () {
    $this->getJson('/api/v1/reference/cities/search?q=kanpur')
        ->assertOk()
        ->assertJsonPath('cities.0', ['city' => 'Kanpur', 'state' => 'Uttar Pradesh'])
        ->assertJsonPath('cities.1', ['city' => 'Kanpur', 'state' => 'West Bengal']);

    expect($this->getJson('/api/v1/reference/cities/search?q=jai')->json('cities.0.city'))->toBe('Jaipur')
        ->and($this->getJson('/api/v1/reference/cities/search?q=kan')->json('cities'))->toHaveCount(8);

    $this->getJson('/api/v1/reference/cities/search')->assertUnprocessable();
});

// ───────────────────────── SAFETY CHECK ─────────────────────────

it('holds a job whose own must-have item asks karigars for money', function () {
    $this->actingAs($this->employer, 'sanctum')->postJson('/api/v1/employer/jobs', wiPayload([
        'assets' => ['aadhaar', 'Registration fee ₹2000'],
    ]))->assertCreated();

    expect(JobListing::firstOrFail())->status->toBe(JobStatus::Draft);
});

it('holds a job whose other requirements ask karigars for money', function () {
    $this->actingAs($this->employer, 'sanctum')->postJson('/api/v1/employer/jobs', wiPayload([
        'other_requirements' => 'Pay registration fee of ₹2000 before joining.',
    ]))->assertCreated();

    expect(JobListing::firstOrFail())
        ->status->toBe(JobStatus::Draft)
        ->published_at->toBeNull();
});
