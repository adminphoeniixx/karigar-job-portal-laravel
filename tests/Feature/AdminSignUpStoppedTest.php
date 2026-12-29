<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config(['services.worker_setup_required' => true, 'services.employer_setup_required' => true, 'services.worker_kyc_at_sign_up_since' => '2026-12-28 15:30:00', 'services.employer_kyc_at_sign_up_since' => '2026-12-28 17:00:00']);
    $this->travelTo('2026-12-29 06:00:00');
});

it('says at which step a karigar left sign-up, and filters by it', function () {
    $place = ['state' => 'Delhi', 'city' => 'Delhi'];
    $make = function (string $name, array $profile, ?string $kyc = null, ?string $joined = null) {
        $user = User::factory()->create(['role' => UserRole::Worker->value, 'name' => $name, 'phone' => fake()->unique()->numerify('98########'), 'created_at' => $joined ?? now()]);
        $user->workerProfile()->create($profile);
        $kyc && $user->kyc()->create(['status' => $kyc]);
    };
    $make('Karigar 1234', []);
    $make('Suman Devi', []);
    $make('Laxmi Devi', $place);
    $make('Yusuf Khan', [...$place, 'skills' => ['Tailoring']]);
    $make('Sona Vaishnav', [...$place, 'skills' => ['Tailoring']], 'pending');
    // Finished before the documents became compulsory.
    $make('Old Karigar', [...$place, 'skills' => ['Tailoring']], null, '2026-12-20 06:00:00');

    $rows = fn (string $query = '') => collect($this->actingAs($this->boss ??= superAdmin())->get('/admin/karigars'.$query)->assertOk()
        ->viewData('page')['props']['workers']['data'])->pluck('stopped_at', 'name')->all();

    $stopped = ['Karigar 1234' => 'Name', 'Suman Devi' => 'Location', 'Laxmi Devi' => 'Skills and experience', 'Yusuf Khan' => 'Documents (KYC)'];
    expect($rows())->toEqualCanonicalizing([...$stopped, 'Sona Vaishnav' => null, 'Old Karigar' => null])
        ->and($rows()['Laxmi Devi'])->toBe('Skills and experience')
        ->and($rows()['Yusuf Khan'])->toBe('Documents (KYC)')
        ->and($rows('?signup=unfinished'))->toHaveCount(4)->toHaveKeys(array_keys($stopped))
        ->and($rows('?signup=finished'))->toHaveCount(2)->toHaveKeys(['Sona Vaishnav', 'Old Karigar']);
});

it('does the same for employers', function () {
    $new = User::factory()->create(['role' => UserRole::Employer->value, 'name' => 'New Owner', 'phone' => '9811111111']);
    $new->employerProfile()->create([]);
    $noKyc = User::factory()->create(['role' => UserRole::Employer->value, 'name' => 'Home Owner', 'phone' => '9811111112']);
    $noKyc->employerProfile()->create(['hiring_as' => 'individual']);

    $this->actingAs(superAdmin())->get('/admin/employers?signup=unfinished')->assertOk()->assertInertia(fn ($page) => $page->has('employers.data', 2)
        ->where('employers.data', fn ($rows) => collect($rows)->pluck('stopped_at', 'name')->sortKeys()->all() === ['Home Owner' => 'Documents (KYC)', 'New Owner' => 'Business details']));
    $this->get('/admin/employers?signup=finished')->assertInertia(fn ($page) => $page->has('employers.data', 0));
});
