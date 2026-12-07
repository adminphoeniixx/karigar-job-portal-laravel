<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Rules\SafeUpload;
use App\Support\OtpGuard;
use App\Support\UploadScanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

// Security pass, 7 Dec 2026: headers, rate limits, OTP brute force, numeric
// ids, the login redirect and the malware check on uploads.

function pdfUpload(string $body, string $name = 'doc.pdf'): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'pdf');
    file_put_contents($path, $body);

    return new UploadedFile($path, $name, 'application/pdf', null, true);
}

function plainPdf(string $extra = ''): string
{
    return "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R {$extra} >> endobj\n2 0 obj << /Type /Pages /Kids [] /Count 0 >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF";
}

it('sends browser security headers', function () {
    $this->get('/')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Content-Security-Policy', "frame-ancestors 'self'");
});

it('caps API calls per account and web pages per visitor', function () {
    Sanctum::actingAs(User::factory()->create(['role' => UserRole::Worker]));

    $this->getJson('/api/v1/reference')->assertOk()->assertHeader('X-RateLimit-Limit', 240);
    $this->get('/')->assertHeader('X-RateLimit-Limit', 300);
});

it('answers 404, not 500, for a text id in the URL', function () {
    Sanctum::actingAs(User::factory()->create(['role' => UserRole::Employer]));

    $this->getJson('/api/v1/employer/jobs/abc')->assertNotFound();
    $this->getJson("/api/v1/employer/applicants/1'")->assertNotFound();
});

it('does not keep a backslash redirect after login', function () {
    $this->get('/employer/login?redirect='.urlencode('/\\evil.example'));
    expect(session('url.intended'))->toBeNull();

    $this->get('/employer/login?redirect='.urlencode('/pricing'));
    expect(session('url.intended'))->toBe('/pricing');
});

it('locks a number after too many wrong codes, whatever the IP', function () {
    $this->post('/otp/send', ['phone' => '9876501234'])->assertSessionHasNoErrors();
    $otp = Cache::get('phone_otp.9876501234');
    $wrong = $otp === '1111' ? '2222' : '1111';

    foreach (range(1, OtpGuard::WRONG_PER_NUMBER) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$i"])
            ->postJson('/api/v1/auth/otp/verify', ['phone' => '9876501234', 'otp' => $wrong, 'role' => 'worker'])
            ->assertStatus(422);
    }

    // Even the right code from a fresh IP is refused while the lock holds.
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
        ->postJson('/api/v1/auth/otp/verify', ['phone' => '9876501234', 'otp' => $otp, 'role' => 'worker'])
        ->assertStatus(422)
        ->assertJsonPath('errors.otp.0', fn ($m) => str_contains($m, 'Too many attempts'));

    expect(User::where('phone', '9876501234')->exists())->toBeFalse();
});

it('stops one IP from texting OTPs to many numbers', function () {
    foreach (range(1, OtpGuard::SENDS_PER_IP) as $i) {
        // The web form (the API route also has its own 6-a-minute cap).
        $this->post('/otp/send', ['phone' => '98765'.str_pad((string) $i, 5, '0', STR_PAD_LEFT)])->assertSessionHasNoErrors();
    }

    $this->post('/otp/send', ['phone' => '9876599999'])->assertSessionHasErrors('phone');
});

it('stops one number receiving too many OTPs from many IPs', function () {
    foreach (range(1, OtpGuard::SENDS_PER_NUMBER) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.2.$i"])
            ->post('/otp/send', ['phone' => '9876512345'])->assertSessionHasNoErrors();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.3.1'])
        ->post('/otp/send', ['phone' => '9876512345'])->assertSessionHasErrors('phone');
});

it('passes clean photos and PDFs', function () {
    expect(UploadScanner::problem(UploadedFile::fake()->image('a.jpg', 400, 300)))->toBeNull()
        ->and(UploadScanner::problem(UploadedFile::fake()->image('a.png', 50, 50)))->toBeNull()
        ->and(UploadScanner::problem(pdfUpload(plainPdf())))->toBeNull()
        // An ordinary link or a print-on-open action is fine.
        ->and(UploadScanner::problem(pdfUpload(plainPdf('/OpenAction [3 0 R /Fit] /URI (https://superkarigar.com)'))))->toBeNull()
        // "Content Credentials" attached by modern PDF makers (a real resume had it).
        ->and(UploadScanner::problem(pdfUpload(plainPdf('/AF [10 0 R] /Names << /EmbeddedFiles << /Names [(Content Credentials) 10 0 R] >> >>'))))->toBeNull();
});

it('refuses PDFs carrying script, launch actions or XFA forms', function (string $extra) {
    expect(UploadScanner::problem(pdfUpload(plainPdf($extra))))->not->toBeNull();
})->with([
    'javascript' => '/OpenAction << /S /JavaScript /JS (app.alert(1)) >>',
    'hex-escaped name' => '/OpenAction << /S /J#61vaScript >>',
    'launch' => '/OpenAction << /S /Launch /F (cmd.exe) >>',
    'xfa form' => '/AcroForm << /XFA 6 0 R >>',
]);

it('finds script hidden in a compressed PDF stream', function () {
    $hidden = gzcompress('<< /S /JavaScript /JS (this.exportDataObject()) >>');
    $pdf = "%PDF-1.5\n4 0 obj << /Length ".strlen($hidden)." /Filter /FlateDecode >>\nstream\n{$hidden}\nendstream\nendobj\n%%EOF";

    expect(UploadScanner::problem(pdfUpload($pdf)))->toContain('/JavaScript');
});

it('refuses fake files and images with code inside', function () {
    // A ".pdf" that is not a PDF.
    expect(UploadScanner::problem(pdfUpload('<html><script>x</script></html>')))->toBe('not a real PDF');

    // A real PNG with PHP appended (a "polyglot").
    $png = UploadedFile::fake()->image('p.png', 20, 20);
    file_put_contents($png->getRealPath(), '<?php system($_GET["c"]); ?>', FILE_APPEND);
    expect(UploadScanner::problem($png))->toContain('<?php');

    // Text renamed to .jpg.
    $fake = UploadedFile::fake()->createWithContent('photo.jpg', 'just text');
    expect(UploadScanner::problem($fake))->toBe('not a real image');
});

it('turns an unsafe upload into a validation error', function () {
    $bad = pdfUpload(plainPdf('/OpenAction << /S /JavaScript /JS (x) >>'));
    $v = Validator::make(['resume' => $bad], ['resume' => [new SafeUpload]]);

    expect($v->fails())->toBeTrue()
        ->and($v->errors()->first('resume'))->toContain('could not be accepted');
});

it('refuses an unsafe resume on the API', function () {
    $worker = User::factory()->create(['role' => UserRole::Worker]);
    $worker->workerProfile()->create(['skills' => ['Tailoring']]);
    Sanctum::actingAs($worker);

    $this->postJson('/api/v1/worker/resume', ['resume' => pdfUpload(plainPdf('/AA << /O << /S /Launch >> >>'), 'cv.pdf')])
        ->assertStatus(422)
        ->assertJsonValidationErrors('resume');
});
