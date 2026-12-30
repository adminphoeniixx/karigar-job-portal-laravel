<?php

use App\Enums\KycStatus;
use App\Enums\UserRole;
use App\Models\KycCheck;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\KycReviewedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * Our own DigiLocker sign-in (MeriPehchaan via API Setu): the token endpoint
 * answers with an id_token, the e-Aadhaar endpoint with signed XML.
 *
 * @param  array<string, mixed>  $claims
 */
function fakeMeriPehchaan(array $claims = [], ?string $xml = null, bool $badHmac = false, ?array $eAadhaarError = null): void
{
    $claims += ['given_name' => 'Ramesh Kumar', 'masked_aadhaar' => 'xxxxxxx4321', 'pan_number' => 'ABCPK1234E'];
    $xml ??= '<?xml version="1.0" encoding="UTF-8"?><Certificate><CertificateData><KycRes ret="Y">'
        .'<UidData uid="xxxxxxxx4321"><Poi name="RAMESH KUMAR" dob="01-01-1990" gender="M"/>'
        .'<Poa house="12" street="MG Road" dist="Jaipur" state="Rajasthan" pc="302001"/></UidData>'
        .'</KycRes></CertificateData></Certificate>';
    $jwt = fn (array $part) => rtrim(strtr(base64_encode(json_encode($part)), '+/', '-_'), '=');

    Http::fake([
        '*/public/oauth2/2/token' => Http::response([
            'access_token' => 'dl-access-token',
            'token_type' => 'Bearer',
            'expires_in' => 3600,
            'id_token' => $jwt(['alg' => 'RS256']).'.'.$jwt($claims).'.signature',
        ]),
        '*/public/oauth2/3/xml/eaadhaar' => $eAadhaarError !== null
            ? Http::response($eAadhaarError, 404)
            : Http::response($xml, 200, [
                'Content-Type' => 'application/xml',
                'hmac' => base64_encode(hash_hmac('sha256', $badHmac ? 'tampered' : $xml, 'dl-secret', true)),
            ]),
    ]);
}

beforeEach(function () {
    Storage::fake('private');
    config([
        'services.digilocker.client_id' => 'DLCLIENT1',
        'services.digilocker.client_secret' => 'dl-secret',
        'services.digilocker.redirect_uri' => 'https://superkarigar.com/kyc/digilocker/callback',
        // Decentro gone: DigiLocker alone.
        'services.decentro.client_id' => null,
        'services.decentro.client_secret' => null,
        'scout.driver' => 'null',
    ]);

    $this->worker = User::factory()->create(['role' => UserRole::Worker->value, 'name' => 'Ramesh']);
});

function startSignIn(User $user): array
{
    $route = $user->isEmployer() ? '/api/v1/employer/kyc/digilocker' : '/api/v1/kyc/digilocker';
    $start = test()->actingAs($user, 'sanctum')->postJson($route)->assertCreated();
    parse_str((string) parse_url($start->json('authorization_url'), PHP_URL_QUERY), $query);

    return [$start->json('reference'), $start->json('authorization_url'), $query];
}

it('sends the karigar to DigiLocker with our client, callback and a PKCE challenge', function () {
    [$reference, $url, $query] = startSignIn($this->worker);

    expect($url)->toStartWith('https://digilocker.meripehchaan.gov.in/public/oauth2/1/authorize?')
        ->and($query)->toMatchArray([
            'response_type' => 'code',
            'client_id' => 'DLCLIENT1',
            'redirect_uri' => 'https://superkarigar.com/kyc/digilocker/callback',
            'state' => $reference,
            'code_challenge_method' => 'S256',
            'scope' => 'openid',
        ])
        ->and($query['code_challenge'])->toMatch('/^[A-Za-z0-9_-]{43}$/');

    Http::assertNothingSent();
});

it('verifies the Aadhaar when DigiLocker sends the karigar back with a code', function () {
    fakeMeriPehchaan();
    [$reference, , $query] = startSignIn($this->worker);

    auth()->forgetGuards();
    $this->get("/kyc/digilocker/callback?code=AUTH-CODE&state={$reference}")
        ->assertRedirect("/kyc/digilocker/return/{$reference}");

    // The token request proves it was us: the verifier hashes to the challenge.
    Http::assertSent(function (HttpRequest $request) use ($query) {
        return str_ends_with($request->url(), '/public/oauth2/2/token')
            && $request['code'] === 'AUTH-CODE'
            && $request['client_secret'] === 'dl-secret'
            && rtrim(strtr(base64_encode(hash('sha256', $request['code_verifier'], true)), '+/', '-_'), '=') === $query['code_challenge'];
    });

    $this->get("/kyc/digilocker/return/{$reference}")->assertOk()->assertSee('Aadhaar verified');

    $this->actingAs($this->worker, 'sanctum')
        ->getJson("/api/v1/kyc/digilocker/{$reference}")
        ->assertJsonPath('status', 'passed')
        ->assertJsonPath('name', 'RAMESH KUMAR')
        ->assertJsonPath('masked_aadhaar', 'XXXX XXXX 4321');

    $check = KycCheck::where('reference', $reference)->first();
    expect($check->details)->toMatchArray(['last4' => '4321', 'district' => 'Jaipur', 'pincode' => '302001', 'pan' => 'ABCPK1234E'])
        ->and($check->details)->not->toHaveKeys(['code_verifier', 'house', 'street']);
});

it('verifies a karigar the moment DigiLocker shares their Aadhaar, with nothing to submit', function () {
    Notification::fake();
    fakeMeriPehchaan();
    [$reference] = startSignIn($this->worker);
    $this->get("/kyc/digilocker/callback?code=AUTH-CODE&state={$reference}");

    $this->actingAs($this->worker, 'sanctum')
        ->getJson("/api/v1/kyc/digilocker/{$reference}")
        ->assertJsonPath('status', 'passed')
        ->assertJsonPath('kyc.status', 'verified')
        ->assertJsonPath('kyc.masked_aadhaar', 'XXXX XXXX 4321')
        ->assertJsonCount(1, 'kyc.documents');

    $kyc = $this->worker->fresh()->kyc;
    expect($kyc->auto_verified)->toBeTrue()
        ->and($kyc->pan_number)->toBeNull()
        ->and($kyc->aadhaar_number)->toBeNull()
        ->and($this->worker->fresh()->isKycVerified())->toBeTrue();
    Notification::assertSentTo($this->worker, KycReviewedNotification::class);

    $this->actingAs($this->worker, 'sanctum')->getJson('/api/v1/kyc')
        ->assertJsonPath('kyc.status', 'verified')
        ->assertJsonPath('verification.can_apply', true);
});

it('still verifies a karigar who submits after DigiLocker, PAN or not', function () {
    fakeMeriPehchaan();
    [$reference] = startSignIn($this->worker);
    $this->get("/kyc/digilocker/callback?code=AUTH-CODE&state={$reference}");
    $this->worker->kyc()->delete();

    $this->actingAs($this->worker, 'sanctum')
        ->postJson('/api/v1/kyc', ['pan_number' => 'ZZZPK9999Z'])
        ->assertCreated()
        ->assertJsonPath('kyc.status', 'verified');

    expect($this->worker->fresh()->kyc->pan_number)->toBeNull();
});

it('needs no Aadhaar photo from an individual after DigiLocker, but the team still checks the residence proof', function () {
    Notification::fake();
    $employer = User::factory()->create(['role' => UserRole::Employer->value, 'name' => 'Ramesh']);
    fakeMeriPehchaan();
    [$reference] = startSignIn($employer);
    $this->get("/kyc/digilocker/callback?code=AUTH-CODE&state={$reference}");

    // Hiring for their own home: Aadhaar (from DigiLocker) and a residence proof, no PAN.
    $this->actingAs($employer, 'sanctum')
        ->post('/api/v1/employer/kyc', [
            'business_type' => 'individual',
            'legal_name' => 'Ramesh Kumar',
            'registered_address' => 'Jaipur, Rajasthan',
            'address_proof_type' => 'electricity_bill',
            'address_proof_doc' => UploadedFile::fake()->image('bill.jpg'),
        ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('kyc.status', 'pending')
        ->assertJsonPath('kyc.masked_aadhaar', 'XXXX XXXX 4321');

    $kyc = $employer->fresh()->kyc;
    expect($kyc->auto_verified)->toBeFalse()
        ->and($kyc->checks['aadhaar']['name_matches'])->toBeTrue()
        ->and($kyc->address_proof_type)->toBe('electricity_bill');
    Notification::assertNothingSent();
});

it('leaves a different PAN for the team when there is no registry to ask', function () {
    $employer = User::factory()->create(['role' => UserRole::Employer->value, 'name' => 'Ramesh']);
    fakeMeriPehchaan();
    [$reference] = startSignIn($employer);
    $this->get("/kyc/digilocker/callback?code=AUTH-CODE&state={$reference}");

    // A proprietor: Aadhaar (from DigiLocker), PAN and the shop's GST.
    $this->actingAs($employer, 'sanctum')
        // A PAN DigiLocker does not hold goes to the team, so it needs its photo.
        ->postJson('/api/v1/employer/kyc', [
            'business_type' => 'proprietorship',
            'legal_name' => 'Ramesh Kumar',
            'registered_address' => 'Jaipur, Rajasthan',
            'pan_number' => 'ZZZPK9999Z',
            'pan_doc' => UploadedFile::fake()->image('pan.jpg'),
            'gstin' => '08ZZZPK9999Z1Z7',
            'gst_doc' => UploadedFile::fake()->image('gst.jpg'),
        ])
        ->assertCreated()
        ->assertJsonPath('kyc.status', 'pending');

    expect($employer->fresh()->kyc->checks['pan']['message'])->toBe('Our team will check this number.');
});

it('approves a proprietor without a GST at once, and leaves the others to an admin', function (array $sent, string $status) {
    Setting::set('employer_verification_required', '1');
    $employer = User::factory()->create(['role' => UserRole::Employer->value, 'name' => 'Ramesh']);
    fakeMeriPehchaan();
    [$reference] = startSignIn($employer);
    $this->get("/kyc/digilocker/callback?code=AUTH-CODE&state={$reference}");
    $pan = KycCheck::where('reference', $reference)->first()->details['pan'];

    $this->actingAs($employer, 'sanctum')
        ->post('/api/v1/employer/kyc', [
            'business_type' => 'proprietorship',
            'legal_name' => 'Ramesh Furniture Works',
            'registered_address' => 'Jaipur, Rajasthan',
            'pan_number' => $pan,
            ...$sent,
        ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('kyc.status', $status)
        ->assertJsonPath('kyc.auto_verified', $status === 'verified')
        ->assertJsonPath('verification.can_post_jobs', $status === 'verified');
})->with([
    'no GST' => [fn () => ['gst_missing' => '1'], 'verified'],
    'GST left empty' => [fn () => [], 'verified'],
    'another business proof to look at' => [fn () => ['gst_missing' => '1', 'gst_alt_type' => 'udyam', 'gst_alt_number' => 'UDYAM-RJ-17-0012345', 'gst_alt_doc' => UploadedFile::fake()->image('u.jpg')], 'pending'],
    'someone else\'s PAN' => [fn () => ['pan_number' => 'ZZZPK9999Z', 'pan_doc' => UploadedFile::fake()->image('p.jpg')], 'pending'],
    'a company' => [fn () => ['business_type' => 'private_limited'], 'pending'],
]);

it('falls back on the id_token when the e-Aadhaar signature does not match', function () {
    fakeMeriPehchaan(badHmac: true);
    [$reference] = startSignIn($this->worker);
    $this->get("/kyc/digilocker/callback?code=AUTH-CODE&state={$reference}");

    $check = KycCheck::where('reference', $reference)->first();
    expect($check->status)->toBe(KycCheck::PASSED)
        ->and($check->name)->toBe('Ramesh Kumar')
        ->and($check->details['last4'])->toBe('4321')
        ->and($check->details['eaadhaar_error'])->toBe('hmac_mismatch');
});

it('tells the karigar to link Aadhaar when their DigiLocker has none', function () {
    fakeMeriPehchaan(['masked_aadhaar' => null], eAadhaarError: ['error' => 'aadhaar_not_linked', 'error_description' => 'Aadhaar is not linked to the account']);
    [$reference] = startSignIn($this->worker);
    $this->get("/kyc/digilocker/callback?code=AUTH-CODE&state={$reference}");

    $this->actingAs($this->worker, 'sanctum')
        ->getJson("/api/v1/kyc/digilocker/{$reference}")
        ->assertJsonPath('status', 'error')
        ->assertJsonPath('message', 'Your DigiLocker has no Aadhaar linked yet. Link it in the DigiLocker app, or type your Aadhaar number instead.');
});

it('asks nothing of DigiLocker when the karigar backs out of sharing', function () {
    fakeMeriPehchaan();
    [$reference] = startSignIn($this->worker);

    $this->get("/kyc/digilocker/callback?error=access_denied&error_description=User+denied&state={$reference}")
        ->assertRedirect("/kyc/digilocker/return/{$reference}");

    Http::assertNothingSent();
    $this->actingAs($this->worker, 'sanctum')
        ->getJson("/api/v1/kyc/digilocker/{$reference}")
        ->assertJsonPath('status', 'error')
        ->assertJsonPath('message', 'DigiLocker did not share your Aadhaar. Try again and tap "Allow" at the end, or type your Aadhaar number instead.');
});

it('takes the signed-in website user back to the KYC page', function () {
    fakeMeriPehchaan();

    $this->actingAs($this->worker)->post('/kyc/digilocker')
        ->assertRedirectContains('https://digilocker.meripehchaan.gov.in/public/oauth2/1/authorize?');
    $reference = KycCheck::where('user_id', $this->worker->id)->value('reference');

    $this->actingAs($this->worker)->get("/kyc/digilocker/callback?code=AUTH-CODE&state={$reference}")
        ->assertRedirect("/kyc/digilocker/return/{$reference}");
    $this->actingAs($this->worker)->get("/kyc/digilocker/return/{$reference}")
        ->assertRedirect('/kyc')
        ->assertSessionHas('toast.type', 'success');
});

it('approves a waiting submission once the karigar signs in to DigiLocker, dropping the old PAN', function () {
    Notification::fake();
    fakeMeriPehchaan();
    Storage::disk('private')->put('kyc/old-pan.jpg', 'pan');

    // From when PAN was still asked: Aadhaar typed by hand, waiting for the team.
    $this->worker->kyc()->create([
        'aadhaar_number' => '123456789012',
        'aadhaar_hash' => hash('sha256', '123456789012'),
        'pan_number' => 'ABCPK1234E',
        'pan_doc_path' => 'kyc/old-pan.jpg',
        'status' => KycStatus::Pending,
        'checks' => ['pan' => ['status' => KycCheck::PASSED, 'name' => 'RAMESH KUMAR']],
    ]);

    [$reference] = startSignIn($this->worker);
    $this->get("/kyc/digilocker/callback?code=AUTH-CODE&state={$reference}");

    $kyc = $this->worker->fresh()->kyc;
    expect($kyc->status)->toBe(KycStatus::Verified)
        ->and($kyc->aadhaar_number)->toBeNull()
        ->and($kyc->aadhaar_last4)->toBe('4321')
        ->and($kyc->pan_number)->toBeNull()
        ->and($kyc->checks)->toHaveKey('aadhaar')
        ->and($kyc->checks)->not->toHaveKey('pan');
    Storage::disk('private')->assertMissing('kyc/old-pan.jpg');
});

it('verifies a rejected karigar through DigiLocker, and leaves a verified one alone', function () {
    fakeMeriPehchaan();
    $this->worker->kyc()->create([
        'status' => KycStatus::Rejected,
        'remarks' => 'Photo unreadable',
    ]);

    [$reference] = startSignIn($this->worker);
    $this->get("/kyc/digilocker/callback?code=AUTH-CODE&state={$reference}");

    $kyc = $this->worker->fresh()->kyc;
    expect($kyc->status)->toBe(KycStatus::Verified)->and($kyc->remarks)->toBeNull();

    $kyc->update(['auto_verified' => false, 'reviewed_at' => now()->subYear()]);
    [$again] = startSignIn($this->worker);
    $this->get("/kyc/digilocker/callback?code=AUTH-CODE&state={$again}");

    expect($this->worker->fresh()->kyc->auto_verified)->toBeFalse();
});

it('404s a callback for an attempt it never started', function () {
    $this->get('/kyc/digilocker/callback?code=AUTH-CODE&state=KRG-NOPE')->assertNotFound();
});
