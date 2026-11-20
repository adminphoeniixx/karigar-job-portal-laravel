<?php

use App\Enums\UserRole;
use App\Models\EmployerProfile;
use App\Models\Setting;
use App\Models\User;
use App\Support\Verification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

// Sign-up step 5 "Verify your business", 2026-11-20: "Verify & Finish" needs a
// GST number or, without one, the business PAN; "Skip for now" (no `finish`)
// needs neither. The PAN is checked, compared with the GST number, kept
// encrypted and only returned to the employer.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->employer = User::factory()->create(['role' => UserRole::Employer->value, 'name' => 'Anil']);
    $this->employer->employerProfile()->create([]);
});

/**
 * The last step's "Verify & Finish", with the earlier steps' answers.
 *
 * @return array<string, mixed>
 */
function verifyAndFinish(array $step5 = []): array
{
    return $step5 + [
        'name' => 'Anil Sharma', 'hiring_as' => 'business', 'company_name' => 'Sri Sai Constructions',
        'industry' => 'Manufacturing', 'hiring_categories' => ['Welder'],
        'city' => 'Raipur', 'state' => 'Chhattisgarh', 'finish' => true,
    ];
}

it('will not finish a business with neither a GST number nor a PAN', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->patchJson('/api/v1/employer/profile', verifyAndFinish())
        ->assertUnprocessable()
        ->assertJsonPath('errors.pan_number', ['Enter your business PAN, or a GST number.'])
        ->assertJsonMissingValidationErrors(['gstin']);

    // A contractor neither, and empty boxes count as nothing.
    $this->actingAs($this->employer, 'sanctum')
        ->patchJson('/api/v1/employer/profile', verifyAndFinish(['hiring_as' => 'contractor', 'gstin' => '', 'pan_number' => ' ']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['pan_number']);
});

it('finishes with the business PAN alone, saved in capitals and kept encrypted', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->patchJson('/api/v1/employer/profile', verifyAndFinish(['pan_number' => ' abcde 1234-f ']))
        ->assertOk()
        ->assertJsonPath('data.pan_number', 'ABCDE1234F')
        ->assertJsonPath('data.gstin', null);

    $profile = EmployerProfile::first();
    expect($profile->pan_number)->toBe('ABCDE1234F')
        ->and(DB::table('employer_profiles')->value('pan_number'))->not->toBe('ABCDE1234F')
        ->and($profile->toArray())->not->toHaveKey('pan_number');
});

it('finishes with a GST number alone', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->patchJson('/api/v1/employer/profile', verifyAndFinish(['gstin' => '22ABCDE1234F1ZA']))
        ->assertOk()
        ->assertJsonPath('data.pan_number', null);
});

it("checks the PAN, and that the GST number is the PAN's", function () {
    $this->actingAs($this->employer, 'sanctum')
        ->patchJson('/api/v1/employer/profile', verifyAndFinish(['pan_number' => 'ABCD1234F']))
        ->assertUnprocessable()
        ->assertJsonPath('errors.pan_number', ['PAN must be in the format ABCDE1234F.']);

    $this->actingAs($this->employer, 'sanctum')
        ->patchJson('/api/v1/employer/profile', verifyAndFinish(['gstin' => '22ABCDE1234F1ZA', 'pan_number' => 'ABCDE1234G']))
        ->assertUnprocessable()
        ->assertJsonPath('errors.gstin', ['This GST number does not match the business PAN.'])
        ->assertJsonMissingValidationErrors(['pan_number']);

    $this->actingAs($this->employer, 'sanctum')
        ->patchJson('/api/v1/employer/profile', verifyAndFinish(['gstin' => '22ABCDE1234F1ZA', 'pan_number' => 'ABCDE1234F']))
        ->assertOk();
});

it('compares a PAN sent later with the GST number already saved', function () {
    $this->employer->employerProfile->update(['gstin' => '22ABCDE1234F1ZA']);

    $this->actingAs($this->employer, 'sanctum')
        ->patchJson('/api/v1/employer/profile', ['pan_number' => 'ABCDE1234G'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.pan_number', ['This GST number does not match the business PAN.']);
});

it('asks for neither on "Skip for now", from an individual, or with verification off', function () {
    // "Skip for now": the steps' answers without `finish`.
    $skip = verifyAndFinish();
    unset($skip['finish']);
    $this->actingAs($this->employer, 'sanctum')->patchJson('/api/v1/employer/profile', $skip)->assertOk();

    // An individual's step 5 is Aadhaar + a residence proof instead.
    $this->actingAs($this->employer, 'sanctum')
        ->patchJson('/api/v1/employer/profile', verifyAndFinish(['hiring_as' => 'individual', 'industry' => 'Home Repair & Maintenance', 'company_name' => null]))
        ->assertOk();

    // With verification off the app hides step 5.
    Setting::set(Verification::KEY, '0');
    $this->actingAs($this->employer, 'sanctum')
        ->patchJson('/api/v1/employer/profile', verifyAndFinish(['hiring_as' => 'contractor']))
        ->assertOk();
});

it('counts a business PAN in place of the GST number towards completion', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->patchJson('/api/v1/employer/profile', verifyAndFinish([
            'pan_number' => 'ABCDE1234F', 'phone' => '9876543210', 'about' => 'Steel fabrication',
            'address' => 'Plot 4, Urla', 'latitude' => 21.3, 'longitude' => 81.6,
        ]))
        ->assertOk()
        ->assertJsonPath('data.completion', 100);
});
