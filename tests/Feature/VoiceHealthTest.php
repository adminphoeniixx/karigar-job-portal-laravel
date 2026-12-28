<?php

use App\Enums\ScreeningCallStatus;
use App\Enums\UserRole;
use App\Models\Setting;
use App\Models\User;
use App\Models\VerificationCall;
use App\Services\Screening\VoiceHealth;
use App\Services\Verification\VerificationCalls;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    config(['screening.webhook_secret' => 'test-secret', 'screening.window.start' => '10:00', 'screening.window.end' => '19:00']);
    Setting::set('kyc_verification_enabled', '1');
    Setting::set('worker_verification_enabled', '1');
    $this->travelTo(now('Asia/Kolkata')->next('Tuesday')->setTime(11, 0)->utc());
});

function ringable(string $phone): User
{
    $user = User::factory()->create(['role' => UserRole::Worker->value, 'phone' => $phone]);
    $user->workerProfile()->create(['city' => 'Jaipur', 'available' => true, 'spoken_languages' => ['Hindi']]);

    return $user->fresh();
}

function agentSays(VerificationCall $call, array $report): void
{
    test()->postJson('/api/v1/webhooks/screening-call', ['call_id' => $call->provider_call_id, ...$report], ['X-Screening-Signature' => 'test-secret'])
        ->assertOk()->assertJsonPath('handled', true);
}

it('holds every call when the AI has no voice, and goes on by itself once it does', function () {
    $calls = app(VerificationCalls::class);
    $first = $calls->call(ringable('9876500011'));
    agentSays($first, ['status' => 'failed', 'failure_reason' => 'voice_down: 402 Payment Required']);

    // Nobody was rung: the same try, booked again, no second row.
    expect($first->refresh()->status)->toBe(ScreeningCallStatus::Scheduled)
        ->and($first->attempt)->toBe(1)
        ->and($first->failure_reason)->toBeNull()
        ->and($first->scheduled_at->isFuture())->toBeTrue()
        ->and(VerificationCall::count())->toBe(1);

    // "Call now" waits too.
    $second = $calls->call(ringable('9876500012'));
    expect($second->status)->toBe(ScreeningCallStatus::Scheduled);
    $this->travel(5)->minutes();
    expect($calls->run()['placed'])->toBe(0);

    $this->actingAs(superAdmin())->getJson('/admin/verification-calls/board')
        ->assertJsonPath('voice_down.no_credit', true)->assertJsonPath('line_busy', false);

    // Ten minutes on, one call goes to the agent, which tries the voice first.
    $this->travel(VoiceHealth::HOLD_MINUTES)->minutes();
    expect($calls->run()['placed'])->toBe(1);
    $since = VoiceHealth::down()['since'];
    $trying = VerificationCall::where('status', ScreeningCallStatus::Dialing)->sole();
    agentSays($trying, ['status' => 'failed', 'failure_reason' => 'voice_down: 402 Payment Required']);
    expect(VoiceHealth::held())->toBeTrue()->and(VoiceHealth::down()['since']->equalTo($since))->toBeTrue();

    $this->travel(VoiceHealth::HOLD_MINUTES + 1)->minutes();
    $calls->run();
    agentSays(VerificationCall::where('status', ScreeningCallStatus::Dialing)->sole(), ['status' => 'in_progress']);
    expect(VoiceHealth::down())->toBeNull();
    $this->getJson('/admin/verification-calls/board')->assertJsonPath('voice_down', null);
});

it('does not hold calls for an ordinary failure, or call a working voice broken', function () {
    $calls = app(VerificationCalls::class);
    agentSays($call = $calls->call(ringable('9876500011')), ['status' => 'failed', 'failure_reason' => 'Service Unavailable']);

    expect($call->refresh()->status)->toBe(ScreeningCallStatus::Failed)->and(VoiceHealth::down())->toBeNull();
});

it('does not ring after closing time a call that had to wait', function () {
    $calls = app(VerificationCalls::class);
    $call = $calls->call(ringable('9876500011'));
    $call->update(['status' => ScreeningCallStatus::Scheduled, 'scheduled_at' => now(), 'provider_call_id' => null]);

    $this->travelTo(now('Asia/Kolkata')->setTime(21, 0)->utc());
    expect($calls->run()['placed'])->toBe(0);
    $this->travelTo(now('Asia/Kolkata')->addDay()->setTime(10, 1)->utc());
    expect($calls->run()['placed'])->toBe(1);
});
