<?php

use App\Enums\UserRole;
use App\Models\CityAd;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\CityReadyNotification;
use App\Support\CityGrowth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Setting::set(CityGrowth::TARGET_KEY, '3');
});

function cityKarigar(string $city, string $state, ?float $lat = null, ?float $lng = null, array $extra = [], array $account = [], ?string $kyc = 'verified'): User
{
    $user = User::factory()->create(['role' => UserRole::Worker->value, ...$account]);
    $user->workerProfile()->create(['city' => $city, 'state' => $state, 'latitude' => $lat, 'longitude' => $lng, 'available' => true, 'skills' => ['Tailoring'], ...$extra]);

    $kyc && $user->kyc()->create(['status' => $kyc, 'reviewed_at' => $kyc === 'verified' ? now() : null]);

    return $user;
}

function cityJob(string $city, string $state): void
{
    $employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $employer->employerProfile()->create(['company_name' => 'Looms', 'city' => $city, 'state' => $state]);
    giveJobPlan($employer);
    $employer->jobListings()->create(['title' => 'Tailor', 'description' => 'x', 'status' => 'active', 'city' => $city, 'state' => $state]);
}

it('counts names of one place together, and only karigars who can be hired', function () {
    cityKarigar('Gurugram', 'Haryana', 28.4595, 77.0266);
    cityKarigar('Gurugram', 'Haryana', 28.4595, 77.0266);
    cityKarigar('gurugram ', 'Haryana');
    cityKarigar('Gurgaon', 'Haryana', 28.4601, 77.0300);
    cityKarigar('Panipat', 'Haryana', 29.3909, 76.9635);
    cityKarigar('Panipat', 'Haryana', 29.3909, 76.9635, ['available' => false]);
    cityKarigar('Panipat', 'Haryana', 29.3909, 76.9635, [], ['suspended_at' => now()]);
    // Close by, but another state: its own market.
    cityKarigar('Delhi', 'Delhi', 28.5000, 77.0500);

    $cities = CityGrowth::cities()->keyBy('city');

    expect($cities)->toHaveCount(3)
        ->and($cities['Gurugram'])->toMatchArray(['karigars' => 4, 'nearby' => ['Gurgaon'], 'status' => 'ready', 'open_jobs' => 0])
        ->and($cities['Panipat'])->toMatchArray(['karigars' => 1, 'missing' => 2, 'status' => 'growing', 'days_left' => 28])
        ->and($cities['Delhi']['karigars'])->toBe(1);
});

it('counts only verified karigars, and shows who waits for a KYC', function () {
    cityKarigar('Jaipur', 'Rajasthan');
    foreach (['pending', 'pending', 'rejected', null] as $kyc) {
        cityKarigar('Jaipur', 'Rajasthan', kyc: $kyc);
    }

    expect(CityGrowth::cities()[0])->toMatchArray(['karigars' => 1, 'kyc_pending' => 2, 'kyc_missing' => 2, 'missing' => 2, 'status' => 'growing', 'new_karigars' => 1]);

    // No KYC is asked of karigars: everyone may apply, everyone counts.
    Setting::set('worker_verification_enabled', '0');
    expect(CityGrowth::cities()[0])->toMatchArray(['karigars' => 5, 'kyc_pending' => 0, 'kyc_missing' => 0, 'status' => 'ready']);
});

it('does not recommend a city that has jobs enough', function () {
    foreach (range(1, 3) as $i) {
        cityKarigar('Jaipur', 'Rajasthan');
    }
    expect(CityGrowth::cities()[0]['status'])->toBe('ready');

    cityJob('Jaipur', 'Rajasthan');
    expect(CityGrowth::cities()[0])->toMatchArray(['status' => 'served', 'open_jobs' => 1, 'employers' => 1]);
});

it('tells the admins once when a city becomes ready', function () {
    Notification::fake();
    $boss = superAdmin();
    $reports = roleAdmin(['reports' => 'view']);
    $kycOnly = roleAdmin(['kyc' => 'manage']);
    cityKarigar('Jaipur', 'Rajasthan');
    cityKarigar('Jaipur', 'Rajasthan');

    $this->artisan('cities:recommend')->assertSuccessful();
    Notification::assertNothingSent();

    cityKarigar('Jaipur', 'Rajasthan');
    $this->artisan('cities:recommend')->assertSuccessful();
    $this->artisan('cities:recommend')->assertSuccessful();

    Notification::assertSentToTimes($boss, CityReadyNotification::class, 1);
    Notification::assertSentToTimes($reports, CityReadyNotification::class, 1);
    Notification::assertNotSentTo($kycOnly, CityReadyNotification::class);
    expect(CityAd::sole())->city->toBe('Jaipur')->alerted_count->toBe(3);
});

it('puts the alert in the bell with a link', function () {
    $boss = superAdmin();
    foreach (range(1, 3) as $i) {
        cityKarigar('Jaipur', 'Rajasthan');
    }
    CityGrowth::announce();

    expect($boss->notifications()->sole()->data)->toMatchArray(['type' => 'city.ready', 'url' => '/admin/city-growth', 'title' => 'Jaipur is ready for job post ads']);
});

it('follows an ad from start to stop', function () {
    $boss = superAdmin();
    foreach (range(1, 3) as $i) {
        cityKarigar('Jaipur', 'Rajasthan');
    }
    $place = ['state' => 'Rajasthan', 'city' => 'Jaipur'];
    $this->actingAs($boss)->get('/admin/overview')->assertInertia(fn ($page) => $page->where('readyCities.0.city', 'Jaipur'));

    $this->post('/admin/city-growth/ad', [...$place, 'running' => true])->assertRedirect();
    $this->travel(1)->days();
    cityJob('Jaipur', 'Rajasthan');

    $this->get('/admin/city-growth')->assertOk()->assertInertia(fn ($page) => $page->component('admin/CityGrowth')
        ->where('cities.0.status', 'ad_running')->where('cities.0.ad.employers', 1)->where('cities.0.ad.jobs', 1));
    $this->get('/admin/overview')->assertInertia(fn ($page) => $page->has('readyCities', 0));

    $this->post('/admin/city-growth/ad', [...$place, 'running' => false])->assertRedirect();
    expect(CityGrowth::cities()[0]['ad'])->toBeNull();
    $this->post('/admin/city-growth/ad', ['state' => 'Goa', 'city' => 'Panaji', 'running' => true])->assertNotFound();
});

it('lets only a managing admin change the target', function () {
    $this->actingAs(roleAdmin(['reports' => 'view']))->get('/admin/city-growth')->assertOk();
    $this->post('/admin/city-growth/target', ['target' => 50])->assertForbidden();

    $this->actingAs(superAdmin())->post('/admin/city-growth/target', ['target' => 0])->assertSessionHasErrors('target');
    $this->post('/admin/city-growth/target', ['target' => 50])->assertRedirect();
    expect(CityGrowth::target())->toBe(50);
});
