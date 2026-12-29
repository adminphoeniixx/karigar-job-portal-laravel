<?php

use App\Enums\UserRole;
use App\Models\JobListing;
use App\Models\User;
use App\Models\WorkerProfile;
use App\Support\WorkerDirectorySearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

// QA 7 Dec 2026: the Karigar Database filters and sorts, the karigar profile
// questions behind them, and jobs that offer several shifts.

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => 'null']);
    Carbon::setTestNow('2026-12-07 10:00:00');

    $this->worker = User::factory()->create(['role' => UserRole::Worker->value]);
    $this->worker->workerProfile()->create(['skills' => ['Tailoring']]);
});

afterEach(fn () => Carbon::setTestNow());

it('saves the karigar’s new answers and a daily wage as it is', function () {
    $this->actingAs($this->worker, 'sanctum')->putJson('/api/v1/worker/profile', [
        'birth_date' => '1998-05-10',
        'english_level' => 'basic',
        'skill_certificate' => 'ITI Tailoring',
        'resources' => ['aadhaar', 'bike'],
        'shift_preferences' => ['day', 'overtime'],
        'expected_wage' => 650,
        'wage_type' => 'daily',
    ])->assertOk()
        ->assertJsonPath('data.birth_date', '1998-05-10')
        ->assertJsonPath('data.age', 28)
        ->assertJsonPath('data.english_level', 'basic')
        ->assertJsonPath('data.skill_certificate', 'ITI Tailoring')
        ->assertJsonPath('data.resources', ['aadhaar', 'bike'])
        ->assertJsonPath('data.shift_preferences', ['day', 'overtime'])
        ->assertJsonPath('data.wage_type', 'daily');

    $profile = $this->worker->workerProfile->fresh();
    expect((float) $profile->expected_wage)->toBe(650.0)
        ->and($profile->wageMonthly())->toBe(16900.0);

    $doc = $profile->toSearchableArray();
    expect($doc['english_rank'])->toBe(1)
        ->and($doc['has_certificate'])->toBeTrue()
        ->and($doc['resources'])->toBe(['aadhaar', 'bike'])
        ->and($doc['wage_type'])->toBe('daily')
        ->and($doc['wage_monthly'])->toBe(16900.0)
        ->and($doc['birth_ts'])->toBe(Carbon::parse('1998-05-10')->timestamp);
});

it('keeps per-piece pay, still turns an hourly figure into a month, and refuses bad answers', function () {
    $this->actingAs($this->worker, 'sanctum')->putJson('/api/v1/worker/profile', ['expected_wage' => 12, 'wage_type' => 'piece'])
        ->assertOk()->assertJsonPath('data.wage_type', 'piece');
    expect($this->worker->workerProfile->fresh()->wageMonthly())->toBeNull();

    $this->actingAs($this->worker, 'sanctum')->putJson('/api/v1/worker/profile', ['expected_wage' => 100, 'wage_type' => 'hourly'])
        ->assertOk()->assertJsonPath('data.wage_type', 'monthly');
    expect((float) $this->worker->workerProfile->fresh()->expected_wage)->toBe(20800.0);

    $this->actingAs($this->worker, 'sanctum')->putJson('/api/v1/worker/profile', [
        'english_level' => 'native', 'resources' => ['car'], 'shift_preferences' => ['weekend'],
        'birth_date' => now()->subYears(10)->toDateString(),
    ])->assertUnprocessable()->assertJsonValidationErrors(['english_level', 'resources.0', 'shift_preferences.0', 'birth_date']);
});

it('turns every filter into the search filter', function () {
    $filter = WorkerDirectorySearch::filterBy([
        'skills' => ['Tailoring', 'Embroidery'],
        'state' => 'Rajasthan', 'city' => 'Jaipur', 'gender' => 'female',
        'experience_min' => 2, 'experience_max' => 8,
        'wage_type' => 'daily', 'wage_min' => 500, 'wage_max' => 900,
        'languages' => ['Hindi'], 'english_level' => 'conversational',
        'age_min' => 25, 'age_max' => 35, 'education' => '10th Pass',
        'certificate' => true, 'resources' => ['aadhaar', 'bike'], 'shifts' => ['night', 'part_time'],
        'latitude' => 26.9, 'longitude' => 75.8, 'radius_km' => 10,
    ]);

    expect($filter)
        ->toContain('skills:=[`Tailoring`,`Embroidery`]')
        ->toContain('state:=`Rajasthan`')
        ->toContain('city:=`Jaipur`')
        ->toContain('gender:=`female`')
        ->toContain('experience_years:>=2')
        ->toContain('experience_years:<=8')
        ->toContain('wage_type:=`daily`')
        ->toContain('expected_wage:>=500')
        ->toContain('expected_wage:<=900')
        ->toContain('spoken_languages:=[`Hindi`]')
        ->toContain('english_rank:>=2')
        ->toContain('education_rank:>=1')
        ->toContain('birth_ts:<='.Carbon::parse('2001-12-07')->timestamp)
        ->toContain('birth_ts:>'.Carbon::parse('1990-12-07')->timestamp)
        ->toContain('has_certificate:=true')
        ->toContain('resources:=`aadhaar` && resources:=`bike`')
        ->toContain('shift_preferences:=[`night`,`part_time`]')
        ->toContain('location:(26.900000, 75.800000, 10.000000 km)');

    // A pay range with no mode is a month's pay, daily wages × 26 included.
    expect(WorkerDirectorySearch::filterBy(['wage_min' => 15000]))->toBe('wage_monthly:>=15000');
});

it('sorts by the five sorts the app offers', function () {
    $point = ['latitude' => 26.9, 'longitude' => 75.8];

    expect(WorkerDirectorySearch::sortBy(['sort' => 'recent']))->toBe('active_at(missing_values: last):desc')
        ->and(WorkerDirectorySearch::sortBy(['sort' => 'experience']))->toBe('experience_years(missing_values: last):desc')
        ->and(WorkerDirectorySearch::sortBy(['sort' => 'wage_low']))->toBe('wage_monthly(missing_values: last):asc')
        ->and(WorkerDirectorySearch::sortBy(['sort' => 'wage_low', 'wage_type' => 'piece']))->toBe('expected_wage(missing_values: last):asc')
        ->and(WorkerDirectorySearch::sortBy(['sort' => 'nearest'] + $point))->toBe('location(26.900000, 75.800000):asc')
        // Most relevant with nothing typed: nearest first.
        ->and(WorkerDirectorySearch::sortBy(['sort' => 'best_match'] + $point))->toBe('location(26.900000, 75.800000):asc')
        ->and(WorkerDirectorySearch::sortBy(['sort' => 'best_match', 'q' => 'tailor'] + $point))->toBe('');
});

it('takes the new filters on the app and the web, and lists the choices', function () {
    $employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $employer->employerProfile()->create(['company_name' => 'Sri Sai']);
    giveJobPlan($employer);

    $query = http_build_query([
        'skills' => ['Tailoring'], 'wage_type' => 'daily', 'wage_min' => 400, 'english_level' => 'basic',
        'age_min' => 20, 'age_max' => 40, 'education' => '12th Pass', 'certificate' => 1,
        'resources' => ['bike'], 'shifts' => ['day'], 'gender' => 'male', 'sort' => 'recent',
    ]);

    $this->actingAs($employer, 'sanctum')->getJson('/api/v1/employer/workers?'.$query)->assertOk();
    $this->actingAs($employer, 'sanctum')->getJson('/api/v1/employer/workers?english_level=native')
        ->assertUnprocessable()->assertJsonValidationErrors('english_level');

    $this->actingAs($employer, 'sanctum')->getJson('/api/v1/reference')
        ->assertJsonPath('worker_english_levels.1', ['key' => 'basic', 'label' => 'Basic reading & billing'])
        ->assertJsonPath('worker_wage_types.1', ['key' => 'daily', 'label' => 'Daily wage (Dihadi)'])
        ->assertJsonPath('worker_sort_options.1', ['key' => 'recent', 'label' => 'Recently active'])
        ->assertJsonPath('shift_options.3', ['key' => 'overtime', 'label' => 'Overtime ready']);

    $this->withoutVite()->actingAs($employer)->get('/employer/workers?'.$query)
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('workers/Index')
            ->where('filters.sort', 'recent')
            ->has('options.resources', 9)
            ->has('options.sorts', 5));
});

it('lets a job offer several shifts and keeps the hours on the main one', function () {
    $employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $employer->employerProfile()->create(['company_name' => 'Sri Sai']);
    giveJobPlan($employer);

    $this->actingAs($employer, 'sanctum')->postJson('/api/v1/employer/jobs', [
        'title' => 'Tailor', 'description' => 'Stitch kurtas.', 'category' => 'Tailoring', 'vacancies' => 1,
        'status' => 'draft', 'city' => 'Jaipur', 'state' => 'Rajasthan',
        'shifts' => ['overtime', 'day', 'part_time'], 'shift_start' => '09:00', 'shift_end' => '18:00',
    ])->assertCreated()
        ->assertJsonPath('job.shift', 'day')
        ->assertJsonPath('job.shifts', ['day', 'part_time', 'overtime'])
        ->assertJsonPath('job.shift_labels', ['Day shift', 'Part-time', 'Overtime ready'])
        ->assertJsonPath('job.shift_hours_label', '9:00 AM – 6:00 PM');

    // An older build sends one shift: it becomes the list.
    $job = JobListing::first();
    $this->actingAs($employer, 'sanctum')->putJson("/api/v1/employer/jobs/{$job->id}", [
        'title' => 'Tailor', 'description' => 'Stitch kurtas.', 'category' => 'Tailoring', 'vacancies' => 1,
        'status' => 'draft', 'city' => 'Jaipur', 'state' => 'Rajasthan', 'shift' => 'night',
    ])->assertOk()->assertJsonPath('job.shifts', ['night']);

    // A job saved before 7 Dec has only `shift`.
    $old = new JobListing(['shift' => 'rotational', 'shifts' => null]);
    expect($old->shiftList())->toBe(['rotational']);
});

it('re-syncs only karigars active in the last hour', function () {
    $token = $this->worker->createToken('app');
    $token->accessToken->forceFill(['last_used_at' => now()->subMinutes(10)])->save();

    $other = User::factory()->create(['role' => UserRole::Worker->value]);
    $other->workerProfile()->create(['skills' => ['Weaving']]);

    $this->artisan('karigars:sync-active')->expectsOutputToContain('Re-synced 1 recently active karigars.')->assertOk();

    // The newest token use, when it is later than the last profile change.
    WorkerProfile::where('user_id', $this->worker->id)->update(['updated_at' => now()->subDay()]);
    expect($this->worker->workerProfile()->first()->activeAt())->toBe(now()->subMinutes(10)->timestamp);
});

it('saves the new answers and the pay mode from the web profile, and clears them', function () {
    giveLocation($this->worker);
    $this->withoutVite()->actingAs($this->worker)->get('/worker/profile')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('profile/Worker')->has('options.wage_types', 3)->has('options.shifts', 6));

    $this->actingAs($this->worker)->patch('/worker/profile', [
        'skills' => ['Tailoring'], 'experience_years' => 3, 'expected_wage' => 700, 'wage_type' => 'daily',
        'birth_date' => '1995-01-20', 'english_level' => 'fluent', 'skill_certificate' => 'ITI',
        'resources' => ['pan'], 'shift_preferences' => ['night'],
    ])->assertSessionHasNoErrors();

    $profile = $this->worker->workerProfile->fresh();
    expect($profile->wage_type)->toBe('daily')
        ->and($profile->birth_date->toDateString())->toBe('1995-01-20')
        ->and($profile->resources)->toBe(['pan'])
        ->and($profile->shift_preferences)->toBe(['night']);

    $this->actingAs($this->worker)->patch('/worker/profile', [
        'skills' => ['Tailoring'], 'experience_years' => 3, 'birth_date' => '', 'english_level' => '', 'resources' => '', 'shift_preferences' => '',
    ])->assertSessionHasNoErrors();

    $profile = $profile->fresh();
    expect($profile->birth_date)->toBeNull()
        ->and($profile->english_level)->toBeNull()
        ->and($profile->resources)->toBeNull();
});

it('drops old shift times when only part-time or overtime is left', function () {
    $employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $employer->employerProfile()->create(['company_name' => 'Sri Sai']);
    giveJobPlan($employer);
    $base = ['title' => 'Tailor', 'description' => 'Stitch kurtas.', 'category' => 'Tailoring', 'vacancies' => 1, 'status' => 'draft', 'city' => 'Jaipur', 'state' => 'Rajasthan'];

    $this->actingAs($employer, 'sanctum')->postJson('/api/v1/employer/jobs', $base + ['shifts' => ['day'], 'shift_start' => '09:00', 'shift_end' => '18:00'])->assertCreated();
    $job = JobListing::first();

    $this->actingAs($employer, 'sanctum')->putJson("/api/v1/employer/jobs/{$job->id}", $base + ['shifts' => ['part_time', 'overtime']])
        ->assertOk()->assertJsonPath('job.shift', 'part_time');
    expect($job->fresh()->shift_start)->toBeNull()->and($job->fresh()->shift_end)->toBeNull();
});

it('reads every karigar’s rating in one query, the same as one by one', function () {
    $employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $other = User::factory()->create(['role' => UserRole::Worker->value]);
    foreach ([5, 4] as $rating) {
        App\Models\Review::forceCreate(['reviewer_id' => $employer->id, 'reviewee_id' => $this->worker->id, 'rating' => $rating, 'comment' => 'ok']);
    }

    expect(User::averageRatings([$this->worker->id, $other->id]))->toBe([$this->worker->id => 4.5])
        ->and($this->worker->averageRating())->toBe(4.5)
        ->and(User::averageRatings([]))->toBe([]);
});
