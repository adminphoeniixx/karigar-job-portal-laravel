<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Support\Gstin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

// GST number, 2026-11-20: optional on sign-up step 5 ("Skip for now" sends
// none), but one that is given must be a real-looking GSTIN: 15 characters,
// the shape, a state code that exists and the right check character.

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('private');

    $this->employer = User::factory()->create(['role' => UserRole::Employer->value, 'name' => 'Anil']);
    $this->employer->employerProfile()->create([]);
});

it('tells a real GSTIN from a mistyped one', function () {
    // The GST portal's own sample, the company's GSTIN and the example shown.
    expect(Gstin::isValid('27AAPFU0939F1ZV'))->toBeTrue()
        ->and(Gstin::isValid('06AAFCP6967R1ZF'))->toBeTrue()
        ->and(Gstin::isValid(Gstin::EXAMPLE))->toBeTrue()
        ->and(Gstin::isValid('22abcde 1234-f1za'))->toBeTrue()
        ->and(Gstin::checkCharacter('27AAPFU0939F1Z'))->toBe('V')
        ->and(Gstin::problem('27AAPFU0939F1ZW'))->toBe('check')
        ->and(Gstin::problem('27AAPUF0939F1ZV'))->toBe('check')
        ->and(Gstin::problem('99AAPFU0939F1ZV'))->toBe('state')
        ->and(Gstin::problem('27AAPFU0939F0ZV'))->toBe('format')
        ->and(Gstin::problem('27AAPFU0939F1Z'))->toBe('length');
});

it('gives the apps the GSTIN shape and an example that passes', function () {
    $gst = collect($this->getJson('/api/v1/reference')->assertOk()->json('verification.documents'))->firstWhere('key', 'gst');

    expect($gst['pattern'])->toBe(Gstin::PATTERN)
        ->and($gst['hint'])->toBe('22ABCDE1234F1ZA')
        ->and(preg_match('/'.$gst['pattern'].'/', $gst['hint']))->toBe(1);
});

it('saves a GST number in capitals, without the spaces it was typed with', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->patchJson('/api/v1/employer/profile', ['gstin' => ' 22abcde 1234-f1za '])
        ->assertOk()
        ->assertJsonPath('data.gstin', '22ABCDE1234F1ZA');
});

it('turns back a GST number that cannot be real, saying what is wrong', function (string $gstin, string $message) {
    $this->employer->employerProfile->update(['gstin' => '27AAPFU0939F1ZV']);

    $this->actingAs($this->employer, 'sanctum')
        ->patchJson('/api/v1/employer/profile', ['gstin' => $gstin, 'finish' => true])
        ->assertUnprocessable()
        ->assertJsonPath('errors.gstin', [$message]);

    expect($this->employer->employerProfile->fresh()->gstin)->toBe('27AAPFU0939F1ZV');
})->with([
    'a mistyped character' => ['22ABCDE1234F1Z5', 'This GST number is not valid. Check it for a typing mistake.'],
    'two characters swapped' => ['27AAPUF0939F1ZV', 'This GST number is not valid. Check it for a typing mistake.'],
    'no such state' => ['99ABCDE1234F1ZP', 'A GST number starts with a state code (01–38). Check the first two digits.'],
    'too short' => ['22ABCDE1234F1Z', 'A GST number has 15 characters, like 22ABCDE1234F1ZA.'],
    'a PAN instead' => ['ABCDE1234F', 'A GST number has 15 characters, like 22ABCDE1234F1ZA.'],
    'the wrong shape' => ['22ABCDE1234F0ZA', 'Enter the GST number in the format 22ABCDE1234F1ZA.'],
]);

it('needs no GST number: the business PAN will do, and an empty box is none', function () {
    // "Verify & Finish" with the PAN only (GST or PAN: SignupGstOrPanTest).
    $this->actingAs($this->employer, 'sanctum')
        ->patchJson('/api/v1/employer/profile', [
            'name' => 'Anil Sharma', 'hiring_as' => 'business', 'company_name' => 'Sri Sai Constructions',
            'industry' => 'Manufacturing', 'hiring_categories' => ['Welder'],
            'city' => 'Raipur', 'state' => 'Chhattisgarh', 'pan_number' => 'ABCDE1234F', 'finish' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.gstin', null);

    $this->actingAs($this->employer, 'sanctum')
        ->patchJson('/api/v1/employer/profile', ['gstin' => ''])
        ->assertOk()
        ->assertJsonPath('data.gstin', null);
});

it('shows the same message on the website profile form', function () {
    $this->actingAs($this->employer)
        ->from(route('employer.profile.edit'))
        ->patch(route('employer.profile.update'), ['gstin' => '22ABCDE1234F1Z5'])
        ->assertRedirect(route('employer.profile.edit'))
        ->assertSessionHasErrors(['gstin' => 'This GST number is not valid. Check it for a typing mistake.']);
});

it('checks the GST number on business verification too, with one message', function () {
    $kyc = fn (string $gstin) => [
        'business_type' => 'partnership',
        'legal_name' => 'Sharma & Sons',
        'registered_address' => 'Delhi',
        'pan_number' => 'AAFFS1234K',
        'pan_doc' => UploadedFile::fake()->image('pan.jpg'),
        'gstin' => $gstin,
        'gst_doc' => UploadedFile::fake()->image('gst.jpg'),
    ];

    // Its PAN part matches, its last character is a typing mistake.
    $this->actingAs($this->employer, 'sanctum')
        ->post('/api/v1/employer/kyc', $kyc('07AAFFS1234K1Z5'), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.gstin', ['This GST number is not valid. Check it for a typing mistake.']);

    $this->actingAs($this->employer, 'sanctum')
        ->post('/api/v1/employer/kyc', $kyc('07aaffs1234k1z8'), ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('gstin', '07AAFFS1234K1Z8');
});
