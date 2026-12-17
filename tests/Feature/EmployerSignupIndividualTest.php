<?php

use App\Enums\KycStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\KycDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// Employer sign-up, 2026-11-20: someone hiring for their own home picks a
// type of work and how often they hire (step 2), step 4 offers the skills of
// the industry or type of work picked, and their verification is Aadhaar and
// a residence proof instead of a PAN.

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('private');

    $this->employer = User::factory()->create(['role' => UserRole::Employer->value, 'name' => 'Sunita']);
    $this->employer->employerProfile()->create([]);
});

/**
 * @return array<string, mixed>
 */
function suIndividualKyc(array $overrides = []): array
{
    return $overrides + [
        'business_type' => 'individual',
        'legal_name' => 'Sunita Verma',
        'registered_address' => 'B-12, Lajpat Nagar, Delhi',
        'aadhaar_number' => '1234 5678 9012',
        'aadhaar_doc' => UploadedFile::fake()->image('aadhaar.jpg'),
        'address_proof_type' => 'rent_agreement',
        'address_proof_doc' => UploadedFile::fake()->image('rent.jpg'),
    ];
}

it('gives the apps the types of work, how often, and the platform crafts for step 4', function () {
    foreach (['Tailoring', 'Kadhai / Embroidery', 'Weaving', 'Electrician', 'Handmade Jewellery'] as $i => $name) {
        Category::create(['name' => $name, 'slug' => Str::slug($name), 'is_active' => true, 'sort_order' => $i]);
    }
    Category::flushCache();

    $reference = $this->getJson('/api/v1/reference')->assertOk();

    // Groups of the real crafts, not Plumber / Driver / Cook (3 Dec QA).
    $reference->assertJsonPath('individual_work_types.0', ['name' => 'Clothes & stitching', 'skills' => ['Tailoring', 'Kadhai / Embroidery']])
        ->assertJsonPath('individual_work_types.3.skills', ['Electrician'])
        ->assertJsonPath('individual_work_types.4', ['name' => 'Other', 'skills' => []])
        ->assertJsonPath('hiring_frequencies', [
            ['key' => 'one_time', 'label' => 'One-time work'],
            ['key' => 'occasional', 'label' => 'Occasional'],
            ['key' => 'regular', 'label' => 'Regular / Monthly'],
        ])
        ->assertJsonPath('hiring_skills.Jewellery, bags & accessories', ['Handmade Jewellery']);

    // "Other" and the old types offer every craft.
    $all = ['Tailoring', 'Kadhai / Embroidery', 'Weaving', 'Electrician', 'Handmade Jewellery'];
    expect($reference->json('hiring_skills.Other'))->toBe($all)
        ->and($reference->json('hiring_skills')['Event & Personal Work'])->toBe($all);

    // A business industry offers the crafts it usually hires, in platform order (17 Dec QA).
    $skills = $reference->json('hiring_skills');
    expect($skills['Manufacturing'])->toBe(['Tailoring', 'Kadhai / Embroidery', 'Weaving', 'Handmade Jewellery'])
        ->and($skills['Facility & Maintenance'])->toBe(['Electrician'])
        ->and($skills['Interiors & Furnishing'])->toBe(['Tailoring', 'Kadhai / Embroidery', 'Weaving']);
    foreach ($reference->json('industries') as $industry) {
        expect($skills[$industry])->not->toBeEmpty();
    }
});

it('saves an individual\'s type of work, their own words for "Other", and how often they hire', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->patchJson('/api/v1/employer/profile', [
            'hiring_as' => 'individual',
            'industry' => 'Other',
            'industry_other' => '  Pest control ',
            'hiring_frequency' => 'occasional',
        ])
        ->assertOk()
        ->assertJsonPath('data.industry', 'Other')
        ->assertJsonPath('data.industry_other', 'Pest control')
        ->assertJsonPath('data.hiring_frequency', 'occasional')
        ->assertJsonPath('data.hiring_frequency_label', 'Occasional');

    // Step 4: picked skills plus their own, without blanks or repeats.
    $this->actingAs($this->employer, 'sanctum')
        ->patchJson('/api/v1/employer/profile', ['hiring_categories' => ['Plumber', ' plumber ', 'Water tank cleaning', '']])
        ->assertOk()
        ->assertJsonPath('data.hiring_categories', ['Plumber', 'Water tank cleaning']);

    // A listed type of work leaves no "Other" words behind.
    $this->actingAs($this->employer, 'sanctum')
        ->patchJson('/api/v1/employer/profile', ['industry' => 'Home Repair & Maintenance'])
        ->assertOk()
        ->assertJsonPath('data.industry_other', null);
});

it('refuses a hiring frequency that is not on the list', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->patchJson('/api/v1/employer/profile', ['hiring_frequency' => 'weekly'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('hiring_frequency');
});

it('finishes an individual\'s set-up without a business name or hiring frequency (older app builds)', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->patchJson('/api/v1/employer/profile', [
            'finish' => true,
            'name' => 'Sunita',
            'hiring_as' => 'individual',
            'industry' => 'Household & Domestic Help',
            'hiring_categories' => ['Cook'],
            'city' => 'Delhi',
            'state' => 'Delhi',
        ])
        ->assertOk();
});

it('counts an individual\'s profile complete without a business name or GSTIN', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->patchJson('/api/v1/employer/profile', [
            'hiring_as' => 'individual', 'industry' => 'Household & Domestic Help', 'hiring_categories' => ['Cook'],
            'phone' => '9876543210', 'about' => 'Need a cook for my family.', 'address' => 'B-12, Lajpat Nagar',
            'city' => 'Delhi', 'state' => 'Delhi', 'latitude' => 28.57, 'longitude' => 77.24,
        ])
        ->assertOk()
        ->assertJsonPath('data.completion', 100);
});

it('asks an individual for Aadhaar and a residence proof, not a PAN', function () {
    $this->getJson('/api/v1/reference')
        ->assertJsonPath('verification.business_types.0.key', 'individual')
        ->assertJsonPath('verification.business_types.0.documents', ['aadhaar', 'address_proof']);

    $response = $this->actingAs($this->employer, 'sanctum')
        ->post('/api/v1/employer/kyc', suIndividualKyc(), ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('kyc.status', 'pending')
        ->assertJsonPath('kyc.documents.1.type', 'address_proof')
        ->assertJsonPath('kyc.documents.1.proof_type', 'rent_agreement')
        ->assertJsonPath('kyc.documents.1.proof_type_label', 'Rent agreement')
        ->assertJsonPath('kyc.documents.1.has_file', true);

    expect($response->json('kyc.documents'))->toHaveCount(2);

    $kyc = KycDocument::first();
    expect($kyc->address_proof_type)->toBe('rent_agreement')
        ->and($kyc->pan_number)->toBeNull()
        ->and($kyc->auto_verified)->toBeFalse();
    Storage::disk('private')->assertExists($kyc->address_proof_doc_path);
});

it('needs the kind of residence proof and its file', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->post('/api/v1/employer/kyc', suIndividualKyc(['address_proof_type' => null, 'address_proof_doc' => null]), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['address_proof_type', 'address_proof_doc'])
        ->assertJsonMissingValidationErrors(['pan_number', 'pan_doc']);

    $this->actingAs($this->employer, 'sanctum')
        ->post('/api/v1/employer/kyc', suIndividualKyc(['address_proof_type' => 'selfie']), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('address_proof_type');
});

it('takes PAN as the ID in place of a missing Aadhaar', function () {
    $this->getJson('/api/v1/reference')->assertJsonFragment(['key' => 'pan', 'label' => 'PAN card']);

    $this->actingAs($this->employer, 'sanctum')
        ->post('/api/v1/employer/kyc', suIndividualKyc([
            'aadhaar_number' => null, 'aadhaar_doc' => null,
            'aadhaar_missing' => '1', 'aadhaar_alt_type' => 'pan', 'aadhaar_alt_number' => 'ABCDE1234F',
            'aadhaar_alt_doc' => UploadedFile::fake()->image('pan.jpg'),
        ]), ['Accept' => 'application/json'])
        ->assertCreated();

    expect(KycDocument::first()->missing_documents['aadhaar']['alt_type'])->toBe('pan');
});

it('shows the admin the kind of residence proof and its file, and keeps it on a resubmission', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin->value]);
    $this->actingAs($this->employer, 'sanctum')->post('/api/v1/employer/kyc', suIndividualKyc(), ['Accept' => 'application/json'])->assertCreated();
    $kyc = KycDocument::first();

    $this->actingAs($admin)->get('/admin/kyc')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('documents.data.0.documents.1.type', 'address_proof')
            ->where('documents.data.0.documents.1.proof_type_label', 'Rent agreement'));
    $this->actingAs($admin)->get("/admin/kyc/{$kyc->id}/document/address_proof")->assertOk();
    $this->actingAs($admin)->get("/admin/kyc/{$kyc->id}/document/pan")->assertNotFound();

    // Sent again with another kind and no new file: the file on record stays.
    $path = $kyc->address_proof_doc_path;
    $this->actingAs($this->employer, 'sanctum')
        ->post('/api/v1/employer/kyc', suIndividualKyc(['address_proof_type' => 'electricity_bill', 'address_proof_doc' => null, 'aadhaar_doc' => null]), ['Accept' => 'application/json'])
        ->assertCreated();

    expect($kyc->fresh()->address_proof_type)->toBe('electricity_bill')
        ->and($kyc->fresh()->address_proof_doc_path)->toBe($path)
        ->and($kyc->fresh()->status)->toBe(KycStatus::Pending);
});

it('drops the residence proof and its file when the employer becomes a proprietor', function () {
    $this->actingAs($this->employer, 'sanctum')->post('/api/v1/employer/kyc', suIndividualKyc(), ['Accept' => 'application/json'])->assertCreated();
    $path = KycDocument::first()->address_proof_doc_path;

    $this->actingAs($this->employer, 'sanctum')->post('/api/v1/employer/kyc', [
        'business_type' => 'proprietorship',
        'legal_name' => 'Sunita Verma',
        'registered_address' => 'B-12, Lajpat Nagar, Delhi',
        'aadhaar_number' => '123456789012',
        'pan_number' => 'ABCDE1234F',
        'pan_doc' => UploadedFile::fake()->image('pan.jpg'),
        'gstin' => '07ABCDE1234F1Z2',
        'gst_doc' => UploadedFile::fake()->image('gst.jpg'),
    ], ['Accept' => 'application/json'])->assertCreated();

    $kyc = KycDocument::first();
    expect($kyc->address_proof_type)->toBeNull()->and($kyc->address_proof_doc_path)->toBeNull();
    Storage::disk('private')->assertMissing($path);
});
