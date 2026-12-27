<?php

use App\Enums\KycStatus;
use App\Enums\UserRole;
use App\Models\KycCheck;
use App\Models\User;
use App\Support\Gstin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('private');
    Http::preventStrayRequests();
    config([
        'services.digilocker.client_id' => 'DLCLIENT1',
        'services.digilocker.client_secret' => 'dl-secret',
        'services.decentro.client_id' => null,
        'services.decentro.client_secret' => null,
        'scout.driver' => 'null',
    ]);

    $this->gstin = '08AABCJ1234K1Z'.Gstin::checkCharacter('08AABCJ1234K1Z');
    $this->boss = User::factory()->create(['role' => UserRole::Employer->value]);
    $this->boss->employerProfile()->create(['company_name' => 'Jaipur Handlooms']);
});

function gstXml(string $gstin, string $status = 'Active', string $root = 'status="A"'): string
{
    return '<?xml version="1.0"?><Certificate name="GSTN Details" '.$root.'><CertificateData><GST gstin="'.$gstin.'">'
        .'<LegalName>JAIPUR HANDLOOMS PRIVATE LIMITED</LegalName><TradeName>Jaipur Handlooms</TradeName>'
        .($status !== '' ? '<GstnStatus>'.$status.'</GstnStatus>' : '').'<Address>MI Road, Jaipur</Address></GST></CertificateData></Certificate>';
}

function fakeGst(string $xml, mixed $pull = null, bool $badHmac = false): void
{
    Http::fake([
        '*/public/oauth2/2/token' => Http::response(['access_token' => 'dl-token', 'id_token' => null]),
        '*/pull/pulldocument' => $pull ?? Http::response(['uri' => 'in.gov.gstn-GSTND-X']),
        '*/files/issued' => Http::response(['items' => [
            ['doctype' => 'PANCR', 'uri' => 'in.gov.pan-PANCR-1'],
            ['doctype' => 'GSTND', 'uri' => 'in.gov.gstn-GSTND-'.test()->gstin],
        ]]),
        '*/oauth2/1/xml/*' => Http::response($xml, 200, ['hmac' => base64_encode(hash_hmac('sha256', $badHmac ? 'x' : $xml, 'dl-secret', true))]),
    ]);
}

function gstSignIn(): KycCheck
{
    $start = test()->actingAs(test()->boss, 'sanctum')->postJson('/api/v1/employer/kyc/digilocker/gst', [
        'gstin' => strtolower(test()->gstin), 'consent' => true, 'business_type' => 'private_limited',
    ])->assertCreated();
    $reference = $start->json('reference');
    test()->get("/kyc/digilocker/callback?code=CODE&state={$reference}")->assertRedirect("/kyc/digilocker/return/{$reference}");

    return KycCheck::where('reference', $reference)->sole();
}

function companyForm(array $more = []): array
{
    return ['business_type' => 'private_limited', 'legal_name' => 'Jaipur Handlooms Pvt Ltd', 'registered_address' => 'MI Road, Jaipur',
        'pan_number' => 'AABCJ1234K', 'gstin' => test()->gstin, 'pan_doc' => UploadedFile::fake()->image('pan.jpg'), ...$more];
}

it('fetches the GST record from GSTN and asks for no GST photo after it', function () {
    fakeGst(gstXml($this->gstin));
    $check = gstSignIn();

    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/pull/pulldocument') && $r->hasHeader('Authorization', 'Bearer dl-token')
        && $r['orgid'] === '005376' && $r['doctype'] === 'GSTND' && $r['consent'] === 'Y' && $r['GSTIN'] === $this->gstin);
    expect($check->status)->toBe('passed')->and($check->details)->not->toHaveKey('code_verifier');

    $this->getJson("/api/v1/employer/kyc/digilocker/{$check->reference}")
        ->assertJson(['document' => 'gst', 'status' => 'passed', 'name' => 'JAIPUR HANDLOOMS PRIVATE LIMITED', 'masked_aadhaar' => null, 'gst' => ['gstin' => $this->gstin]]);
    $this->getJson('/api/v1/employer/kyc')->assertJsonPath('digilocker_gst.verified', true)->assertJsonPath('digilocker.verified', false);

    // The company PAN is still for the team, so it waits for them.
    $this->postJson('/api/v1/employer/kyc', companyForm())->assertCreated()->assertJsonPath('kyc.status', 'pending');
    $gst = $this->boss->kyc()->first()->checks['gst'];
    expect($gst)->toMatchArray(['status' => 'passed', 'method' => 'digilocker', 'name_matches' => true]);
});

it('marks a waiting submission when its GST is verified afterwards', function () {
    $this->actingAs($this->boss, 'sanctum')->postJson('/api/v1/employer/kyc', companyForm(['gst_doc' => UploadedFile::fake()->image('g.jpg')]))->assertCreated();
    fakeGst(gstXml($this->gstin));
    gstSignIn();

    $kyc = $this->boss->kyc()->first();
    expect($kyc->checks['gst']['status'])->toBe('passed')->and($kyc->status)->toBe(KycStatus::Pending);
});

it('finds a record pulled earlier', function () {
    fakeGst(gstXml($this->gstin), Http::response(['error' => 'uri_exists', 'error_description' => 'exists'], 400));

    expect(gstSignIn()->status)->toBe('passed');
    Http::assertSent(fn ($r) => str_ends_with($r->url(), 'GSTND-'.$this->gstin));
});

it('verifies nothing it cannot be sure of', function (Closure $fake, string $status, string $message) {
    $fake($this->gstin);
    $check = gstSignIn();

    expect($check->status)->toBe($status)->and($check->message)->toContain($message);
    // The certificate photo is asked for as before.
    $this->postJson('/api/v1/employer/kyc', companyForm())->assertJsonValidationErrors('gst_doc');
})->with([
    'cancelled' => [fn ($g) => fakeGst(gstXml($g, 'Cancelled')), 'invalid', 'not active'],
    'no GST status, only the certificate\'s own' => [fn ($g) => fakeGst(gstXml($g, '')), 'error', 'Upload your GST certificate'],
    'another GSTIN' => [fn ($g) => fakeGst(gstXml('27AAAAA0000A1Z5')), 'error', 'Upload your GST certificate'],
    'tampered' => [fn ($g) => fakeGst(gstXml($g), null, true), 'error', 'could not trust'],
    'unknown number' => [fn ($g) => fakeGst('', Http::response(['error' => 'record_not_found'], 404)), 'invalid', 'not found in GST records'],
    'not allowed for our client' => [fn ($g) => fakeGst('', Http::response(['error' => 'insufficient_scope'], 403)), 'error', 'Upload your GST certificate'],
]);

it('needs a real GSTIN, consent and an employer', function () {
    $url = '/api/v1/employer/kyc/digilocker/gst';
    $this->actingAs($this->boss, 'sanctum');
    $this->postJson($url, ['gstin' => '08AABCJ1234K1Z', 'consent' => true])->assertJsonValidationErrors('gstin');
    $this->postJson($url, ['gstin' => $this->gstin])->assertJsonValidationErrors('consent');

    $worker = User::factory()->create(['role' => UserRole::Worker->value]);
    $this->actingAs($worker)->post('/kyc/digilocker/gst', ['gstin' => $this->gstin, 'consent' => true])->assertForbidden();
});

it('brings a website employer back to a filled-in form', function () {
    fakeGst(gstXml($this->gstin));
    $this->actingAs($this->boss)->post('/kyc/digilocker/gst', ['gstin' => $this->gstin, 'consent' => true, 'business_type' => 'private_limited'])->assertRedirect();
    $reference = KycCheck::sole()->reference;
    $this->get("/kyc/digilocker/callback?code=CODE&state={$reference}");
    $this->get("/kyc/digilocker/return/{$reference}")->assertRedirect('/kyc');
    $this->get('/kyc')->assertInertia(fn ($page) => $page->where('digilockerGst.verified', true)
        ->where('digilockerGst.gstin', $this->gstin)->where('digilockerGst.business_type', 'private_limited'));
});
