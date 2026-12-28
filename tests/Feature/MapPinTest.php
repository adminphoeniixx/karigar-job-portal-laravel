<?php

use App\Enums\UserRole;
use App\Models\JobListing;
use App\Models\User;
use App\Services\Geocoder;
use App\Support\IndianCities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

uses(RefreshDatabase::class);

// The job form's map never moved for "Kanpur Nagar" + "B 211 Barra 8 Kanpur
// Nagar" (2026-11-20): Nominatim knows Kanpur Nagar only as a district and
// gives up on house numbers. GET /map-pin now tries the address, then its
// place names, then the city's centre from the reference list.

beforeEach(function () {
    config(['scout.driver' => 'null', 'services.geocoder.enabled' => true]);
    Sleep::fake();

    $this->employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $this->employer->employerProfile()->create(['company_name' => 'Kanpur Leather Works']);
});

function mpUrl(array $place): string
{
    return '/map-pin?'.http_build_query($place);
}

it('puts the pin on the city centre from the list without asking Nominatim', function () {
    Http::fake();

    $this->actingAs($this->employer)->getJson(mpUrl(['city' => 'Kanpur Nagar', 'state' => 'Uttar Pradesh']))
        ->assertOk()
        ->assertJsonPath('pin.precision', 'city')
        ->assertJsonPath('pin.latitude', 26.46)
        ->assertJsonPath('pin.longitude', 80.33);

    Http::assertNothingSent();
});

it('places the pin on the address when Nominatim finds it', function () {
    Http::fake(['nominatim.openstreetmap.org/*' => Http::response([['lat' => '26.4499', 'lon' => '80.3319']])]);

    $this->actingAs($this->employer)->getJson(mpUrl(['address' => 'Mall Road', 'city' => 'Kanpur Nagar', 'state' => 'Uttar Pradesh']))
        ->assertOk()
        ->assertJsonPath('pin.precision', 'address')
        ->assertJsonPath('pin.latitude', 26.4499)
        ->assertJsonPath('pin.longitude', 80.3319);

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => str_contains(urldecode($request->url()), 'Mall Road, Kanpur Nagar, Uttar Pradesh, India'));
});

it('tries the place names when the house number defeats Nominatim', function () {
    Http::fakeSequence('nominatim.openstreetmap.org/*')
        ->push([])
        ->push([['lat' => '26.4098', 'lon' => '80.3050']]);

    $this->actingAs($this->employer)->getJson(mpUrl(['address' => 'B 211 Barra 8 Kanpur Nagar', 'city' => 'Kanpur Nagar', 'state' => 'Uttar Pradesh']))
        ->assertOk()
        ->assertJsonPath('pin.precision', 'address')
        ->assertJsonPath('pin.latitude', 26.4098);

    Http::assertSentCount(2);
    Http::assertSent(fn ($request) => str_contains(urldecode($request->url()), 'barra, Kanpur Nagar, Uttar Pradesh, India'));
    // A second apart, as Nominatim asks.
    Sleep::assertSleptTimes(1);
});

it('falls back to the city centre when the address is not found, and asks once a day', function () {
    Http::fake(['nominatim.openstreetmap.org/*' => Http::response([])]);
    $place = ['address' => 'B 211 Barra 8', 'city' => 'Kanpur Nagar', 'state' => 'Uttar Pradesh'];

    $this->actingAs($this->employer)->getJson(mpUrl($place))
        ->assertOk()
        ->assertJsonPath('pin.precision', 'city')
        ->assertJsonPath('pin.latitude', 26.46);
    Http::assertSentCount(2);

    // The miss is remembered: the same address is not sent again.
    $this->actingAs($this->employer)->getJson(mpUrl($place))->assertOk()->assertJsonPath('pin.precision', 'city');
    Http::assertSentCount(2);
});

it('answers null when neither the address nor the city is known', function () {
    Http::fake(['nominatim.openstreetmap.org/*' => Http::response([])]);

    $this->actingAs($this->employer)->getJson(mpUrl(['city' => 'Atlantis', 'state' => 'Uttar Pradesh']))
        ->assertOk()
        ->assertExactJson(['pin' => null]);
});

it('places nothing when the geocoder is switched off', function () {
    config(['services.geocoder.enabled' => false]);

    $this->actingAs($this->employer)->getJson(mpUrl(['city' => 'Kanpur Nagar', 'state' => 'Uttar Pradesh']))
        ->assertOk()
        ->assertExactJson(['pin' => null]);
});

it('serves karigars too, for their profile map', function () {
    Http::fake();
    $worker = User::factory()->create(['role' => UserRole::Worker->value]);

    $this->actingAs($worker)->getJson(mpUrl(['city' => 'Kanpur Nagar', 'state' => 'Uttar Pradesh']))
        ->assertOk()
        ->assertJsonPath('pin.precision', 'city');
});

it('answers 422 for a city too long', function () {
    $this->actingAs($this->employer)->getJson(mpUrl(['city' => str_repeat('a', 101)]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('city');
});

it('sends a guest to sign in', function () {
    // Web routes answer a guest with the sign-in redirect, JSON or not.
    $this->getJson(mpUrl(['city' => 'Jaipur']))->assertRedirect();
});

it('keeps only the place names of an address', function (string $address, string $expected) {
    expect(Geocoder::placeNames($address, ['Kanpur Nagar', 'Uttar Pradesh']))->toBe($expected);
})->with([
    'house numbers' => ['B 211 Barra 8 Kanpur Nagar', 'barra'],
    'plot and shop words' => ['Plot No. 12, Shop 4, Mall Road', 'mall road'],
    'nothing but numbers' => ['B-211, 8', ''],
    'city and state parts' => ['Govind Nagar, Kanpur Nagar, Uttar Pradesh', 'govind nagar'],
    'hindi words stay whole' => ['बर्रा ८, Kanpur Nagar', 'बर्रा'],
]);

it('saves a job from the app on the city centre when its address cannot be found', function () {
    giveJobPlan($this->employer);
    Http::fake(['nominatim.openstreetmap.org/*' => Http::response([])]);

    $this->actingAs($this->employer, 'sanctum')->postJson('/api/v1/employer/jobs', [
        'title' => 'Leather stitcher', 'description' => 'Stitch leather bags and belts.', 'vacancies' => 1, 'status' => 'draft',
        'city' => 'Kanpur Nagar', 'state' => 'Uttar Pradesh', 'address' => 'B 211 Barra 8 Kanpur Nagar',
    ])->assertCreated();

    $job = JobListing::first();
    expect((float) $job->latitude)->toBe(26.46)->and((float) $job->longitude)->toBe(80.33);
});

it('names the state, city and area at a position, spelled as in our lists', function () {
    Http::fake(['nominatim.openstreetmap.org/*' => Http::sequence()
        ->push(['lat' => '26.82', 'lon' => '75.79', 'address' => ['suburb' => 'Sanganer', 'city' => 'jaipur Municipal Corporation', 'state' => 'Rajasthan']])
        ->push(['lat' => '26.85', 'lon' => '75.80', 'address' => ['village' => 'Nowhere Khurd', 'state' => 'Rajasthan']])
        ->push(['lat' => '51.5', 'lon' => '-0.12', 'address' => ['city' => 'London', 'state' => 'England']]),
    ]);
    $this->actingAs($this->employer);

    $this->getJson(mpUrl(['latitude' => 26.82, 'longitude' => 75.79]))->assertOk()
        ->assertExactJson(['place' => ['state' => 'Rajasthan', 'city' => 'Jaipur', 'area' => 'Sanganer']]);

    // A village the list does not have: a listed town around it instead.
    $near = $this->getJson(mpUrl(['latitude' => 26.85, 'longitude' => 75.80]))->assertOk()->json('place');
    expect($near['state'])->toBe('Rajasthan')
        ->and(IndianCities::all()['Rajasthan'])->toHaveKey($near['city']);

    $this->getJson(mpUrl(['latitude' => 51.5, 'longitude' => -0.12]))->assertOk()->assertExactJson(['place' => null]);
    $this->getJson(mpUrl(['latitude' => 26.85]))->assertStatus(422);
});
