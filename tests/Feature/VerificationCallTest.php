<?php

use App\Enums\KycStatus;
use App\Enums\ScreeningCallStatus;
use App\Enums\UserRole;
use App\Models\ScreeningCall;
use App\Models\Setting;
use App\Models\User;
use App\Models\VerificationCall;
use App\Services\AccountDeletion;
use App\Services\Screening\LiveKitVoiceAgent;
use App\Services\Screening\VoiceAgent;
use App\Services\Verification\VerificationCalls;
use App\Services\Verification\VerificationCallScript;
use App\Support\WorkerVerification;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();

    config([
        'screening.webhook_secret' => 'test-secret',
        // Mid-window, so the calling-hours guard never interferes.
        'screening.window.start' => '00:00',
        'screening.window.end' => '23:59',
    ]);

    Setting::set('kyc_verification_enabled', '1');
    Setting::set('worker_verification_enabled', '1');

    $this->admin = superAdmin();
});

function unverifiedKarigar(array $attributes = []): User
{
    $user = User::factory()->create(['role' => UserRole::Worker->value, 'phone' => '9876500011', ...$attributes]);
    $user->workerProfile()->create(['city' => 'Jaipur', 'available' => true, 'spoken_languages' => ['Hindi']]);

    return $user->fresh();
}

function unverifiedHirer(?string $businessType = null): User
{
    $user = User::factory()->create(['role' => UserRole::Employer->value, 'phone' => '98765'.fake()->unique()->numerify('#####')]);
    $user->employerProfile()->create(['company_name' => 'Jaipur Handlooms', 'city' => 'Jaipur', 'business_type' => $businessType]);

    return $user->fresh();
}

function switchVerificationCallsOn(string $since): void
{
    Setting::set(VerificationCalls::ENABLED_KEY, '1');
    Setting::set(VerificationCalls::SINCE_KEY, now()->parse($since)->toIso8601String());
}

it('explains DigiLocker step by step to a karigar who has not started KYC', function () {
    $script = VerificationCallScript::for(unverifiedKarigar(['name' => 'Ramesh Kumar']), VerificationCall::STATE_NOT_STARTED);

    expect($script->greeting)->toContain('Ramesh Kumar')->toContain('रिकॉर्ड')
        ->and($script->instructions)
        ->toContain('Verify with DigiLocker')
        ->toContain('OTP')
        ->toContain('Allow')
        ->toContain('उसी समय verify हो जाएगा')
        // Never asks for a number or an OTP on the phone.
        ->toContain('NEVER ask for')
        ->toContain('हम कभी भी phone पर OTP या Aadhaar number नहीं माँगते')
        ->not->toContain('PAN card');
});

it('tells a karigar they must verify to apply only while that is the rule', function () {
    Setting::set(WorkerVerification::KEY, '1');
    expect(VerificationCallScript::for(unverifiedKarigar(), 'not_started')->instructions)->toContain('jobs पर apply कर पाएँगे');

    Setting::set(WorkerVerification::KEY, '0');
    expect(VerificationCallScript::for(unverifiedKarigar(['phone' => '9876500099']), 'not_started')->instructions)
        ->toContain('verified का निशान')
        ->not->toContain('jobs पर apply कर पाएँगे');
});

it('gives an employer the documents of their business type, or asks for it', function () {
    $individual = VerificationCallScript::for(unverifiedHirer('individual'), 'not_started')->instructions;
    expect($individual)->toContain('Individual (hiring for myself)')->toContain('Sole proprietorship:');

    $unknown = VerificationCallScript::for(unverifiedHirer(), 'not_started')->instructions;
    expect($unknown)->toContain('आप अपने लिए hiring कर रहे हैं, या आपकी कोई दुकान, firm या company है?')
        ->toContain('GST ज़रूरी नहीं है');
});

it('tells a rejected account why, before the steps', function () {
    $worker = unverifiedKarigar();
    $worker->kyc()->create(['aadhaar_number' => '123412341234', 'status' => KycStatus::Rejected, 'remarks' => 'Aadhaar photo is blurry']);

    $script = VerificationCallScript::for($worker->fresh(), VerificationCall::STATE_REJECTED);

    expect($script->instructions)->toContain('Aadhaar photo is blurry')->toContain('approve नहीं हो पाई');
});

it('only explains to accounts with KYC still to do', function () {
    $fresh = unverifiedKarigar();
    $pending = unverifiedKarigar(['phone' => '9876500033']);
    $pending->kyc()->create(['aadhaar_number' => '123412341234', 'status' => KycStatus::Pending]);
    $verified = unverifiedKarigar(['phone' => '9876500044']);
    $verified->kyc()->create(['aadhaar_number' => '123412341234', 'status' => KycStatus::Verified]);

    $owner = unverifiedHirer();
    $staff = User::factory()->create(['role' => UserRole::Employer->value, 'phone' => '9876500055']);
    $owner->teamMembers()->create(['user_id' => $staff->id, 'role' => 'manager']);

    expect(VerificationCalls::stateFor($fresh))->toBe('not_started')
        ->and(VerificationCalls::stateFor($pending->fresh()))->toBeNull()
        ->and(VerificationCalls::stateFor($verified->fresh()))->toBeNull()
        ->and(VerificationCalls::stateFor($owner))->toBe('not_started')
        ->and(VerificationCalls::stateFor($staff->fresh()))->toBeNull()
        ->and(VerificationCalls::stateFor($this->admin))->toBeNull();

    Setting::set('worker_verification_enabled', '0');
    expect(VerificationCalls::stateFor($fresh->fresh()))->toBeNull();
});

it('lets the admin ring an account, and records the call', function () {
    $worker = unverifiedKarigar();

    $this->actingAs($this->admin)
        ->post("/admin/verification-calls/{$worker->id}")
        ->assertRedirect()
        ->assertSessionHas('toast.type', 'success');

    $call = VerificationCall::sole();

    expect($call->user_id)->toBe($worker->id)
        ->and($call->status)->toBe(ScreeningCallStatus::Dialing)
        ->and($call->source)->toBe('admin')
        ->and($call->requested_by)->toBe($this->admin->id)
        ->and($call->kyc_state)->toBe('not_started')
        ->and($call->provider_call_id)->toStartWith('stub-');

    // A second press while it rings does not add another.
    $this->actingAs($this->admin)
        ->post("/admin/verification-calls/{$worker->id}")
        ->assertSessionHas('toast.type', 'error');

    expect(VerificationCall::count())->toBe(1);
});

it('books the call for the morning outside calling hours', function () {
    config(['screening.window.start' => '10:00', 'screening.window.end' => '19:00']);
    $this->travelTo(now('Asia/Kolkata')->setTime(22, 0));

    $call = app(VerificationCalls::class)->call(unverifiedKarigar(), 'admin', $this->admin);

    expect($call->status)->toBe(ScreeningCallStatus::Scheduled)
        ->and($call->scheduled_at->timezone('Asia/Kolkata')->format('H:i'))->toBe('10:00')
        ->and($call->scheduled_at->isFuture())->toBeTrue();
});

it('records the result from the shared webhook and tries a missed call again', function () {
    $call = app(VerificationCalls::class)->call(unverifiedKarigar(), 'admin', $this->admin);

    $this->postJson('/api/v1/webhooks/screening-call', [
        'call_id' => $call->provider_call_id,
        'status' => 'no_answer',
    ], ['X-Screening-Signature' => 'test-secret'])->assertOk()->assertJsonPath('handled', true);

    expect($call->refresh()->status)->toBe(ScreeningCallStatus::NoAnswer);

    $retry = VerificationCall::whereKeyNot($call->id)->sole();
    expect($retry->status)->toBe(ScreeningCallStatus::Scheduled)
        ->and($retry->attempt)->toBe(2)
        ->and($retry->source)->toBe('retry');

    $this->travel(2)->hours();
    $placed = app(VerificationCalls::class)->place($retry);

    $this->postJson('/api/v1/webhooks/screening-call', [
        'call_id' => $placed->provider_call_id,
        'status' => 'completed',
        'outcome' => 'will_verify',
        'summary' => 'Ramesh answered and will verify with DigiLocker tonight.',
        'transcript' => "assistant: नमस्ते\nuser: हाँ",
        'duration_seconds' => 140,
    ], ['X-Screening-Signature' => 'test-secret'])->assertOk();

    expect($placed->refresh()->outcome)->toBe('will_verify')
        ->and($placed->summary)->toContain('DigiLocker')
        ->and($placed->duration_seconds)->toBe(140)
        ->and(VerificationCall::count())->toBe(2);
});

it('cancels a booked call when the account verified meanwhile', function () {
    config(['screening.window.start' => '10:00', 'screening.window.end' => '19:00']);
    $this->travelTo(now('Asia/Kolkata')->setTime(22, 0));
    $worker = unverifiedKarigar();
    $call = app(VerificationCalls::class)->call($worker, 'admin', $this->admin);

    $worker->kyc()->create(['aadhaar_number' => '123412341234', 'status' => KycStatus::Verified]);

    expect(app(VerificationCalls::class)->place($call)->status)->toBe(ScreeningCallStatus::Cancelled)
        ->and($call->failure_reason)->toBe('nothing_to_explain');
});

it('rings automatically only accounts made after the switch, at the planned time', function () {
    switchVerificationCallsOn('-3 days');

    $before = unverifiedKarigar(['created_at' => now()->subDays(5)]);
    $new = unverifiedKarigar(['phone' => '9876500033', 'created_at' => now()->subDays(2)]);
    $tooSoon = unverifiedKarigar(['phone' => '9876500044', 'created_at' => now()->subHours(3)]);
    $sent = unverifiedKarigar(['phone' => '9876500055', 'created_at' => now()->subDays(2)]);
    $sent->kyc()->create(['aadhaar_number' => '123412341234', 'status' => KycStatus::Pending]);

    // $new's day (the default delay) has passed, so it rings now. $tooSoon's is
    // still about 21 hours away: booked for then, not dialled.
    expect(app(VerificationCalls::class)->run())->toBe(['booked' => 2, 'placed' => 0])
        ->and(VerificationCall::where('user_id', $new->id)->sole()->source)->toBe('auto');

    $later = VerificationCall::where('user_id', $tooSoon->id)->sole();
    expect($later->status)->toBe(ScreeningCallStatus::Scheduled)
        ->and($later->scheduled_at->between(now()->addHours(20), now()->addHours(22)))->toBeTrue()
        ->and(VerificationCall::where('user_id', $before->id)->exists())->toBeFalse()
        ->and(VerificationCall::where('user_id', $sent->id)->exists())->toBeFalse();

    // Once is enough: the next sweep books nobody again.
    expect(app(VerificationCalls::class)->run()['booked'])->toBe(0)
        ->and(VerificationCall::count())->toBe(2);
});

it('rings a rejected account a day after the rejection, once', function () {
    switchVerificationCallsOn('-10 days');
    $worker = unverifiedKarigar(['created_at' => now()->subDays(5)]);
    $worker->kyc()->create([
        'aadhaar_number' => '123412341234',
        'status' => KycStatus::Rejected,
        'remarks' => 'Blurry photo',
        'reviewed_at' => now()->subHours(30),
    ]);
    // It was rung before the rejection, about not having started.
    VerificationCall::create([
        'user_id' => $worker->id, 'kyc_state' => 'not_started', 'provider' => 'stub',
        'status' => ScreeningCallStatus::Completed,
    ])->forceFill(['created_at' => now()->subDays(4)])->save();

    expect(app(VerificationCalls::class)->run()['booked'])->toBe(1);
    expect(VerificationCall::latest('id')->first()->kyc_state)->toBe('rejected');

    expect(app(VerificationCalls::class)->run()['booked'])->toBe(0);
});

it('rings nobody automatically while the switch is off', function () {
    unverifiedKarigar(['created_at' => now()->subDays(2)]);

    expect(app(VerificationCalls::class)->run()['booked'])->toBe(0);
});

it('starts the clock when the admin switches automatic calls on', function () {
    $this->actingAs($this->admin)->patch('/admin/verification-calls/settings', [
        'enabled' => true,
        'timing' => 'delay',
        'delay_minutes' => 1440,
        'next_day_at' => '10:00',
        'attempts' => 3,
        'retry_minutes' => 90,
    ])->assertSessionHasNoErrors();

    expect(VerificationCalls::autoEnabled())->toBeTrue()
        ->and(VerificationCalls::since()?->diffInMinutes(now()))->toBeLessThan(1);
});

it('shows the admin who needs verification and the calls made', function () {
    $this->withoutVite();
    $worker = unverifiedKarigar(['name' => 'Ramesh Kumar']);
    $verified = unverifiedKarigar(['phone' => '9876500033', 'name' => 'Already Done']);
    $verified->kyc()->create(['aadhaar_number' => '123412341234', 'status' => KycStatus::Verified]);
    app(VerificationCalls::class)->call($worker, 'admin', $this->admin);

    $this->actingAs($this->admin)->get('/admin/verification-calls')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/VerificationCalls')
            ->has('accounts.data', 1)
            ->where('accounts.data.0.name', 'Ramesh Kumar')
            ->where('accounts.data.0.last_call.status', 'dialing'));

    $this->actingAs($this->admin)->get('/admin/verification-calls?tab=calls')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('calls.data', 1)->where('calls.data.0.user.name', 'Ramesh Kumar'));
});

it('finds an account by the karigar profile phone, and says why a match is not listed', function () {
    $this->withoutVite();
    $worker = unverifiedKarigar(['name' => 'Ramesh Kumar']);
    $worker->workerProfile->update(['phone' => '8924900001']);
    $verified = unverifiedKarigar(['phone' => '9876500033', 'name' => 'Already Done']);
    $verified->workerProfile->update(['phone' => '8924900002']);
    $verified->kyc()->create(['aadhaar_number' => '123412341234', 'status' => KycStatus::Verified]);

    // The number the call goes to, not the login phone, with a +91 prefix.
    $this->actingAs($this->admin)->get('/admin/verification-calls?q='.urlencode('+91 89249 00001'))
        ->assertInertia(fn ($page) => $page
            ->has('accounts.data', 1)
            ->where('accounts.data.0.name', 'Ramesh Kumar')
            ->where('notListed', []));

    $this->actingAs($this->admin)->get('/admin/verification-calls?q=8924900002')
        ->assertInertia(fn ($page) => $page
            ->has('accounts.data', 0)
            ->has('notListed', 1)
            ->where('notListed.0.name', 'Already Done')
            ->where('notListed.0.reason', 'KYC already verified.'));
});

it('saves the timing and retry rules, and refuses a nonsense time', function () {
    $this->actingAs($this->admin)->patch('/admin/verification-calls/settings', [
        'enabled' => true, 'timing' => 'delay', 'delay_minutes' => 120, 'next_day_at' => '10:00', 'attempts' => 2, 'retry_minutes' => 60,
    ])->assertSessionHasNoErrors();

    expect(VerificationCalls::settings())->toMatchArray(['timing' => 'delay', 'delay_minutes' => 120, 'attempts' => 2, 'retry_minutes' => 60]);

    $this->actingAs($this->admin)->patch('/admin/verification-calls/settings', [
        'enabled' => true, 'timing' => 'next_day', 'next_day_at' => '25:99', 'attempts' => 2, 'retry_minutes' => 60,
    ])->assertSessionHasErrors('next_day_at');
});

it('rings straight away when the timing is right after sign-up', function () {
    VerificationCalls::saveSettings(['timing' => 'instant', 'delay_minutes' => 1440, 'next_day_at' => '10:00', 'attempts' => 3, 'retry_minutes' => 90]);
    switchVerificationCallsOn('-1 day');
    unverifiedKarigar(['created_at' => now()->subMinutes(2)]);

    expect(app(VerificationCalls::class)->run())->toBe(['booked' => 1, 'placed' => 0])
        ->and(VerificationCall::sole()->status)->toBe(ScreeningCallStatus::Dialing);
});

it('books the first call for the set time the next day', function () {
    VerificationCalls::saveSettings(['timing' => 'next_day', 'delay_minutes' => 1440, 'next_day_at' => '10:30', 'attempts' => 3, 'retry_minutes' => 90]);
    switchVerificationCallsOn('-1 day');
    unverifiedKarigar(['created_at' => now()->subHours(2)]);

    app(VerificationCalls::class)->run();

    $call = VerificationCall::sole();
    expect($call->status)->toBe(ScreeningCallStatus::Scheduled)
        ->and($call->scheduled_at->isFuture())->toBeTrue()
        ->and($call->scheduled_at->setTimezone('Asia/Kolkata')->format('H:i'))->toBe('10:30');
});

it('lets the admin cancel a booked call, but not one already on the line', function () {
    $worker = unverifiedKarigar();
    $booked = VerificationCall::create([
        'user_id' => $worker->id, 'kyc_state' => 'not_started', 'source' => 'auto', 'provider' => 'stub',
        'status' => ScreeningCallStatus::Scheduled, 'attempt' => 1, 'scheduled_at' => now()->addHours(5),
    ]);
    $ringing = VerificationCall::create([
        'user_id' => $worker->id, 'kyc_state' => 'not_started', 'source' => 'auto', 'provider' => 'stub',
        'status' => ScreeningCallStatus::Dialing, 'attempt' => 1,
    ]);

    $this->actingAs($this->admin)->post("/admin/verification-calls/calls/{$booked->id}/cancel")->assertSessionHas('toast');
    $this->actingAs($this->admin)->post("/admin/verification-calls/calls/{$ringing->id}/cancel")->assertSessionHas('toast');

    expect($booked->fresh()->status)->toBe(ScreeningCallStatus::Cancelled)
        ->and($booked->fresh()->failure_reason)->toBe('cancelled_by_admin')
        ->and($ringing->fresh()->status)->toBe(ScreeningCallStatus::Dialing);

    // A cancelled call is not booked again by the sweep.
    switchVerificationCallsOn('-1 day');
    expect(app(VerificationCalls::class)->run()['booked'])->toBe(0);
});

it('shows how many were called and what came of the calls', function () {
    $this->withoutVite();
    $first = unverifiedKarigar(['name' => 'Ramesh Kumar']);
    $second = unverifiedKarigar(['phone' => '9876500077', 'name' => 'Sunita Devi']);
    VerificationCall::create([
        'user_id' => $first->id, 'kyc_state' => 'not_started', 'source' => 'auto', 'provider' => 'stub',
        'status' => ScreeningCallStatus::Completed, 'outcome' => 'will_verify', 'summary' => 'Will do it today', 'attempt' => 1,
    ]);
    VerificationCall::create([
        'user_id' => $second->id, 'kyc_state' => 'not_started', 'source' => 'auto', 'provider' => 'stub',
        'status' => ScreeningCallStatus::NoAnswer, 'attempt' => 1,
    ]);

    $this->actingAs($this->admin)->get('/admin/verification-calls?tab=calls')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('summary.people', 2)
            ->where('summary.calls', 2)
            ->where('summary.picked_up', 1)
            ->where('summary.not_picked', 1)
            ->where('summary.outcomes.will_verify', 1)
            ->has('calls.data', 2));

    $this->actingAs($this->admin)->get('/admin/verification-calls?tab=calls&result=not_picked')
        ->assertInertia(fn ($page) => $page->has('calls.data', 1)->where('calls.data.0.user.name', 'Sunita Devi'));
});

it('says when the next KYC call goes, or why none is coming', function () {
    $calls = app(VerificationCalls::class);
    $state = fn (User $user) => $calls->nextCallFor($user->fresh())['state'];
    $worker = unverifiedKarigar(['created_at' => now()->subHours(3)]);

    // Off by default: nobody is rung, and the page says so.
    expect($calls->nextCallFor($worker))->toMatchArray(['state' => 'off', 'at' => null, 'label' => 'No call: automatic calls are off']);

    switchVerificationCallsOn('-3 days');
    $planned = $calls->nextCallFor($worker->fresh());
    $time = $worker->created_at->addDay()->timezone('Asia/Kolkata')->format('d M Y, h:i A');
    expect($planned['state'])->toBe('planned')
        ->and($planned['label'])->toBe("Call goes on {$time}")
        // The same moment the sweep then books.
        ->and($calls->run())->toBe(['booked' => 1, 'placed' => 0])
        ->and($planned['at']->diffInSeconds(VerificationCall::sole()->scheduled_at, true))->toBeLessThan(2);

    expect($calls->nextCallFor($worker->fresh()))->toMatchArray(['state' => 'booked', 'label' => "Call booked for {$time}"]);

    $calls->cancel(VerificationCall::sole());
    expect($calls->nextCallFor($worker->fresh())['label'])->toBe('The booked call was cancelled, no more calls planned');

    $older = unverifiedKarigar(['phone' => '9876500061', 'created_at' => now()->subDays(9)]);
    $optedOut = unverifiedKarigar(['phone' => '9876500062']);
    $optedOut->workerProfile->update(['screening_calls_opted_out' => true]);
    $noPhone = unverifiedKarigar(['phone' => null]);
    $sent = unverifiedKarigar(['phone' => '9876500063']);
    $sent->kyc()->create(['aadhaar_number' => '123412341234', 'status' => KycStatus::Pending]);

    expect($state($older))->toBe('by_hand')
        ->and($state($optedOut))->toBe('opted_out')
        ->and($state($noPhone))->toBe('no_phone')
        ->and($calls->nextCallFor($sent->fresh()))->toMatchArray(['state' => 'not_needed', 'label' => 'No call needed: KYC is sent']);
});

it('plans a call after a rejection, and none once that call was made', function () {
    switchVerificationCallsOn('-10 days');
    $calls = app(VerificationCalls::class);
    $worker = unverifiedKarigar(['created_at' => now()->subDays(5)]);
    $worker->kyc()->create([
        'aadhaar_number' => '123412341234', 'status' => KycStatus::Rejected, 'remarks' => 'Blurry photo', 'reviewed_at' => now()->subHours(2),
    ]);
    $earlier = VerificationCall::create([
        'user_id' => $worker->id, 'kyc_state' => 'not_started', 'provider' => 'stub', 'status' => ScreeningCallStatus::Completed,
    ]);
    $earlier->forceFill(['created_at' => now()->subDays(4)])->save();

    expect($calls->nextCallFor($worker->fresh())['state'])->toBe('planned');

    $earlier->forceFill(['created_at' => now()->subHour()])->save();
    expect($calls->nextCallFor($worker->fresh())['state'])->toBe('done');
});

it('puts the calling rule in plain words', function () {
    config(['screening.window.start' => '10:00', 'screening.window.end' => '19:00']);

    expect(VerificationCalls::rule())->toBe([
        'on' => false,
        'when' => '1 day after sign-up',
        'text' => 'The call goes 1 day after sign-up, between 10:00 AM and 7:00 PM. If nobody picks up, it goes again after 90 minutes, up to 3 tries in all. Calls go one at a time, at least 5 minutes apart. After a rejected KYC the same time is counted from the rejection.',
    ]);

    switchVerificationCallsOn('-1 day');
    VerificationCalls::saveSettings(['timing' => 'next_day', 'delay_minutes' => 0, 'next_day_at' => '11:30', 'attempts' => 1, 'retry_minutes' => 60]);

    expect(VerificationCalls::rule())->toMatchArray(['on' => true, 'when' => 'the day after sign-up at 11:30 AM'])
        ->and(VerificationCalls::rule()['text'])->toContain('It is tried once.');
});

it('shows the call time on every admin page that lists people', function () {
    $this->withoutVite();
    switchVerificationCallsOn('-3 days');
    $worker = unverifiedKarigar(['created_at' => now()->subHours(3)]);
    $hirer = unverifiedHirer();
    $rejected = unverifiedKarigar(['phone' => '9876500071']);
    $rejected->kyc()->create(['aadhaar_number' => '123412341234', 'status' => KycStatus::Rejected, 'remarks' => 'Blurry', 'reviewed_at' => now()]);

    $goes = fn (?string $label) => str_starts_with((string) $label, 'Call goes on ');
    $this->actingAs($this->admin);

    $this->get('/admin/verification-calls')->assertInertia(fn ($page) => $page
        ->where('rule.on', true)->where('rule.when', '1 day after sign-up')
        ->where('accounts.data', fn ($rows) => $rows->every(fn ($row) => $goes($row['next_call']['label']))));
    $this->get('/admin/karigars')->assertInertia(fn ($page) => $page
        ->where('callRule.on', true)
        ->where('workers.data', fn ($rows) => $rows->every(fn ($row) => $goes($row['ai_call']['next']))));
    $this->get('/admin/employers')->assertInertia(fn ($page) => $page
        ->where('callRule.on', true)->where('employers.data.0.ai_call.next', $goes));
    $this->get('/admin/kyc?status=rejected')->assertInertia(fn ($page) => $page
        ->where('callRule.on', true)->where('documents.data.0.next_call', $goes));
    $this->get("/admin/karigars/{$worker->id}")->assertInertia(fn ($page) => $page->where('kyc_call.label', $goes));
    $this->get("/admin/employers/{$hirer->id}")->assertInertia(fn ($page) => $page->where('kyc_call.label', $goes));

    // Nothing is said about calls while KYC itself is switched off.
    Setting::set('kyc_verification_enabled', '0');
    $this->get('/admin/karigars')->assertInertia(fn ($page) => $page->where('callRule', null));
    $this->get("/admin/karigars/{$worker->id}")->assertInertia(fn ($page) => $page->where('kyc_call', null));
});

it('shows the morning the call really goes, when the planned time is outside calling hours', function () {
    config(['screening.window.start' => '10:00', 'screening.window.end' => '19:00']);
    // 9:30 PM in India: a day later is 9:30 PM again, when nobody is rung.
    $this->travelTo(CarbonImmutable::parse('2026-12-26 21:30', 'Asia/Kolkata'));
    switchVerificationCallsOn('-1 hour');
    $worker = unverifiedKarigar(['created_at' => now()]);

    expect(app(VerificationCalls::class)->nextCallFor($worker)['label'])->toBe('Call goes on 28 Dec 2026, 10:00 AM');
});

it('asks for the person who signed up when the account has no real name yet', function () {
    $script = VerificationCallScript::for(unverifiedKarigar(['name' => 'Karigar 0873']), VerificationCall::STATE_NOT_STARTED);
    $question = 'क्या मेरी बात उन्हीं से हो रही है जिन्होंने Super Karigar पर account बनाया था?';

    // Once in the greeting, once for when the answer was not heard.
    expect($script->greeting)->toContain($question)->not->toContain('0873')
        ->and($script->instructions)->toContain($question)->not->toContain('0873');
});

it('rings no karigar who switched work off by itself, and books them again when they are back', function () {
    switchVerificationCallsOn('-3 days');
    $calls = app(VerificationCalls::class);
    $worker = unverifiedKarigar(['created_at' => now()->subHours(3)]);

    expect($calls->run()['booked'])->toBe(1);

    // Switched off after the call was booked: the next sweep drops it and books no other.
    $worker->workerProfile->update(['available' => false]);
    expect($calls->nextCallFor($worker->fresh())['state'])->toBe('unavailable')
        ->and($calls->run())->toBe(['booked' => 0, 'placed' => 0])
        ->and(VerificationCall::sole())->status->toBe(ScreeningCallStatus::Cancelled)->failure_reason->toBe('worker_unavailable');
    $this->actingAs($this->admin)->get('/admin/verification-calls')
        ->assertInertia(fn ($page) => $page->where('accounts.data.0.next_call.state', 'unavailable'));

    // Back again: booked like before.
    $worker->workerProfile->update(['available' => true]);
    expect($calls->nextCallFor($worker->fresh())['state'])->toBe('planned')
        ->and($calls->run()['booked'])->toBe(1)
        ->and($calls->run()['booked'])->toBe(0);

    // Switched off right before it rings: checked once more when dialling.
    $worker->workerProfile->update(['available' => false]);
    $booked = VerificationCall::where('status', ScreeningCallStatus::Scheduled)->sole();
    expect($calls->place($booked)->failure_reason)->toBe('worker_unavailable');

    // An admin can still ring them by hand.
    expect($calls->call($worker->fresh(), 'admin', $this->admin)?->status)->toBe(ScreeningCallStatus::Dialing);
});

it('leaves a rejected karigar alone while they are not available', function () {
    switchVerificationCallsOn('-10 days');
    $calls = app(VerificationCalls::class);
    $worker = unverifiedKarigar(['created_at' => now()->subDays(5)]);
    $worker->kyc()->create(['aadhaar_number' => '123412341234', 'status' => KycStatus::Rejected, 'remarks' => 'Blurry', 'reviewed_at' => now()->subHours(2)]);

    expect($calls->run()['booked'])->toBe(1);
    $worker->workerProfile->update(['available' => false]);
    expect($calls->run()['booked'])->toBe(0);
    $worker->workerProfile->update(['available' => true]);
    expect($calls->run()['booked'])->toBe(1);
});

it('books a night of sign-ups five minutes apart, not all at 10:00', function () {
    config(['screening.window.start' => '10:00', 'screening.window.end' => '10:12']);
    $this->travelTo(now('Asia/Kolkata')->setTime(22, 0));
    switchVerificationCallsOn('-1 hour');
    VerificationCalls::saveSettings([...VerificationCalls::settings(), 'timing' => 'instant']);

    foreach (range(1, 4) as $n) {
        unverifiedKarigar(['phone' => '987650010'.$n]);
    }
    app(VerificationCalls::class)->run();

    // Three fit before closing time; the fourth goes the next morning.
    expect(VerificationCall::orderBy('scheduled_at')->get()->map(fn ($c) => $c->scheduled_at->timezone('Asia/Kolkata')->format('H:i'))->all())
        ->toBe(['10:00', '10:05', '10:10', '10:00'])
        ->and(VerificationCall::orderByDesc('scheduled_at')->first()->scheduled_at->diffInHours(VerificationCall::orderBy('scheduled_at')->first()->scheduled_at, true))->toBe(24.0);
});

it('moves calls already booked on one time apart, and dials one at a time', function () {
    $at = now()->addHour()->startOfMinute();
    $calls = collect(range(1, 3))->map(fn ($n) => VerificationCall::create([
        'user_id' => unverifiedKarigar(['phone' => '987650020'.$n])->id, 'kyc_state' => 'not_started', 'source' => 'auto', 'provider' => 'stub',
        'status' => ScreeningCallStatus::Scheduled, 'attempt' => 1, 'scheduled_at' => $at,
    ]));
    $service = app(VerificationCalls::class);
    $service->run();

    expect($calls->map(fn ($c) => (int) $at->diffInMinutes($c->refresh()->scheduled_at))->all())->toBe([0, 5, 10]);

    // All three are due, yet only one rings until it is over.
    $this->travelTo($at->copy()->addMinutes(11));
    expect($service->run()['placed'])->toBe(1)
        ->and($service->run()['placed'])->toBe(0)
        ->and($calls->map(fn ($c) => $c->refresh()->status)->all())
        ->toBe([ScreeningCallStatus::Dialing, ScreeningCallStatus::Scheduled, ScreeningCallStatus::Scheduled]);

    $this->postJson('/api/v1/webhooks/screening-call', ['call_id' => $calls[0]->provider_call_id, 'status' => 'completed'], ['X-Screening-Signature' => 'test-secret'])->assertOk();
    expect($service->run()['placed'])->toBe(1)
        ->and($calls[1]->refresh()->status)->toBe(ScreeningCallStatus::Dialing);

    // A report that never comes holds the next one up for ten minutes only.
    $this->travel(11)->minutes();
    expect($service->run()['placed'])->toBe(1);
});

it('rings again later when the voice server is down, instead of giving the person up', function () {
    $this->mock(VoiceAgent::class, function ($agent) {
        $agent->shouldReceive('configured')->andReturn(true);
        $agent->shouldReceive('name')->andReturn('livekit');
        $agent->shouldReceive('placeScript')->andThrow(new RuntimeException('LiveKit failed (503)'));
    });
    $karigar = unverifiedKarigar();

    // The admin is told, rather than "Calling now".
    $this->actingAs($this->admin)->post("/admin/verification-calls/{$karigar->id}")
        ->assertSessionHas('toast', fn (array $toast) => $toast['type'] === 'error' && str_contains($toast['message'], 'was not rung'));

    [$failed, $retry] = VerificationCall::orderBy('id')->get();
    expect($failed)->status->toBe(ScreeningCallStatus::Failed)->failure_reason->toBe('dial_failed')
        ->and($retry)->status->toBe(ScreeningCallStatus::Scheduled)->attempt->toBe(2)->source->toBe('retry')
        ->and($retry->scheduled_at->isFuture())->toBeTrue();
});

it('closes a call whose result never came, and rings again only if nobody had picked up', function () {
    $service = app(VerificationCalls::class);
    $unanswered = $service->call(unverifiedKarigar(), 'admin', $this->admin);
    $unanswered->refresh();
    $this->travel(5)->minutes();
    $service->run();
    // Still within the time a call can take.
    expect($unanswered->refresh()->status)->toBe(ScreeningCallStatus::Dialing);

    $this->travel(6)->minutes();
    $service->run();
    expect($unanswered->refresh())->status->toBe(ScreeningCallStatus::Failed)->failure_reason->toBe('no_report')
        ->and(VerificationCall::where('user_id', $unanswered->user_id)->where('source', 'retry')->sole()->attempt)->toBe(2);

    $talked = $service->call(unverifiedKarigar(['phone' => '9876500602']), 'admin', $this->admin);
    $this->postJson('/api/v1/webhooks/screening-call', ['call_id' => $talked->provider_call_id, 'status' => 'in_progress'], ['X-Screening-Signature' => 'test-secret'])->assertOk();
    $this->travel(11)->minutes();
    $service->run();
    expect($talked->refresh()->status)->toBe(ScreeningCallStatus::Failed)
        ->and(VerificationCall::where('user_id', $talked->user_id)->count())->toBe(1)
        // Not blocked for good: an admin can ring them.
        ->and($service->blocker($talked->user->fresh()))->toBeNull();
});

it('takes a voicemail for a missed call and rings again', function () {
    $call = app(VerificationCalls::class)->call(unverifiedKarigar(), 'admin', $this->admin);

    $this->postJson('/api/v1/webhooks/screening-call', [
        'call_id' => $call->provider_call_id, 'status' => 'no_answer', 'failure_reason' => 'voicemail',
        'transcript' => 'user: Please leave a message after the tone.', 'duration_seconds' => 9,
    ], ['X-Screening-Signature' => 'test-secret'])->assertOk();

    expect($call->refresh())->status->toBe(ScreeningCallStatus::NoAnswer)->failure_reason->toBe('voicemail')->outcome->toBeNull()
        ->and(VerificationCall::whereKeyNot($call->id)->sole())->attempt->toBe(2)->status->toBe(ScreeningCallStatus::Scheduled);
});

it('counts a phone nobody answered as not picked up, not as a failure of ours', function (string $said, ScreeningCallStatus $status, string $reason) {
    $result = app(LiveKitVoiceAgent::class)->parseWebhook(['call_id' => 'screening-kyc-1-x', 'status' => 'failed', 'failure_reason' => $said]);

    expect($result)->status->toBe($status)->failureReason->toBe($reason);
})->with([
    ['Busy Here', ScreeningCallStatus::Busy, 'busy'],
    ['Decline', ScreeningCallStatus::Busy, 'declined'],
    ['Temporarily Unavailable', ScreeningCallStatus::NoAnswer, 'no_answer'],
    ['Temporary Unavailable', ScreeningCallStatus::NoAnswer, 'no_answer'],
    ['Request Terminated', ScreeningCallStatus::NoAnswer, 'no_answer'],
    ['Request Timeout', ScreeningCallStatus::NoAnswer, 'no_answer'],
    ['sip request timed out', ScreeningCallStatus::NoAnswer, 'no_answer'],
    // The carrier's trouble, a wrong number, or the agent's own fault stay failures.
    ['Service Unavailable', ScreeningCallStatus::Failed, 'Service Unavailable'],
    ['Not Found', ScreeningCallStatus::Failed, 'Not Found'],
    ['agent_error: speech connection rejected', ScreeningCallStatus::Failed, 'agent_error: speech connection rejected'],
]);

it('puts an admin Call now next in line when somebody is on the line', function () {
    $service = app(VerificationCalls::class);
    $first = $service->call(unverifiedKarigar(), 'admin', $this->admin);
    $booked = $service->call(unverifiedKarigar(['phone' => '9876500302']), 'auto');
    $admin = $service->call(unverifiedKarigar(['phone' => '9876500303']), 'admin', $this->admin);

    expect($first->status)->toBe(ScreeningCallStatus::Dialing)
        ->and($booked->status)->toBe(ScreeningCallStatus::Scheduled)
        ->and($admin->status)->toBe(ScreeningCallStatus::Scheduled);

    $first->update(['status' => ScreeningCallStatus::Completed]);
    $this->travel(6)->minutes();
    $service->run();

    expect($admin->refresh()->status)->toBe(ScreeningCallStatus::Dialing)
        ->and($booked->refresh()->status)->toBe(ScreeningCallStatus::Scheduled);
});

it('books the earlier sign-ups too once the admin includes them, after the new ones', function () {
    config(['screening.window.start' => '10:00', 'screening.window.end' => '19:00']);
    $this->travelTo(now('Asia/Kolkata')->setTime(20, 0));
    switchVerificationCallsOn('-2 days');
    $older = unverifiedKarigar(['phone' => '9876500401', 'created_at' => now()->subDays(9)]);
    $olderDone = unverifiedKarigar(['phone' => '9876500402', 'created_at' => now()->subDays(9)]);
    $olderDone->kyc()->create(['aadhaar_number' => '123412341234', 'status' => KycStatus::Verified]);
    $new = unverifiedKarigar(['phone' => '9876500403', 'created_at' => now()->subDays(1)]);
    $calls = app(VerificationCalls::class);

    expect($calls->run()['booked'])->toBe(1)
        ->and($calls->nextCallFor($older->fresh())['state'])->toBe('by_hand');

    $this->actingAs($this->admin)->patch('/admin/verification-calls/settings', [
        'enabled' => true, 'include_older' => true, 'timing' => 'delay', 'delay_minutes' => 1440, 'next_day_at' => '10:00', 'attempts' => 3, 'retry_minutes' => 90,
    ])->assertSessionHasNoErrors();

    expect($calls->nextCallFor($older->fresh())['state'])->toBe('planned')
        ->and($calls->run()['booked'])->toBe(1)
        ->and($calls->run()['booked'])->toBe(0);

    $time = fn (User $user) => VerificationCall::where('user_id', $user->id)->sole()->scheduled_at->timezone('Asia/Kolkata')->format('H:i');
    expect($time($new))->toBe('10:00')
        ->and($time($older))->toBe('10:05')
        ->and(VerificationCall::where('user_id', $olderDone->id)->exists())->toBeFalse();
});

it('waits while any other AI call is on the number, and lets employers go first', function () {
    $employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $worker = unverifiedKarigar(['phone' => '9876500501']);
    $job = $employer->jobListings()->create(['title' => 'Tailor', 'description' => 'Stitching', 'city' => 'Jaipur', 'status' => 'active']);
    $application = $job->applications()->create(['worker_id' => $worker->id, 'status' => 'pending']);
    $screening = ScreeningCall::create([
        'job_application_id' => $application->id, 'worker_id' => $worker->id, 'provider' => 'stub',
        'status' => ScreeningCallStatus::InProgress, 'attempt' => 1, 'started_at' => now(),
    ]);
    $service = app(VerificationCalls::class);
    $kyc = $service->call(unverifiedKarigar(['phone' => '9876500502']), 'admin', $this->admin);

    expect($kyc->status)->toBe(ScreeningCallStatus::Scheduled);

    // Over, but the employer's next call is due: that one goes first.
    $screening->update(['status' => ScreeningCallStatus::Scheduled, 'scheduled_at' => now()]);
    expect($service->run()['placed'])->toBe(0);

    $screening->update(['status' => ScreeningCallStatus::Completed]);
    expect($service->run()['placed'])->toBe(1)
        ->and($kyc->refresh()->status)->toBe(ScreeningCallStatus::Dialing);
});

function finishedKycCall(array $attributes = []): VerificationCall
{
    return VerificationCall::create([
        'user_id' => unverifiedKarigar(['phone' => '98765'.fake()->unique()->numerify('#####')])->id, 'kyc_state' => 'not_started', 'source' => 'auto',
        'provider' => 'stub', 'provider_call_id' => fake()->unique()->uuid(), 'status' => ScreeningCallStatus::Dialing, 'attempt' => 1, 'started_at' => now(), ...$attributes,
    ]);
}

function aiAnswers(array $answer): void
{
    config(['services.ai.key' => 'k', 'services.ai.provider' => 'openai-compatible', 'services.ai.base_url' => 'https://ai.test']);
    Http::fake(['ai.test/*' => Http::response(['choices' => [['message' => ['content' => json_encode($answer)]]]])]);
}

it('says whether a call went well and what stops them, without sending numbers to the AI', function () {
    aiAnswers(['response' => 'negative', 'problems' => ['no_trust', 'made_up']]);
    $call = finishedKycCall();

    $this->postJson('/api/v1/webhooks/screening-call', [
        'call_id' => $call->provider_call_id, 'status' => 'completed', 'outcome' => 'needs_help',
        'summary' => 'Afraid to share Aadhaar.', 'transcript' => 'user: मेरा आधार 2341 2341 2346 है, डर लगता है', 'duration_seconds' => 60,
    ], ['X-Screening-Signature' => 'test-secret'])->assertOk();

    expect($call->refresh()->response)->toBe('negative')->and($call->problems)->toBe(['no_trust']);
    Http::assertSent(fn ($request) => ! str_contains($request->body(), '2346') && str_contains($request->body(), '[number]'));

    $this->actingAs($this->admin)->get('/admin/verification-calls?tab=analysis')->assertInertia(fn ($page) => $page
        ->where('analysis.responses.negative', 1)->where('analysis.problems.0.count', 1)->where('analysis.talked', 1)->where('analysis.sent_kyc', 0));
    $this->get('/admin/verification-calls?tab=calls&result=negative')->assertInertia(fn ($page) => $page->has('calls.data', 1));
    $this->get('/admin/verification-calls?tab=calls&result=positive')->assertInertia(fn ($page) => $page->has('calls.data', 0));
});

it('goes by the outcome when no AI is set up', function () {
    config(['services.ai.key' => '']);
    $call = finishedKycCall();

    $this->postJson('/api/v1/webhooks/screening-call', [
        'call_id' => $call->provider_call_id, 'status' => 'completed', 'outcome' => 'will_verify', 'transcript' => 'user: हाँ',
    ], ['X-Screening-Signature' => 'test-secret'])->assertOk();

    expect($call->refresh()->response)->toBe('positive');
});

it('counts who sent their KYC after the call, and writes the AI report', function () {
    $call = finishedKycCall(['status' => ScreeningCallStatus::Completed, 'summary' => 'Will do it.', 'started_at' => now()->subHour()]);
    $call->user->kyc()->create(['aadhaar_number' => '123412341234', 'status' => KycStatus::Pending]);
    aiAnswers(['overview' => 'Most agree.', 'problems' => [['title' => 'DigiLocker OTP', 'calls' => 1, 'fix' => 'Show a video.']], 'do_first' => 'Add the video.']);

    $this->actingAs($this->admin)->post('/admin/verification-calls/report')->assertSessionHas('toast.type', 'success');
    $this->get('/admin/verification-calls?tab=analysis')->assertInertia(fn ($page) => $page
        ->where('analysis.sent_kyc', 1)->where('analysis.report.overview', 'Most agree.')->where('analysis.report.problems.0.fix', 'Show a video.'));
});

it('says so when the AI report fails, and keeps the old one', function () {
    finishedKycCall(['status' => ScreeningCallStatus::Completed, 'summary' => 'Will do it.']);
    config(['services.ai.key' => 'k', 'services.ai.provider' => 'openai-compatible', 'services.ai.base_url' => 'https://ai.test']);
    Http::fake(['ai.test/*' => Http::response('down', 500)]);

    $this->actingAs($this->admin)->post('/admin/verification-calls/report')->assertSessionHas('toast.type', 'error');
});

it('keeps the audio of a KYC call for the admin only, and deletes it with the account', function () {
    Storage::fake('private');
    $call = finishedKycCall();

    $this->post('/api/v1/webhooks/screening-call/recording', [
        'call_id' => $call->provider_call_id,
        'recording' => UploadedFile::fake()->create('call.mp3', 200, 'audio/mpeg'),
    ], ['X-Screening-Signature' => 'test-secret', 'Accept' => 'application/json'])->assertOk()->assertJsonPath('handled', true);

    $path = $call->refresh()->recording_path;
    Storage::disk('private')->assertExists($path);

    $url = "/admin/verification-calls/calls/{$call->id}/recording";
    $this->get($url)->assertRedirect();
    $this->actingAs($call->user)->get($url)->assertForbidden();
    $this->actingAs($this->admin)->get($url)->assertOk()->assertHeader('Content-Type', 'audio/mpeg');
    $this->get('/admin/verification-calls?tab=calls')->assertInertia(fn ($page) => $page->where('calls.data.0.recording_url', url($url)));

    app(AccountDeletion::class)->delete($call->user);
    Storage::disk('private')->assertMissing($path);
    expect(is_file(storage_path("app/recording-cache/kyc-{$call->id}.mp3")))->toBeFalse();
});

it('calls back somebody who was told "I will call you later"', function () {
    $call = app(VerificationCalls::class)->call(unverifiedKarigar(), 'admin', $this->admin);

    $this->postJson('/api/v1/webhooks/screening-call', [
        'call_id' => $call->provider_call_id,
        'status' => 'completed',
        'outcome' => 'callback_later',
        'transcript' => "assistant: नमस्ते\nuser: अभी busy हूँ",
    ], ['X-Screening-Signature' => 'test-secret'])->assertOk();

    $next = VerificationCall::whereKeyNot($call->id)->sole();
    expect($next->status)->toBe(ScreeningCallStatus::Scheduled)->and($next->attempt)->toBe(2);
});

it('answers a network problem as one, for karigars and employers', function () {
    foreach ([unverifiedKarigar(), unverifiedHirer()] as $user) {
        expect(VerificationCallScript::for($user, 'not_started')->instructions)->toContain('अभी network नहीं आ रहा');
    }
});

it('shows the answer, the audio and every call on the Karigars list', function () {
    $user = unverifiedKarigar();
    $other = unverifiedKarigar(['phone' => '9876500012']);
    $row = ['kyc_state' => 'not_started', 'source' => 'auto', 'provider' => 'stub'];
    $made = $user->verificationCalls()->create([...$row, 'status' => 'completed', 'outcome' => 'callback_later', 'response' => 'neutral', 'transcript' => 'user: later', 'recording_path' => 'x.mp3', 'duration_seconds' => 126, 'started_at' => now()->subHour()]);
    $user->verificationCalls()->create([...$row, 'status' => 'scheduled', 'attempt' => 2, 'scheduled_at' => now()->addHour()]);
    $this->actingAs($this->admin);

    // The next try is booked: how the last call went still shows.
    $this->get('/admin/karigars?call=neutral')->assertInertia(fn ($page) => $page
        ->where('callCounts', fn ($n) => $n[''] === 2 && $n['neutral'] === 1 && $n['positive'] === 0 && $n['answered'] === 1 && $n['booked'] === 1 && $n['not_called'] === 1)
        ->has('workers.data', 1)
        ->where('workers.data.0.id', $user->id)
        ->where('workers.data.0.ai_call', fn ($call) => $call['label'] === 'Picked up' && $call['response'] === 'neutral'
            && $call['seconds'] === 126 && $call['audio'] && $call['open'] && $call['next'] !== null));
    $this->get('/admin/karigars?call=answered')->assertInertia(fn ($page) => $page->has('workers.data', 1));
    $this->get('/admin/karigars?call=positive')->assertInertia(fn ($page) => $page->has('workers.data', 0));
    $this->get('/admin/karigars?call=not_called')->assertInertia(fn ($page) => $page->has('workers.data', 1)->where('workers.data.0.id', $other->id)->where('workers.data.0.ai_call.open', false));

    $this->getJson("/admin/verification-calls/{$user->id}/history")->assertOk()
        ->assertJsonCount(2, 'calls')
        ->assertJsonPath('calls.1.id', $made->id)
        ->assertJsonPath('calls.1.transcript', 'user: later')
        ->assertJsonPath('calls.1.recording_url', route('admin.verification-calls.recording', $made));

    $this->actingAs($user)->getJson("/admin/verification-calls/{$user->id}/history")->assertForbidden();
});

it('lists the calls made above the booked ones, however late they were booked', function () {
    $user = unverifiedKarigar();
    $row = ['kyc_state' => 'not_started', 'source' => 'auto', 'provider' => 'stub'];
    $older = $user->verificationCalls()->create([...$row, 'status' => 'busy', 'started_at' => now()->subHours(2)]);
    $newer = $user->verificationCalls()->create([...$row, 'status' => 'completed', 'started_at' => now()->subHour()]);
    $far = $user->verificationCalls()->create([...$row, 'status' => 'scheduled', 'scheduled_at' => now()->addHours(3)]);
    $soon = $user->verificationCalls()->create([...$row, 'status' => 'scheduled', 'scheduled_at' => now()->addHour()]);
    $live = $user->verificationCalls()->create([...$row, 'status' => 'dialing', 'started_at' => now()]);

    $this->actingAs($this->admin)->get('/admin/verification-calls?tab=calls')->assertInertia(fn ($page) => $page
        ->where('calls.data', fn ($rows) => collect($rows)->pluck('id')->all() === [$live->id, $newer->id, $older->id, $soon->id, $far->id]));
});

it('shows who is on the line, who is next and the calls of today on the live board', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-28 11:00', 'Asia/Kolkata'));
    $user = unverifiedKarigar(['name' => 'Savita']);
    $row = ['kyc_state' => 'not_started', 'source' => 'auto', 'provider' => 'stub'];
    $made = $user->verificationCalls()->create([...$row, 'status' => 'completed', 'response' => 'positive', 'duration_seconds' => 90, 'started_at' => now()->subHour()]);
    $user->verificationCalls()->create([...$row, 'status' => 'busy', 'started_at' => now()->subDay()]);
    $late = $user->verificationCalls()->create([...$row, 'status' => 'scheduled', 'scheduled_at' => now()->addDay()]);
    $soon = $user->verificationCalls()->create([...$row, 'status' => 'scheduled', 'attempt' => 2, 'scheduled_at' => now()->addMinutes(5)]);

    $this->actingAs($this->admin)->getJson('/admin/verification-calls/board')->assertOk()
        ->assertJsonPath('live', null)
        ->assertJsonPath('next.0.id', $soon->id)
        ->assertJsonPath('next.0.user.name', 'Savita')
        ->assertJsonPath('next.0.city', 'Jaipur')
        ->assertJsonPath('next.1.id', $late->id)
        ->assertJsonPath('booked', 2)
        // Yesterday's and tomorrow's are not on today's strip.
        ->assertJsonCount(2, 'today')
        ->assertJsonPath('today.0.id', $made->id)
        ->assertJsonPath('today.0.result', 'positive')
        ->assertJsonPath('today.1.result', 'booked');

    $soon->update(['status' => 'dialing', 'started_at' => now()]);
    $this->getJson('/admin/verification-calls/board')->assertJsonPath('live.id', $soon->id)->assertJsonPath('next.0.id', $late->id);

    // Booked calls are not "called": one person, three calls made, two of them today.
    $this->get('/admin/verification-calls')->assertInertia(fn ($page) => $page
        ->where('summary.people', 1)->where('summary.calls', 3)->where('summary.today', 2));

    $this->actingAs(roleAdmin(['directory' => 'view']))->getJson('/admin/verification-calls/board')->assertForbidden();
    $this->actingAs($user)->getJson('/admin/verification-calls/board')->assertForbidden();
});

it('lists the karigars with a booked call in the order they are rung', function () {
    $row = ['kyc_state' => 'not_started', 'source' => 'auto', 'provider' => 'stub', 'status' => 'scheduled'];
    $second = unverifiedKarigar();
    $first = unverifiedKarigar(['phone' => '9876500012']);
    $second->verificationCalls()->create([...$row, 'scheduled_at' => now()->addHours(2)]);
    $first->verificationCalls()->create([...$row, 'scheduled_at' => now()->addHour()]);
    unverifiedKarigar(['phone' => '9876500013']);

    $this->actingAs($this->admin)->get('/admin/karigars?call=booked')->assertInertia(fn ($page) => $page
        ->where('workers.data', fn ($rows) => collect($rows)->pluck('id')->all() === [$first->id, $second->id]));
});

it('tells a karigar who left sign-up halfway to fill it in before the KYC', function () {
    $unfinished = unverifiedKarigar(['name' => 'Karigar 8379']);
    $done = unverifiedKarigar(['phone' => '9876500012']);
    $done->workerProfile->update(['city' => 'Jaipur', 'state' => 'Rajasthan', 'skills' => ['Tailor']]);
    $said = fn ($user) => VerificationCallScript::for($user->fresh(), 'not_started')->instructions;

    expect($said($unfinished))->toContain('आपका नाम, शहर और काम पूछे')->toContain('b. "अब Home पर KYC वाले card')->toContain('menu में KYC Verification खोल लीजिए')
        ->and($said($done))->not->toContain('आपका नाम, शहर और काम पूछे')->toContain('a. "सबसे पहले Super Karigar का app खोलिए। Home पर')
        ->and($said($done))->toContain('ठीक है। मैं बाद में call करूँगी')->toContain('मैं उन्हें बता दूँगी');
});

it('keeps a talk without a clear answer apart from Neutral on the live board', function () {
    unverifiedKarigar()->verificationCalls()->create(['kyc_state' => 'not_started', 'source' => 'auto', 'provider' => 'stub', 'status' => 'completed', 'outcome' => 'unclear', 'started_at' => now()]);

    $this->actingAs($this->admin)->getJson('/admin/verification-calls/board')->assertJsonPath('today.0.result', 'unclear');
});

it('rings again after a voicemail or silence, but not after a wrong number or a refusal', function (string $outcome, int $calls) {
    $call = app(VerificationCalls::class)->call(unverifiedKarigar(), 'admin', $this->admin);

    $this->postJson('/api/v1/webhooks/screening-call', [
        'call_id' => $call->provider_call_id, 'status' => 'completed', 'outcome' => $outcome, 'transcript' => 'assistant: नमस्ते',
    ], ['X-Screening-Signature' => 'test-secret'])->assertOk();

    expect($call->fresh()->outcome)->toBe($outcome)->and(VerificationCall::count())->toBe($calls);
})->with([['unclear', 2], ['wrong_number', 1], ['not_interested', 1], ['will_verify', 1]]);

it('asks now or later before the steps, and answers a karigar who does not trust the app', function () {
    $said = VerificationCallScript::for(unverifiedKarigar(), 'not_started')->instructions;
    $hirer = VerificationCallScript::for(unverifiedHirer(), 'not_started')->instructions;

    expect($said)->toContain('आप अभी मेरे साथ app में करेंगे, या बाद में?')->toContain('नाम, शहर और काम पूछे, तो भर दीजिए।')->toContain('Allow दबा दीजिए')->toContain('आपकी चिंता सही है')
        ->and($hirer)->toContain('मैं छोटे में बता देती हूँ')->toContain('आपकी चिंता सही है')->not->toContain('नाम, शहर और काम पूछे');
});
