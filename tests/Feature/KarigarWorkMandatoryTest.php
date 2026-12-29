<?php

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Category::query()->updateOrCreate(['name' => 'Tailoring'], ['slug' => 'tailoring', 'is_active' => true, 'skills' => ['Cutting', 'Stitching']]);
    Category::flushCache();
    $this->karigar = User::factory()->create(['role' => UserRole::Worker->value, 'name' => 'Ramesh Kumar', 'phone' => '9000000078']);
    $this->karigar->workerProfile()->create(['state' => 'Rajasthan', 'city' => 'Jaipur']);
});

it('asks for a skill besides the category, and the experience, in the app', function () {
    $save = fn (array $data) => $this->actingAs($this->karigar->fresh(), 'sanctum')->patchJson('/api/v1/worker/profile', $data);

    $save(['skills' => [], 'experience_years' => 2])->assertJsonValidationErrors('skills');
    $save(['skills' => ['Tailoring'], 'experience_years' => 2])->assertJsonValidationErrors('skills');
    $save(['skills' => ['Tailoring', 'Cutting']])->assertJsonValidationErrors('experience_years');
    $save(['skills' => ['Tailoring', 'Cutting'], 'experience_years' => 0])->assertOk();

    // Once saved, neither can be emptied, and other fields save alone.
    $save(['experience_years' => null])->assertJsonValidationErrors('experience_years');
    $save(['skills' => null])->assertJsonValidationErrors('skills');
    $save(['bio' => 'Tailor'])->assertOk();
    expect($this->karigar->workerProfile->fresh())->experience_years->toBe(0)->skills->toBe(['Tailoring', 'Cutting']);
});

it('asks for them on the web profile', function () {
    $save = fn (array $data) => $this->actingAs($this->karigar->fresh())->patch('/worker/profile', $data);

    config(['services.worker_setup_required' => false]);
    $save(['skills' => '', 'experience_years' => ''])->assertSessionHasErrors('skills');
    $save(['skills' => ['Tailoring', 'Cutting'], 'experience_years' => ''])->assertSessionHasErrors('experience_years');
    $save(['skills' => ['Tailoring', 'Cutting'], 'experience_years' => '0'])->assertSessionHasNoErrors();
});

it('asks for them in the web sign-up', function () {
    $answers = [
        'name' => 'Ramesh Kumar', 'gender' => 'male', 'state' => 'Rajasthan', 'city' => 'Jaipur',
        'spoken_languages' => ['Hindi'], 'education' => '10th Pass', 'category' => 'Tailoring',
    ];

    $this->actingAs($this->karigar)->post('/worker/setup', $answers)->assertSessionHasErrors(['skills', 'experience_years', 'area', 'expected_wage', 'email']);
    $answers += ['email' => 'ramesh.k@example.com', 'area' => 'Sanganer', 'expected_wage' => 18000];
    $this->post('/worker/setup', [...$answers, 'skills' => ['tailoring'], 'experience_years' => 3])->assertSessionHasErrors('skills');
    $this->post('/worker/setup', [...$answers, 'skills' => ['Cutting'], 'experience_years' => 0])->assertSessionHasNoErrors();
});

it('never lets a sign-up answer be emptied on the profile', function (string $field, mixed $empty) {
    $this->actingAs($this->karigar, 'sanctum')->patchJson('/api/v1/worker/profile', [$field => $empty])->assertJsonValidationErrors($field);
    config(['services.worker_setup_required' => false]);
    $this->actingAs($this->karigar)->patch('/worker/profile', [$field => $empty])->assertSessionHasErrors($field);
})->with([
    ['email', ''], ['email', 'ramesh'], ['gender', ''], ['area', ''], ['education', ''], ['spoken_languages', []], ['expected_wage', ''], ['expected_wage', 0],
]);
