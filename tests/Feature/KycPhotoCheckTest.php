<?php

use App\Enums\KycStatus;
use App\Enums\UserRole;
use App\Jobs\CheckKycPhoto;
use App\Models\KycDocument;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\KycReviewedNotification;
use App\Services\Kyc\AadhaarPhotoApproval;
use App\Services\Kyc\DocumentPhotoCheck;
use App\Services\Kyc\DocumentReader;
use App\Services\Kyc\LockedDocumentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(fn () => Notification::fake());

/** A waiting employer submission with a PAN and a GST photo, both still in the queue. */
function waitingKyc(): KycDocument
{
    $employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $employer->employerProfile()->create(['company_name' => 'Test Traders', 'legal_name' => 'Test Traders', 'gstin' => '22ABCDE1234F1ZA']);
    $queued = fn (string $path) => ['file' => hash('sha256', $path), 'result' => 'queued'];

    return $employer->kyc()->create([
        'status' => KycStatus::Pending, 'business_type' => 'private_limited', 'pan_number' => 'ABCPE1234F',
        'pan_doc_path' => 'kyc/pan.jpg', 'gst_doc_path' => 'kyc/gst.jpg',
        'photo_checks' => ['pan' => $queued('kyc/pan.jpg'), 'gst' => $queued('kyc/gst.jpg')],
    ]);
}

function readPhoto(KycDocument $kyc, string $key, string|Throwable $text): void
{
    $reader = Mockery::mock(DocumentReader::class);
    $reader->shouldReceive('read')->andReturnUsing(function ($disk, $path, callable $enough) use ($text) {
        if ($text instanceof Throwable) {
            throw $text;
        }
        $enough($text);

        return $text;
    });

    (new CheckKycPhoto($kyc->id, $key, $kyc->photo_checks[$key]['file']))->handle($reader);
}

it('tells the right document from another number, another document and no document', function (string $document, string $text, ?string $number, string $result) {
    expect(DocumentPhotoCheck::judge($document, $text, $number))->toBe($result);
})->with([
    'right pan' => ['pan', "INCOME TAX DEPARTMENT\nABCPE1234F", 'ABCPE1234F', 'ok'],
    'one letter misread' => ['pan', "INCOME TAX DEPARTMENT\nABCPE1Z34F", 'ABCPE1234F', 'ok'],
    'number not readable' => ['pan', 'INCOME TAX DEPARTMENT Permanent Account', 'ABCPE1234F', 'number_unread'],
    'badly misread, not called wrong' => ['pan', "INCOME TAX\nABCPE1789F", 'ABCPE1234F', 'number_unread'],
    'another pan' => ['pan', "INCOME TAX DEPARTMENT\nZZQPK9876L", 'ABCPE1234F', 'wrong_number'],
    'aadhaar sent as pan' => ['pan', "Government of India\nMera Aadhaar", 'ABCPE1234F', 'wrong_document'],
    'a chat' => ['pan', 'Good morning, are you coming today? Yes, reaching by ten', 'ABCPE1234F', 'unreadable'],
    'aadhaar' => ['aadhaar', '2341 2341 2346', '234123412346', 'ok'],
    'another aadhaar' => ['aadhaar', 'Aadhaar 9999 4105 7058', '234123412346', 'wrong_number'],
    'last four digits' => ['aadhaar', 'Mera Aadhaar 2341 2341 2346', '2346', 'ok'],
    'last four digits on something else' => ['aadhaar', 'Bill no 2346', '2346', 'unreadable'],
    'gst certificate' => ['gst', 'Registration Certificate 22ABCDE1234F1ZA', '22ABCDE1234F1ZA', 'ok'],
    'a bill has no number to compare' => ['electricity_bill', str_repeat('Units consumed ', 5), null, 'number_unread'],
    'an empty photo as a bill' => ['electricity_bill', ' . ', null, 'unreadable'],
]);

it('only shows the admin what it found while sending back is off', function () {
    $kyc = waitingKyc();
    readPhoto($kyc, 'pan', 'a photo of a dog');
    readPhoto($kyc, 'gst', 'Registration Certificate 22ABCDE1234F1ZA');

    expect($kyc->refresh()->status)->toBe(KycStatus::Pending)
        ->and($kyc->photoResult('pan'))->toBe('unreadable')
        ->and($kyc->photoResult('gst'))->toBe('ok');
    Notification::assertNothingSent();

    $this->actingAs(superAdmin())->get('/admin/kyc')->assertInertia(fn ($page) => $page
        ->where('documents.data.0.documents.0.photo_check', 'unreadable')
        ->where('documents.data.0.documents.1.photo_check', 'ok'));

    // The employer's own answer says nothing about it.
    expect(json_encode($kyc->documentsSummary('22ABCDE1234F1ZA')))->not->toContain('photo_check');
});

it('sends a wrong photo back once every photo is read, when that is on', function () {
    Setting::set(CheckKycPhoto::SEND_BACK_KEY, '1');
    $kyc = waitingKyc();

    readPhoto($kyc, 'pan', "Government of India\nMera Aadhaar");
    expect($kyc->refresh()->status)->toBe(KycStatus::Pending);

    readPhoto($kyc, 'gst', new LockedDocumentException('locked'));
    expect($kyc->refresh()->status)->toBe(KycStatus::Rejected)
        ->and($kyc->remarks)->toContain('PAN card is another document')->toContain('GST certificate PDF is locked');
    Notification::assertSentToTimes($kyc->user, KycReviewedNotification::class, 1);
});

it('never sends a submission back because the check itself failed', function () {
    Setting::set(CheckKycPhoto::SEND_BACK_KEY, '1');
    $kyc = waitingKyc();
    readPhoto($kyc, 'gst', 'Registration Certificate 22ABCDE1234F1ZA');
    (new CheckKycPhoto($kyc->id, 'pan', $kyc->photo_checks['pan']['file']))->failed(null);

    expect($kyc->refresh()->status)->toBe(KycStatus::Pending)->and($kyc->photoResult('pan'))->toBe('error');
});

it('leaves an approved submission and a replaced photo alone', function () {
    Setting::set(CheckKycPhoto::SEND_BACK_KEY, '1');
    $approved = waitingKyc();
    $approved->update(['status' => KycStatus::Verified]);
    readPhoto($approved, 'pan', 'dog');
    readPhoto($approved, 'gst', 'dog');
    expect($approved->refresh()->status)->toBe(KycStatus::Verified);

    $replaced = waitingKyc();
    $replaced->update(['pan_doc_path' => 'kyc/new.jpg']);
    readPhoto($replaced, 'pan', 'dog');
    expect($replaced->refresh()->photo_checks['pan']['result'])->toBe('queued')
        ->and($replaced->photoResult('pan'))->toBeNull();
});

/** A karigar waiting with the Aadhaar number 2341 2341 2346 and its photo. */
function waitingKarigar(string $name = 'Ramesh Kumar'): KycDocument
{
    $karigar = User::factory()->create(['role' => UserRole::Worker->value, 'name' => $name]);
    $karigar->workerProfile()->create(['skills' => []]);
    $path = 'kyc/'.$karigar->id.'.jpg';

    return $karigar->kyc()->create([
        'status' => KycStatus::Pending, 'aadhaar_number' => '234123412346', 'aadhaar_hash' => hash('sha256', '234123412346'),
        'aadhaar_doc_path' => $path, 'photo_checks' => ['aadhaar' => ['file' => hash('sha256', $path), 'result' => 'queued']],
    ]);
}

const CARD = "Government of India\nRamesh Kumar Sharma\nDOB: 14/08/1990\nMALE\n2341 2341 2346\nMera Aadhaar";

it('approves a karigar whose Aadhaar photo is clear, when that is on', function () {
    Setting::set(AadhaarPhotoApproval::ENABLED_KEY, '1');
    $kyc = waitingKarigar();
    readPhoto($kyc, 'aadhaar', CARD);

    expect($kyc->refresh()->status)->toBe(KycStatus::Verified)
        ->and($kyc->auto_verified)->toBeTrue()
        ->and($kyc->reviewed_by)->toBeNull()
        ->and($kyc->photoVerdict('aadhaar'))->toBe('approved')
        // A photo is not DigiLocker: the admin's badge must not say so.
        ->and($kyc->checks)->toBeNull();
    Notification::assertSentTo($kyc->user, KycReviewedNotification::class);

    $this->actingAs(superAdmin())->get('/admin/kyc?status=verified')->assertInertia(fn ($page) => $page
        ->where('documents.data.0.documents.0.photo_verdict', 'approved'));
});

it('leaves anything in doubt to an admin, with the reason', function (string $text, string $reason, string $name = 'Ramesh Kumar') {
    Setting::set(AadhaarPhotoApproval::ENABLED_KEY, '1');
    $kyc = waitingKarigar($name);
    readPhoto($kyc, 'aadhaar', $text);

    expect($kyc->refresh()->status)->toBe(KycStatus::Pending)
        ->and($kyc->photoVerdict('aadhaar'))->toBe($reason);
    Notification::assertNothingSent();
})->with([
    'one digit misread' => [str_replace('2341 2341 2346', '2341 2341 2345', CARD), 'no_number'],
    'another card' => [str_replace('2341 2341 2346', '9999 4105 7058', CARD), 'no_number'],
    'too blurred' => ['~ ~ .', 'no_number'],
    'the number written on a paper' => ["Ramesh Kumar\n2341 2341 2346", 'not_a_card'],
    'no date of birth' => [str_replace('DOB: 14/08/1990', '', CARD), 'not_a_card'],
    'another name' => [str_replace('Ramesh Kumar Sharma', 'Suresh Yadav', CARD), 'name_differs'],
    'only the father has the name' => [str_replace('Ramesh Kumar Sharma', "Suresh Yadav\nS/O: Ramesh Kumar", CARD), 'name_differs'],
    'half the name' => [str_replace('Ramesh Kumar Sharma', 'Kumar', CARD), 'name_differs'],
    'a name typed in Hindi' => [CARD, 'name_differs', 'रमेश कुमार'],
    'under 18' => [str_replace('1990', (string) (now()->year - 15), CARD), 'under_18'],
    'only a year, may be under 18' => [str_replace('DOB: 14/08/1990', 'Year of Birth: '.(now()->year - 18), CARD), 'under_18'],
]);

it('does not approve an Aadhaar that is on another account', function () {
    Setting::set(AadhaarPhotoApproval::ENABLED_KEY, '1');
    waitingKarigar();
    $kyc = waitingKarigar();
    readPhoto($kyc, 'aadhaar', CARD);

    expect($kyc->refresh()->status)->toBe(KycStatus::Pending)->and($kyc->photoVerdict('aadhaar'))->toBe('used_by_another');
});

it('approves nobody while that is off, but says who is clear', function () {
    $kyc = waitingKarigar();
    readPhoto($kyc, 'aadhaar', CARD);

    expect($kyc->refresh()->status)->toBe(KycStatus::Pending)->and($kyc->photoVerdict('aadhaar'))->toBe('clear');
    Notification::assertNothingSent();
});

it('never approves an employer, or a karigar an admin has already turned down, from a photo', function () {
    Setting::set(AadhaarPhotoApproval::ENABLED_KEY, '1');
    $kyc = waitingKarigar();
    $kyc->update(['status' => KycStatus::Rejected]);
    readPhoto($kyc, 'aadhaar', CARD);
    expect($kyc->refresh()->status)->toBe(KycStatus::Rejected);

    $home = waitingKarigar('Naina Kapoor');
    $home->user->update(['role' => UserRole::Employer->value]);
    readPhoto($home, 'aadhaar', str_replace('Ramesh Kumar Sharma', 'Naina Kapoor', CARD));
    expect($home->refresh()->status)->toBe(KycStatus::Pending)->and($home->photoVerdict('aadhaar'))->toBeNull();
});

it('reads once more for the name, and keeps the number when time runs out', function () {
    Setting::set(AadhaarPhotoApproval::ENABLED_KEY, '1');
    $kyc = waitingKarigar();
    $reader = Mockery::mock(DocumentReader::class);
    $reader->shouldReceive('read')->andReturnUsing(function ($disk, $path, callable $enough) {
        expect($enough("Mera Aadhaar\n2341 2341 2346"))->toBeFalse();
        expect($enough(CARD))->toBeTrue();

        return '';
    });
    (new CheckKycPhoto($kyc->id, 'aadhaar', $kyc->photo_checks['aadhaar']['file']))->handle($reader);
    expect($kyc->refresh()->status)->toBe(KycStatus::Verified);

    $kyc->user->forceDelete();
    $slow = waitingKarigar();
    $reader = Mockery::mock(DocumentReader::class);
    $reader->shouldReceive('read')->andReturnUsing(function ($disk, $path, callable $enough) {
        $enough("Mera Aadhaar\n2341 2341 2346");
        throw new RuntimeException('Reading the document took too long.');
    });
    (new CheckKycPhoto($slow->id, 'aadhaar', $slow->photo_checks['aadhaar']['file']))->handle($reader);
    expect($slow->refresh()->photoResult('aadhaar'))->toBe('ok')->and($slow->status)->toBe(KycStatus::Pending);
});
