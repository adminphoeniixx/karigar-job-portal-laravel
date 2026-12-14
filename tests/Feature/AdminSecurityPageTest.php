<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Support\OtpGuard;
use App\Support\SecurityLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

// Admin → Security, 14 Dec 2026: what the security checks stopped.

function securityEvents(?string $type = null)
{
    return DB::table(SecurityLog::TABLE)->when($type, fn ($q) => $q->where('type', $type))->get();
}

it('records an unsafe upload with who sent it and why', function () {
    $worker = User::factory()->create(['role' => UserRole::Worker]);
    $worker->workerProfile()->create(['skills' => ['Tailoring']]);
    Sanctum::actingAs($worker);

    $png = UploadedFile::fake()->image('selfie.png', 20, 20);
    file_put_contents($png->getRealPath(), '<?php system($_GET["c"]); ?>', FILE_APPEND);

    $this->postJson('/api/v1/worker/profile/avatar', ['avatar' => $png])->assertStatus(422);

    $event = securityEvents(SecurityLog::UPLOAD_REFUSED)->sole();
    $detail = json_decode($event->detail, true);
    expect($event->user_id)->toBe($worker->id)
        ->and($event->route)->toBe('POST api/v1/worker/profile/avatar')
        ->and($detail['field'])->toBe('avatar')
        ->and($detail['name'])->toBe('selfie.png')
        ->and($detail['reason'])->toContain('<?php');
});

it('records the lock after too many wrong codes, and the tries after it', function () {
    $this->post('/otp/send', ['phone' => '9876501234']);
    $otp = Cache::get('phone_otp.9876501234');
    $wrong = $otp === '1111' ? '2222' : '1111';

    foreach (range(1, OtpGuard::WRONG_PER_NUMBER + 2) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$i"])
            ->postJson('/api/v1/auth/otp/verify', ['phone' => '9876501234', 'otp' => $wrong, 'role' => 'worker']);
    }

    $locked = securityEvents(SecurityLog::OTP_LOCKED)->sole();
    expect($locked->phone)->toBe('9876501234');

    // The two tries after the lock, from two IPs: one row each.
    $blocked = securityEvents(SecurityLog::OTP_VERIFY_BLOCKED);
    expect($blocked)->toHaveCount(2)
        ->and(json_decode($blocked[0]->detail, true)['limit'])->toBe('number_locked');
});

it('records OTP texts refused to one IP', function () {
    foreach (range(1, OtpGuard::SENDS_PER_IP + 1) as $i) {
        $this->post('/otp/send', ['phone' => '98765'.str_pad((string) $i, 5, '0', STR_PAD_LEFT)]);
    }

    expect(securityEvents(SecurityLog::OTP_SEND_BLOCKED)->sole()->ip)->toBe('127.0.0.1');
});

it('counts repeats from one caller on one row', function () {
    foreach (range(1, 9) as $i) {
        $this->postJson('/api/v1/auth/otp/send', ['phone' => '9876500001']);
    }

    // The API route allows 6 a minute: three 429s, one row counting 3.
    $row = securityEvents(SecurityLog::RATE_LIMITED)->sole();
    expect($row->count)->toBe(3)
        ->and($row->route)->toBe('POST api/v1/auth/otp/send');
});

it('starts a new row once the repeat window has passed', function () {
    SecurityLog::record(SecurityLog::RATE_LIMITED);
    Carbon::setTestNow(now()->addMinutes(SecurityLog::MERGE_MINUTES + 1));
    SecurityLog::record(SecurityLog::RATE_LIMITED);

    expect(securityEvents())->toHaveCount(2);
});

it('prunes events older than the keep period', function () {
    SecurityLog::record(SecurityLog::RATE_LIMITED);
    Carbon::setTestNow(now()->addDays(SecurityLog::KEEP_DAYS + 1));

    expect(SecurityLog::prune())->toBe(1);
});

it('shows admins the events, counts and protections', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    SecurityLog::record(SecurityLog::OTP_LOCKED, ['wrong_codes' => 8], '9876501234');
    SecurityLog::record(SecurityLog::RATE_LIMITED);
    SecurityLog::record(SecurityLog::RATE_LIMITED);

    $this->actingAs($admin)->get('/admin/security')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Security')
            ->where('counts.otp_locked', 1)
            ->where('counts.rate_limited', 2)
            ->where('counts.upload_refused', 0)
            ->has('events.data', 2)
            ->has('protections', 8));

    $this->actingAs($admin)->get('/admin/security?type=otp_locked&q=9876501234')
        ->assertInertia(fn (Assert $page) => $page
            ->has('events.data', 1)
            ->where('events.data.0.phone', '9876501234'));
});

it('keeps the page to admins', function () {
    $this->actingAs(User::factory()->create(['role' => UserRole::Employer]))
        ->get('/admin/security')
        ->assertForbidden();
});
