<?php

use App\Enums\KycStatus;
use App\Enums\UserRole;
use App\Models\KycDocument;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\KycReviewedNotification;
use App\Support\KycRequirements;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('private');

    $this->worker = User::factory()->create(['role' => UserRole::Worker->value]);
    $this->employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $this->employer->employerProfile()->create(['company_name' => 'Sri Sai Interiors']);
    giveJobPlan($this->employer);
});

function photo(string $name = 'doc.jpg'): UploadedFile
{
    return UploadedFile::fake()->image($name);
}

function liveJob(): array
{
    return [
        'title' => 'Carpenter needed',
        'description' => 'Modular kitchen work',
        'vacancies' => 1,
        'contact_mode' => 'apply',
        'requires_worker_fee' => false,
        'status' => 'active',
    ];
}

it('takes a worker Aadhaar alone, no PAN', function () {
    $this->actingAs($this->worker, 'sanctum')
        ->post('/api/v1/kyc', [
            'aadhaar_number' => '2341 2341 2346',
            'aadhaar_doc' => photo(),
            // Not asked of a karigar any more: ignored.
            'pan_number' => 'abcde1234f',
            'pan_doc' => photo(),
        ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('kyc.status', 'pending')
        ->assertJsonCount(1, 'kyc.documents')
        ->assertJsonPath('kyc.documents.0.type', 'aadhaar')
        ->assertJsonPath('kyc.documents.0.number', 'XXXX XXXX 2346')
        ->assertJsonPath('kyc.has_missing_documents', false);

    expect($this->worker->fresh()->kyc->pan_number)->toBeNull();

    $this->actingAs($this->worker, 'sanctum')->getJson('/api/v1/kyc')
        ->assertJsonPath('required_documents', ['aadhaar']);
    $this->getJson('/api/v1/reference')->assertJsonPath('verification.worker_documents', ['aadhaar']);
});

it('lets a worker without Aadhaar send an alternate ID instead, no reason asked', function () {
    $this->actingAs($this->worker, 'sanctum')
        ->post('/api/v1/kyc', [
            'aadhaar_missing' => '1',
            'aadhaar_alt_type' => 'voter_id',
            'aadhaar_alt_number' => 'XYZ1234567',
            'aadhaar_alt_doc' => photo(),
        ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('kyc.has_missing_documents', true)
        ->assertJsonPath('kyc.documents.0.missing', true)
        ->assertJsonPath('kyc.documents.0.alternate.label', 'Voter ID')
        ->assertJsonPath('kyc.documents.0.alternate.number', 'XXXXXX4567');

    $kyc = $this->worker->fresh()->kyc;
    expect($kyc->aadhaar_number)->toBeNull()
        ->and($kyc->missing_documents['aadhaar']['reason'])->toBeNull();
    Storage::disk('private')->assertExists($kyc->missing_documents['aadhaar']['doc_path']);
});

it('needs the alternate details when a document is marked missing', function () {
    $this->actingAs($this->worker, 'sanctum')
        ->postJson('/api/v1/kyc', [
            'aadhaar_missing' => true,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['aadhaar_alt_type', 'aadhaar_alt_doc'])
        // A karigar's alternate number stays optional, and no reason is asked.
        ->assertJsonMissingValidationErrors(['aadhaar_reason', 'aadhaar_alt_number', 'aadhaar_number', 'pan_number', 'pan_doc']);
});

it('needs a worker Aadhaar number, but not its photo', function () {
    $this->actingAs($this->worker, 'sanctum')
        ->postJson('/api/v1/kyc', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['aadhaar_number'])
        // A document's own photo is optional; the number is what gets checked.
        ->assertJsonMissingValidationErrors(['aadhaar_doc', 'pan_number']);
});

it('asks a company for its PAN and GST and saves the business details', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->post('/api/v1/employer/kyc', [
            'business_type' => 'private_limited',
            'legal_name' => 'Sri Sai Interiors Pvt Ltd',
            'registered_address' => '12 MG Road, Bengaluru 560001',
            'pan_number' => 'AAFCS1234K',
            'pan_doc' => photo(),
            'gstin' => '29AAFCS1234K1Z8',
            'gst_doc' => photo(),
        ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('required_documents', ['pan', 'gst'])
        ->assertJsonPath('business.legal_name', 'Sri Sai Interiors Pvt Ltd')
        ->assertJsonPath('gstin', '29AAFCS1234K1Z8')
        ->assertJsonPath('verification.status', 'pending');

    $kyc = $this->employer->fresh()->kyc;
    expect($kyc->business_type)->toBe('private_limited')
        ->and($kyc->aadhaar_number)->toBeNull()
        ->and($kyc->gst_doc_path)->not->toBeNull();
});

it('asks a proprietor for Aadhaar too, and lets GST be swapped for Udyam', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->post('/api/v1/employer/kyc', [
            'business_type' => 'proprietorship',
            'legal_name' => 'Ramesh Furniture Works',
            'registered_address' => 'Jodhpur, Rajasthan',
            'aadhaar_number' => '234123412346',
            'aadhaar_doc' => photo(),
            'pan_number' => 'ABCPR1234K',
            'pan_doc' => photo(),
            'gst_missing' => '1',
            'gst_alt_type' => 'udyam',
            'gst_alt_number' => 'UDYAM-RJ-17-0012345',
            'gst_alt_doc' => photo(),
        ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('required_documents', ['aadhaar', 'pan', 'gst'])
        ->assertJsonPath('gstin', null)
        ->assertJsonPath('kyc.documents.2.alternate.label', 'Udyam registration');
});

it('needs an employer to send a photo of every document and the number of an alternate ID', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->postJson('/api/v1/employer/kyc', [
            'business_type' => 'proprietorship',
            'legal_name' => 'Ramesh Furniture Works',
            'registered_address' => 'Jodhpur, Rajasthan',
            'aadhaar_number' => '234123412346',
            'pan_number' => 'ABCPR1234K',
            'gst_missing' => true,
            'gst_alt_type' => 'udyam',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['aadhaar_doc', 'pan_doc', 'gst_alt_number', 'gst_alt_doc'])
        ->assertJsonMissingValidationErrors(['gst_reason'])
        ->assertJsonPath('errors.pan_doc.0', 'Upload a photo or PDF of this document.');

    $this->getJson('/api/v1/reference')
        ->assertJsonPath('verification.photo_required', ['employer' => true, 'worker' => false])
        ->assertJsonPath('verification.alternate_number_required', ['employer' => true, 'worker' => false]);
});

it('does not ask an employer to upload a photo again that is already on file', function () {
    Storage::disk('private')->put('kyc/pan.jpg', 'pan');
    Storage::disk('private')->put('kyc/gst.jpg', 'gst');
    $this->employer->kyc()->create([
        'business_type' => 'private_limited',
        'pan_number' => 'AAFCS1234K',
        'pan_doc_path' => 'kyc/pan.jpg',
        'gst_doc_path' => 'kyc/gst.jpg',
        'status' => KycStatus::Rejected,
    ]);

    $this->actingAs($this->employer, 'sanctum')
        ->postJson('/api/v1/employer/kyc', [
            'business_type' => 'private_limited',
            'legal_name' => 'Sri Sai Interiors Pvt Ltd',
            'registered_address' => '12 MG Road, Bengaluru 560001',
            'pan_number' => 'AAFCS1234K',
            'gstin' => '29AAFCS1234K1Z8',
        ])
        ->assertCreated();

    expect($this->employer->fresh()->kyc->pan_doc_path)->toBe('kyc/pan.jpg');
});

it('takes a business without a GST, and leaves it to an admin', function (array $gst) {
    $this->actingAs($this->employer, 'sanctum')
        ->post('/api/v1/employer/kyc', [
            'business_type' => 'private_limited',
            'legal_name' => 'Sri Sai Interiors Pvt Ltd',
            'registered_address' => '14 MG Road, Bengaluru',
            'pan_number' => 'AAFCS1234K',
            'pan_doc' => photo(),
            ...$gst,
        ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('optional_documents', ['gst'])
        ->assertJsonPath('kyc.status', 'pending')
        ->assertJsonPath('kyc.has_missing_documents', false)
        ->assertJsonPath('kyc.documents.1.type', 'gst')
        ->assertJsonPath('kyc.documents.1.not_given', true)
        ->assertJsonPath('gstin', null);
})->with([
    'left empty' => [[]],
    'empty strings' => [['gstin' => '', 'gst_missing' => '0']],
    'marked "I don\'t have this"' => [['gst_missing' => '1']],
]);

it('still checks a GST that is given, and still needs the PAN', function () {
    $send = fn (array $data) => $this->actingAs($this->employer, 'sanctum')->post('/api/v1/employer/kyc', [
        'business_type' => 'llp',
        'legal_name' => 'Sri Sai Interiors LLP',
        'registered_address' => '14 MG Road, Bengaluru',
        ...$data,
    ], ['Accept' => 'application/json']);

    $send(['gstin' => '29AAFCS1234K1Z8'])->assertJsonValidationErrors(['pan_number', 'pan_doc', 'gst_doc']);
    $send(['gst_doc' => photo()])->assertJsonValidationErrors(['gstin']);
    $send(['gstin' => '29AAFCS1234K1Z5'])->assertJsonValidationErrors(['gstin']);
    $send(['gst_missing' => '1', 'gst_alt_type' => 'udyam'])->assertJsonValidationErrors(['gst_alt_number', 'gst_alt_doc']);
});

it('keeps the GST on file when it is not typed again, and drops it only on "I don\'t have a GST"', function () {
    Storage::disk('private')->put('kyc/pan.jpg', 'pan');
    Storage::disk('private')->put('kyc/gst.jpg', 'gst');
    $this->employer->employerProfile()->firstOrCreate([])->update(['gstin' => '29AAFCS1234K1Z8']);
    $this->employer->kyc()->create([
        'business_type' => 'llp', 'pan_number' => 'AAFCS1234K', 'pan_doc_path' => 'kyc/pan.jpg',
        'gst_doc_path' => 'kyc/gst.jpg', 'status' => KycStatus::Rejected,
    ]);
    $send = fn (array $gst) => $this->actingAs($this->employer)->post('/kyc', [
        'business_type' => 'llp', 'legal_name' => 'Sri Sai Interiors LLP', 'registered_address' => 'Bengaluru',
        'pan_number' => 'AAFCS1234K', ...$gst,
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->employer)->get('/kyc')
        ->assertInertia(fn ($page) => $page->where('business.gstin', '29AAFCS1234K1Z8')->where('business.pan_number', null));

    $send(['gstin' => '', 'gst_missing' => '0']);
    expect($this->employer->employerProfile()->first()->gstin)->toBe('29AAFCS1234K1Z8')
        ->and($this->employer->kyc()->first()->gst_doc_path)->toBe('kyc/gst.jpg');
    Storage::disk('private')->assertExists('kyc/gst.jpg');

    $send(['gstin' => '29AAFCS1234K1Z8', 'gst_missing' => '1']);
    expect($this->employer->employerProfile()->first()->gstin)->toBeNull()
        ->and($this->employer->kyc()->first()->gst_doc_path)->toBeNull();
});

it('fills in the PAN from the GST number when only that was typed at sign-up', function () {
    $this->employer->employerProfile()->firstOrCreate([])->update(['gstin' => '29AAFCS1234K1Z8', 'pan_number' => null]);

    $this->actingAs($this->employer)->get('/kyc')
        ->assertInertia(fn ($page) => $page->where('business.gstin', '29AAFCS1234K1Z8')->where('business.pan_number', 'AAFCS1234K'));
});

it('rejects a GSTIN that does not carry the PAN given', function () {
    $this->actingAs($this->employer, 'sanctum')
        ->post('/api/v1/employer/kyc', [
            'business_type' => 'partnership',
            'legal_name' => 'Sharma & Sons',
            'registered_address' => 'Delhi',
            'pan_number' => 'AAFFS1234K',
            'pan_doc' => photo(),
            // A real-looking GSTIN, only someone else's.
            'gstin' => '07AAFFX9999K1ZZ',
            'gst_doc' => photo(),
        ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['gstin' => 'This GSTIN does not belong to the PAN given above.']);
});

it('keeps an unverified employer from putting a job live, but saves drafts', function () {
    Setting::set('employer_verification_required', '1');

    $this->actingAs($this->employer, 'sanctum')
        ->postJson('/api/v1/employer/jobs', liveJob())
        ->assertUnprocessable()
        ->assertJsonPath('code', 'verification_required');

    $this->actingAs($this->employer, 'sanctum')
        ->postJson('/api/v1/employer/jobs', ['status' => 'draft'] + liveJob())
        ->assertCreated();

    $this->actingAs($this->employer, 'sanctum')
        ->getJson('/api/v1/employer/dashboard')
        ->assertJsonPath('verification.can_post_jobs', false)
        ->assertJsonPath('verification.status', 'not_submitted');
});

it('keeps the job of an unverified employer on the website as a draft', function () {
    Setting::set('employer_verification_required', '1');

    $this->actingAs($this->employer)->post('/employer/jobs', liveJob())
        ->assertSessionHas('toast', fn ($t) => str_contains($t['message'], 'saved in My Jobs'));

    $job = $this->employer->jobListings()->sole();
    expect($job->isDraft())->toBeTrue()
        ->and($job->title)->toBe(liveJob()['title'])
        ->and($job->published_at)->toBeNull();

    // Verified since: the same draft goes live, no second job.
    $this->employer->kyc()->create(['pan_number' => 'AAFCS1234K', 'status' => KycStatus::Verified]);
    $this->actingAs($this->employer->fresh())->patch("/employer/jobs/{$job->id}", liveJob())->assertRedirect('/employer/jobs');
    expect($this->employer->jobListings()->sole()->published_at)->not->toBeNull();
});

it('lets a verified employer post', function () {
    Setting::set('employer_verification_required', '1');
    $this->employer->kyc()->create(['pan_number' => 'AAFCS1234K', 'status' => KycStatus::Verified]);

    $this->actingAs($this->employer, 'sanctum')
        ->postJson('/api/v1/employer/jobs', liveJob())
        ->assertCreated();
});

it('lets anyone post while the admin has the rule off', function () {
    Setting::set('employer_verification_required', '0');

    $this->actingAs($this->employer, 'sanctum')
        ->postJson('/api/v1/employer/jobs', liveJob())
        ->assertCreated();
});

it('shows the admin full PAN and the alternate document, and tells the user the outcome', function () {
    Notification::fake();
    $admin = superAdmin();

    // A proprietor: their own Aadhaar (here an alternate), PAN and the shop's GST.
    $this->actingAs($this->employer, 'sanctum')->post('/api/v1/employer/kyc', [
        'business_type' => 'proprietorship',
        'legal_name' => 'Suresh Sharma',
        'registered_address' => 'Jaipur, Rajasthan',
        'aadhaar_missing' => '1',
        'aadhaar_alt_type' => 'ration_card',
        'aadhaar_alt_number' => 'RJ-0123456789',
        'aadhaar_alt_doc' => photo(),
        'pan_number' => 'ABCDE1234F',
        'pan_doc' => photo(),
        'gstin' => '08ABCDE1234F1Z0',
        'gst_doc' => photo(),
    ], ['Accept' => 'application/json'])->assertCreated();

    $kyc = KycDocument::first();

    $this->actingAs($admin)->get('/admin/kyc?missing=1')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/Kyc')
            ->where('missingPending', 1)
            ->where('documents.data.0.documents.0.alternate.label', 'Ration card')
            ->where('documents.data.0.documents.1.number', 'ABCDE1234F'));

    $this->actingAs($admin)->get("/admin/kyc/{$kyc->id}/document/alt-aadhaar")->assertOk();
    // Not asked of a proprietor, so nothing to show.
    $this->actingAs($admin)->get("/admin/kyc/{$kyc->id}/document/address_proof")->assertNotFound();

    $this->actingAs($admin)->post("/admin/kyc/{$kyc->id}/approve")->assertRedirect();

    expect($kyc->fresh()->status)->toBe(KycStatus::Verified);
    Notification::assertSentTo($this->employer, KycReviewedNotification::class);
});

it('lets the admin approve a karigar who sent an alternate ID for Aadhaar', function () {
    Notification::fake();
    $admin = superAdmin();

    $this->actingAs($this->worker, 'sanctum')->post('/api/v1/kyc', [
        'aadhaar_missing' => '1',
        'aadhaar_alt_type' => 'ration_card',
        'aadhaar_alt_doc' => photo(),
    ], ['Accept' => 'application/json'])->assertCreated();

    $kyc = KycDocument::first();

    $this->actingAs($admin)->get('/admin/kyc?missing=1')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('documents.data.0.documents.0.alternate.label', 'Ration card')
            ->has('documents.data.0.documents', 1));

    $this->actingAs($admin)->post("/admin/kyc/{$kyc->id}/approve")->assertRedirect();

    expect($kyc->fresh()->status)->toBe(KycStatus::Verified);
    Notification::assertSentTo($this->worker, KycReviewedNotification::class);
});

it('drops files a resubmission no longer needs', function () {
    // A karigar who sent a PAN back when it was asked for.
    Storage::disk('private')->put('kyc/old-pan.jpg', 'pan');
    $this->worker->kyc()->create([
        'aadhaar_number' => '234123412346',
        'pan_number' => 'ABCDE1234F',
        'pan_doc_path' => 'kyc/old-pan.jpg',
        'status' => KycStatus::Rejected,
    ]);

    $this->actingAs($this->worker, 'sanctum')->post('/api/v1/kyc', [
        'aadhaar_number' => '234123412346',
        'aadhaar_doc' => photo(),
    ], ['Accept' => 'application/json'])->assertCreated();

    Storage::disk('private')->assertMissing('kyc/old-pan.jpg');
    $kyc = $this->worker->fresh()->kyc;
    expect($kyc->pan_number)->toBeNull()
        ->and($kyc->pan_doc_path)->toBeNull()
        ->and($kyc->aadhaar_doc_path)->not->toBeNull();
});

/** 27 Dec 2026: 13 of 21 karigars had sent a number and no photo, and any 12 digits were taken. */
it('refuses an Aadhaar number that cannot be real, in the karigar\'s language', function (string $number, string $locale, string $message) {
    $this->worker->update(['locale' => $locale]);

    $this->actingAs($this->worker, 'sanctum')->postJson('/api/v1/kyc', ['aadhaar_number' => $number])
        ->assertUnprocessable()
        ->assertJsonPath('errors.aadhaar_number.0', $message);

    expect($this->worker->fresh()->kyc)->toBeNull();
})->with([
    'wrong check digit' => ['234123412345', 'en', 'This Aadhaar number is not correct. Check the 12 digits on your card.'],
    'made up' => ['1234 5678 9012', 'hinglish', 'Yeh Aadhaar number sahi nahi hai. Card ke 12 digit dekhkar dobara likhein.'],
    'all zeros' => ['000000000000', 'hi', 'यह आधार नंबर सही नहीं है। अपने कार्ड के 12 अंक देखकर दोबारा लिखें।'],
    'too short' => ['23412341', 'en', 'Aadhaar must be exactly 12 digits.'],
]);

it('asks a karigar for the Aadhaar photo only when the admin says so', function () {
    $send = fn (array $extra = []) => $this->actingAs($this->worker, 'sanctum')
        ->post('/api/v1/kyc', ['aadhaar_number' => '234123412346', ...$extra], ['Accept' => 'application/json']);

    $this->getJson('/api/v1/reference')->assertJsonPath('verification.photo_required.worker', false);
    $send()->assertCreated();
    $this->worker->fresh()->kyc->update(['status' => KycStatus::Rejected]);

    Setting::set(KycRequirements::WORKER_PHOTO_KEY, '1');

    $this->getJson('/api/v1/reference')
        ->assertJsonPath('verification.photo_required.worker', true)
        ->assertJsonPath('verification.alternate_number_required.worker', false);
    $send()->assertUnprocessable()->assertJsonPath('errors.aadhaar_doc.0', 'Upload a photo of your Aadhaar card.');
    $send(['aadhaar_doc' => photo()])->assertCreated();

    // The photo on file is enough when it is sent again.
    $this->worker->fresh()->kyc->update(['status' => KycStatus::Rejected]);
    $send()->assertCreated();
});

it('lets an admin switch the karigar photo rule', function () {
    $admin = superAdmin();
    $form = [
        'first_post_free_enabled' => true, 'kyc_verification_enabled' => true, 'ai_auto_shortlist_enabled' => false,
        'ai_auto_shortlist_threshold' => 80, 'ai_auto_reject_enabled' => false, 'ai_auto_reject_below' => 20, 'ai_screening_call_enabled' => false,
    ];

    $this->actingAs($admin)->patch('/admin/settings', [...$form, 'worker_kyc_photo_required' => true])->assertSessionHasNoErrors();
    expect(KycRequirements::photoRequired('worker'))->toBeTrue();

    $this->actingAs($admin)->get('/admin/settings')
        ->assertInertia(fn ($page) => $page->where('settings.worker_kyc_photo_required', true));

    // A form without the field leaves the rule as it was.
    $this->actingAs($admin)->patch('/admin/settings', $form)->assertSessionHasNoErrors();
    expect(KycRequirements::photoRequired('worker'))->toBeTrue();
});

it('takes the missing photo alone, for a number already sent', function () {
    $photo = fn () => $this->actingAs($this->worker, 'sanctum')
        ->post('/api/v1/kyc', ['aadhaar_doc' => photo()], ['Accept' => 'application/json']);

    // Nothing on file yet: the number is needed.
    $photo()->assertUnprocessable()->assertJsonValidationErrors('aadhaar_number');

    $this->postJson('/api/v1/kyc', ['aadhaar_number' => '234123412346'])
        ->assertCreated()->assertJsonPath('kyc.documents.0.has_file', false);

    $photo()->assertCreated()
        ->assertJsonPath('kyc.status', 'pending')
        ->assertJsonPath('kyc.documents.0.has_file', true)
        ->assertJsonPath('kyc.documents.0.number', 'XXXX XXXX 2346');

    expect($this->worker->fresh()->kyc->aadhaar_number)->toBe('234123412346');
});

it('stops saying the team will check once an admin has decided', function () {
    $employer = User::factory()->create(['role' => UserRole::Employer]);
    $employer->employerProfile()->create(['company_name' => 'Rare Threads', 'business_type' => 'proprietorship']);
    $error = ['status' => 'error', 'method' => 'registry', 'message' => 'Our team will check this number.'];
    $kyc = $employer->kyc()->create([
        'status' => KycStatus::Pending, 'business_type' => 'proprietorship', 'pan_number' => 'ABCDE1234F',
        'checks' => ['pan' => $error],
    ]);
    $check = fn (bool $forAdmin = false) => collect($kyc->fresh()->documentsSummary(null, $forAdmin))->firstWhere('type', 'pan')['check'];

    expect($check()['message'])->toBe('Our team will check this number.');

    foreach ([KycStatus::Verified, KycStatus::Rejected] as $decided) {
        $kyc->update(['status' => $decided]);
        expect($check())->toBeNull()->and($check(true)['message'])->toBe('Our team will check this number.');
    }

    // What a lookup did confirm stays.
    $kyc->update(['checks' => ['pan' => ['status' => 'passed', 'method' => 'registry']]]);
    expect($check()['verified'])->toBeTrue();
});
