<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Msg91Service;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->karigar = User::factory()->create(['role' => UserRole::Worker->value, 'phone' => '9000000077']);
    $this->karigar->workerProfile()->create([]);
});

it('asks for state and city with the profile, and never lets them be emptied', function () {
    $this->actingAs($this->karigar, 'sanctum');

    $this->patchJson('/api/v1/worker/profile', ['name' => 'Ramesh', 'skills' => ['Tailor']])->assertJsonValidationErrors(['state', 'city']);
    // The app's first step saves the name before the place is known.
    $this->patchJson('/api/v1/worker/profile', ['name' => 'Ramesh', 'gender' => 'male'])->assertOk();
    // One switch still saves on its own.
    $this->patchJson('/api/v1/worker/profile', ['screening_calls_opted_out' => true])->assertOk();

    $this->patchJson('/api/v1/worker/profile', ['name' => 'Ramesh', 'state' => 'Rajasthan', 'city' => 'Jaipur'])->assertOk();
    $this->karigar->refresh();

    $this->patchJson('/api/v1/worker/profile', ['city' => ''])->assertJsonValidationErrors('city');
    $this->patchJson('/api/v1/worker/profile', ['name' => 'Ramesh K'])->assertOk();
    $this->actingAs($this->karigar)->patch('/worker/profile', ['state' => '', 'city' => ''])->assertSessionHasErrors(['state', 'city']);

    expect($this->karigar->workerProfile->fresh()->city)->toBe('Jaipur');
});

it('takes no application without a location', function () {
    $employer = User::factory()->create(['role' => UserRole::Employer->value]);
    giveJobPlan($employer);
    $job = $employer->jobListings()->create(['title' => 'Tailor', 'description' => 'x', 'status' => 'active', 'city' => 'Jaipur', 'state' => 'Rajasthan']);

    $this->actingAs($this->karigar, 'sanctum')->postJson("/api/v1/jobs/{$job->id}/apply")
        ->assertStatus(422)->assertJson(['code' => 'location_required']);
    $this->actingAs($this->karigar)->post("/jobs/{$job->id}/apply")->assertRedirect('/worker/setup');

    expect($job->applications()->count())->toBe(0);
});

it('sends a karigar who left sign-up halfway back to it at the next sign-in', function () {
    $this->mock(Msg91Service::class)->shouldReceive('verifyOtp')->andReturn(['status' => true, 'message' => '']);
    $signIn = fn () => $this->postJson('/api/v1/auth/otp/verify', ['phone' => '9000000077', 'otp' => '1234', 'role' => 'worker'])->assertOk();

    $signIn()->assertJson(['is_new' => false, 'needs_registration' => true]);

    $this->karigar->workerProfile->update(['state' => 'Rajasthan', 'city' => 'Jaipur', 'skills' => ['Tailor']]);
    $signIn()->assertJson(['needs_registration' => false]);
});

it('takes only a real name from a karigar, in the app and on the web', function (string $name) {
    $this->actingAs($this->karigar, 'sanctum')->patchJson('/api/v1/worker/profile', ['name' => $name])->assertJsonValidationErrors('name');
    $this->actingAs($this->karigar)->patch('/worker/profile', ['name' => $name])->assertSessionHasErrors('name');
    $this->post('/worker/setup', ['name' => $name])->assertSessionHasErrors('name');
})->with(['', 'h', 'Karigar 8379', '9000000077', 'ramesh@example.com']);

it('keeps a karigar without a real name in sign-up and out of applications', function () {
    $this->mock(Msg91Service::class)->shouldReceive('verifyOtp')->andReturn(['status' => true, 'message' => '']);
    $this->karigar->update(['name' => 'Karigar 0077']);
    $this->karigar->workerProfile->update(['state' => 'Rajasthan', 'city' => 'Jaipur', 'skills' => ['Tailor']]);
    $employer = User::factory()->create(['role' => UserRole::Employer->value]);
    giveJobPlan($employer);
    $job = $employer->jobListings()->create(['title' => 'Tailor', 'description' => 'x', 'status' => 'active', 'city' => 'Jaipur', 'state' => 'Rajasthan']);
    $signIn = fn () => $this->postJson('/api/v1/auth/otp/verify', ['phone' => '9000000077', 'otp' => '1234', 'role' => 'worker'])->assertOk();

    $signIn()->assertJson(['needs_registration' => true]);
    $this->actingAs($this->karigar, 'sanctum')->postJson("/api/v1/jobs/{$job->id}/apply")->assertStatus(422)->assertJson(['code' => 'name_required']);
    $this->actingAs($this->karigar)->post("/jobs/{$job->id}/apply")->assertRedirect('/worker/setup');

    $this->karigar->update(['name' => 'रमेश']);
    $signIn()->assertJson(['needs_registration' => false]);
});

it('marks a karigar without a real name on the admin list', function () {
    $this->withoutVite();
    $this->karigar->update(['name' => 'Karigar 8379']);

    $this->actingAs(superAdmin())->get('/admin/karigars')
        ->assertInertia(fn ($page) => $page->where('workers.data.0.name_missing', true));
});
