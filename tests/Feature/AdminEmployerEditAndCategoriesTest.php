<?php

use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\User;

/**
 * QA 17 Dec 2026: the admin edits an employer's profile from Admin →
 * Employers, and Categories gets search plus Add / Edit popups with job
 * titles (sub-categories) and skills.
 */
beforeEach(function () {
    config(['scout.driver' => 'null']);
    $this->admin = User::factory()->create(['role' => UserRole::Admin->value]);
    $this->employer = User::factory()->create(['role' => UserRole::Employer->value, 'name' => 'Employer 1720', 'phone' => '9582371720']);
});

it('lists each employer with the profile the Edit popup needs', function () {
    $this->employer->employerProfile()->create(['company_name' => 'Rare Threads', 'city' => 'Noida', 'gstin' => null]);

    $this->actingAs($this->admin)->get('/admin/employers')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('employers.data.0.profile.company_name', 'Rare Threads')
            ->where('employers.data.0.profile.name', 'Employer 1720')
            ->has('options.industries')
            ->has('options.crafts'));
});

it('lets the admin fix an employer\'s company name and profile', function () {
    $this->actingAs($this->admin)->post("/admin/employers/{$this->employer->id}/profile", [
        'name' => 'Naina Kapoor',
        'email' => 'naina@example.com',
        'hiring_as' => 'business',
        'company_name' => 'Rare Threads By Naina',
        'industry' => 'Manufacturing',
        'company_size' => '11–50',
        'hiring_categories' => ['Tailoring'],
        'city' => 'Noida',
        'state' => 'Uttar Pradesh',
        'area' => 'Sector 63',
        'gstin' => '',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->employer->refresh();
    expect($this->employer->name)->toBe('Naina Kapoor')
        ->and($this->employer->email)->toBe('naina@example.com')
        ->and($this->employer->employerProfile->company_name)->toBe('Rare Threads By Naina')
        ->and($this->employer->businessName())->toBe('Rare Threads By Naina');
});

it('wants a company name for a business, and only admins may edit', function () {
    $this->actingAs($this->admin)->post("/admin/employers/{$this->employer->id}/profile", [
        'name' => 'Naina', 'hiring_as' => 'business', 'company_name' => '',
    ])->assertSessionHasErrors('company_name');

    $this->actingAs($this->employer)->post("/admin/employers/{$this->employer->id}/profile", [
        'name' => 'Hacked', 'company_name' => 'X',
    ])->assertForbidden();

    $worker = User::factory()->create(['role' => UserRole::Worker->value]);
    $this->actingAs($this->admin)->post("/admin/employers/{$worker->id}/profile", ['name' => 'X', 'company_name' => 'X'])->assertNotFound();
});

it('adds a category with its job titles and skills from the popup', function () {
    $this->actingAs($this->admin)->post('/admin/categories', [
        'name' => '  Zari   Work ',
        'is_active' => true,
        'sort_order' => 5,
        'job_titles' => ['Zari Karigar', 'zari karigar', '', 'Zardozi Artisan'],
        'skills' => ['Zardozi', null],
    ])->assertSessionHasNoErrors();

    $category = Category::where('name', 'Zari Work')->firstOrFail();
    expect($category->job_titles)->toBe(['Zari Karigar', 'Zardozi Artisan'])
        ->and($category->skills)->toBe(['Zardozi'])
        ->and($category->sort_order)->toBe(5)
        ->and($category->slug)->toBe('zari-work');
});

it('edits a category in the popup and carries its jobs to a new name', function () {
    $category = Category::create(['name' => 'Zari', 'is_active' => true, 'job_titles' => ['Zari Karigar']]);
    $job = $this->employer->jobListings()->create([
        'title' => 'Zari worker', 'description' => 'Zari', 'category' => 'Zari', 'vacancies' => 1,
        'contact_mode' => 'apply', 'requires_worker_fee' => false, 'status' => JobStatus::Active,
    ]);

    $this->actingAs($this->admin)->patch("/admin/categories/{$category->id}", [
        'name' => 'Zari Work',
        'job_titles' => ['Zardozi Artisan'],
        'skills' => ['Zardozi'],
        'sort_order' => null,
    ])->assertSessionHasNoErrors();

    $category->refresh();
    expect($category->name)->toBe('Zari Work')
        ->and($category->job_titles)->toBe(['Zardozi Artisan'])
        ->and($category->sort_order)->toBe(999)
        ->and($job->fresh()->category)->toBe('Zari Work');

    $this->actingAs($this->admin)->get('/admin/categories')
        ->assertInertia(fn ($page) => $page->where('categories.0.jobs_count', 1));
});
