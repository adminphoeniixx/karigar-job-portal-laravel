<?php

namespace App\Http\Controllers\Api\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\UserResource;
use App\Models\User;
use App\Services\Msg91Service;
use App\Support\OtpGuard;
use App\Support\RequiredLocation;
use App\Support\SecurityLog;
use App\Support\WorkerSetup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Mobile OTP authentication for the worker app. Reuses the same MSG91 flow
 * as the web PhoneOtpController, but returns a Sanctum token instead of
 * starting a cookie session.
 */
class OtpAuthController extends Controller
{
    private const PHONE_RULE = ['required', 'string', 'regex:/^[6-9][0-9]{9}$/'];

    /**
     * Send (or resend) an OTP to the given mobile number.
     */
    public function send(Request $request, Msg91Service $msg91): JsonResponse
    {
        OtpGuard::answerIn($request);

        $data = $request->validate([
            'phone' => self::PHONE_RULE,
        ], ['phone.regex' => __('Enter a valid 10-digit mobile number.')]);

        $key = 'otp-send:'.$data['phone'].':'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 3)) {

            SecurityLog::record(SecurityLog::OTP_SEND_BLOCKED, ['limit' => 'number_and_ip'], $data['phone'], $request);

            throw ValidationException::withMessages([
                'phone' => OtpGuard::waitMessage(RateLimiter::availableIn($key)),
            ]);
        }

        // Caps that hold whatever number or IP is used (OtpGuard).
        if ($wait = OtpGuard::sendBlockedFor($data['phone'], $request->ip())) {
            SecurityLog::record(SecurityLog::OTP_SEND_BLOCKED, ['limit' => 'number_or_ip'], $data['phone'], $request);

            throw ValidationException::withMessages(['phone' => OtpGuard::waitMessage($wait)]);
        }

        RateLimiter::hit($key, 60);
        OtpGuard::sent($data['phone'], $request->ip());

        $result = $msg91->sendOtp($data['phone']);

        if (! $result['status']) {
            throw ValidationException::withMessages(['phone' => $result['message']]);
        }

        return response()->json([
            'message' => $result['message'],
            'cooldown' => 30,
        ]);
    }

    /**
     * Verify the OTP; issue an API token — registering the account first if
     * this is the number's first login.
     */
    public function verify(Request $request, Msg91Service $msg91): JsonResponse
    {
        OtpGuard::answerIn($request);

        $data = $request->validate([
            'phone' => self::PHONE_RULE,
            'otp' => ['required', 'digits:4'],
            'role' => ['required', 'in:worker,employer'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ], ['phone.regex' => __('Enter a valid 10-digit mobile number.')]);

        $key = 'otp-verify:'.$data['phone'].':'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {

            SecurityLog::record(SecurityLog::OTP_VERIFY_BLOCKED, ['limit' => 'number_and_ip'], $data['phone'], $request);

            throw ValidationException::withMessages([
                'otp' => OtpGuard::waitMessage(RateLimiter::availableIn($key)),
            ]);
        }

        // A number locked after too many wrong codes, from any IP (OtpGuard).
        if ($wait = OtpGuard::verifyBlockedFor($data['phone'])) {
            SecurityLog::record(SecurityLog::OTP_VERIFY_BLOCKED, ['limit' => 'number_locked'], $data['phone'], $request);

            throw ValidationException::withMessages(['otp' => OtpGuard::waitMessage($wait)]);
        }

        RateLimiter::hit($key, 60);

        $result = $msg91->verifyOtp($data['phone'], $data['otp']);

        if (! $result['status']) {
            OtpGuard::wrongCode($data['phone'], $data['otp']);

            throw ValidationException::withMessages(['otp' => $result['message']]);
        }

        RateLimiter::clear($key);
        OtpGuard::signedIn($data['phone']);

        $user = User::where('phone', $data['phone'])->first();
        $isNew = false;

        // A phone code alone would skip an admin's password and two-factor code.
        if ($user?->isAdmin()) {
            throw ValidationException::withMessages(['otp' => __('This number belongs to an admin account. Admins sign in with their email and password.')]);
        }

        // One number, one account: signed in to the other side's app, every
        // screen after this would be refused.
        if ($user !== null && $user->role->value !== $data['role']) {
            throw ValidationException::withMessages(['otp' => __($user->isWorker() ? 'otp.karigar_number' : 'otp.employer_number')]);
        }

        if (! $user) {
            $isNew = true;
            $user = User::create([
                'name' => UserRole::from($data['role'])->autoName($data['phone']),
                'email' => $data['phone'].'@phone.karigar',
                'phone' => $data['phone'],
                'password' => Hash::make(Str::random(40)),
                'role' => $data['role'],
                'email_verified_at' => now(),
            ]);
        }

        abort_if($user->isSuspended(), 403, __('Your account has been suspended.'));

        $token = $user->createToken($data['device_name'] ?? $data['role'].'-app')->plainTextToken;

        // Ensure the matching profile row exists to fill in during registration.
        if ($user->isWorker()) {
            $user->workerProfile()->firstOrCreate([]);
        } elseif ($user->isEmployer()) {
            $user->employerProfile()->firstOrCreate([]);
        }

        return response()->json([
            'token' => $token,
            'is_new' => $isNew,
            // Into the sign-up form: new accounts, and karigars who left it
            // halfway or before their KYC, its last step.
            'needs_registration' => $isNew || RequiredLocation::signUpUnfinished($user->load('workerProfile')) || WorkerSetup::kycNeeded($user),
            'user' => new UserResource($user->load('workerProfile', 'employerProfile')),
        ]);
    }

    /**
     * Revoke the token used for the current request.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => __('Logged out.')]);
    }

    /**
     * The authenticated user with profile + quick counts for the app shell.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('workerProfile', 'employerProfile');

        return response()->json([
            'user' => new UserResource($user),
            'unread_notifications' => $user->unreadNotifications()->count(),
        ]);
    }
}
