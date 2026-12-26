<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Msg91Service;
use App\Support\OtpGuard;
use App\Support\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PhoneOtpController extends Controller
{
    private const PHONE_RULE = ['required', 'string', 'regex:/^[6-9][0-9]{9}$/'];

    /**
     * The phone + OTP login/register screen for a role.
     */
    public function show(string $role): Response
    {
        return Inertia::render('auth/PhoneOtp', ['role' => $role]);
    }

    /**
     * Send (or resend) an OTP to the given mobile number.
     */
    public function send(Request $request, Msg91Service $msg91): RedirectResponse
    {
        $data = $request->validate([
            'phone' => self::PHONE_RULE,
        ], ['phone.regex' => __('Enter a valid 10-digit mobile number.')]);

        $key = 'otp-send:'.$data['phone'].':'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 3)) {

            SecurityLog::record(SecurityLog::OTP_SEND_BLOCKED, ['limit' => 'number_and_ip'], $data['phone'], $request);

            return back()->withErrors([
                'phone' => __('Too many OTPs requested. Try again in :seconds seconds.', [
                    'seconds' => RateLimiter::availableIn($key),
                ]),
            ]);
        }

        // Caps that hold whatever number or IP is used (OtpGuard).
        if ($wait = OtpGuard::sendBlockedFor($data['phone'], $request->ip())) {
            SecurityLog::record(SecurityLog::OTP_SEND_BLOCKED, ['limit' => 'number_or_ip'], $data['phone'], $request);

            return back()->withErrors(['phone' => __('Too many OTPs requested. Try again in :seconds seconds.', ['seconds' => $wait])]);
        }

        RateLimiter::hit($key, 60);
        OtpGuard::sent($data['phone'], $request->ip());

        $result = $msg91->sendOtp($data['phone']);

        if (! $result['status']) {
            return back()->withErrors(['phone' => $result['message']]);
        }

        return back()->with('otp_sent', true);
    }

    /**
     * Verify the OTP; log the user in — registering them first if needed.
     */
    public function verify(Request $request, string $role, Msg91Service $msg91): RedirectResponse
    {
        abort_unless(in_array($role, ['worker', 'employer'], true), 404);

        $data = $request->validate([
            'phone' => self::PHONE_RULE,
            'otp' => ['required', 'digits:4'],
        ], ['phone.regex' => __('Enter a valid 10-digit mobile number.')]);

        $key = 'otp-verify:'.$data['phone'].':'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {

            SecurityLog::record(SecurityLog::OTP_VERIFY_BLOCKED, ['limit' => 'number_and_ip'], $data['phone'], $request);

            return back()->withErrors([
                'otp' => __('Too many attempts. Try again in :seconds seconds.', [
                    'seconds' => RateLimiter::availableIn($key),
                ]),
            ]);
        }

        // A number locked after too many wrong codes, from any IP (OtpGuard).
        if ($wait = OtpGuard::verifyBlockedFor($data['phone'])) {
            SecurityLog::record(SecurityLog::OTP_VERIFY_BLOCKED, ['limit' => 'number_locked'], $data['phone'], $request);

            return back()->withErrors(['otp' => __('Too many attempts. Try again in :seconds seconds.', ['seconds' => $wait])]);
        }

        RateLimiter::hit($key, 60);

        $result = $msg91->verifyOtp($data['phone'], $data['otp']);

        if (! $result['status']) {
            OtpGuard::wrongCode($data['phone']);

            return back()->withErrors(['otp' => $result['message']]);
        }

        RateLimiter::clear($key);
        OtpGuard::signedIn($data['phone']);

        $user = User::where('phone', $data['phone'])->first();

        // A phone code alone would skip an admin's password and two-factor code.
        if ($user?->isAdmin()) {
            return back()->withErrors(['otp' => __('This number belongs to an admin account. Admins sign in with their email and password.')]);
        }

        if ($user) {
            Auth::login($user, remember: true);

            return redirect()->intended('/dashboard');
        }

        // First OTP login for this number — register the account, then send
        // them to their profile so they can fill in the rest.
        $user = User::create([
            'name' => UserRole::from($role)->autoName($data['phone']),
            'email' => $data['phone'].'@phone.karigar',
            'phone' => $data['phone'],
            'password' => Hash::make(Str::random(40)),
            'role' => $role,
            'email_verified_at' => now(), // phone is the verified identifier here
        ]);

        Auth::login($user, remember: true);

        // A new employer who pressed "Buy" on /pricing carries on to that
        // checkout; the profile can wait until the plan is paid for.
        if ($role === 'employer' && self::isCheckoutPath($request->session()->get('url.intended'))) {
            return redirect()->intended()->with('toast', [
                'type' => 'success',
                'message' => __('Welcome to Super Karigar! Finish the payment to start your plan.'),
            ]);
        }

        // Both fill in "Set up your profile" first, as in the apps.
        return redirect($role === 'worker' ? '/worker/setup' : '/employer/setup')
            ->with('toast', [
                'type' => 'success',
                'message' => __('Welcome to Super Karigar! Complete your profile to get started.'),
            ]);
    }

    /**
     * The pages "Buy" on /pricing sends a guest to after sign-in.
     */
    private static function isCheckoutPath(mixed $intended): bool
    {
        if (! is_string($intended)) {
            return false;
        }

        $path = '/'.ltrim((string) parse_url($intended, PHP_URL_PATH), '/');

        return $path === '/subscription' || $path === '/employer/ai-credits';
    }
}
