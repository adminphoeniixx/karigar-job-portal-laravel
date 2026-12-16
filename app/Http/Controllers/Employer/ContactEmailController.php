<?php

namespace App\Http\Controllers\Employer;

use App\Http\Controllers\Controller;
use App\Services\ContactEmails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * The website's job form verifies the contact email the same way the app
 * does (Api\Employer\ContactEmailController). Validated by hand: outside
 * /api a failed validate() redirects instead of answering 422.
 */
class ContactEmailController extends Controller
{
    public function send(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), ['email' => ['required', 'email', 'max:255']]);

        if ($validator->fails()) {
            return response()->json(['message' => __('Enter a valid email address.'), 'errors' => $validator->errors()], 422);
        }

        $email = (string) $request->input('email');

        if (ContactEmails::isVerified($request->user(), $email)) {
            return response()->json(['verified' => true, 'message' => __('This email is already verified.')]);
        }

        $wait = ContactEmails::sendCode($request->user(), $email);

        if ($wait > 0) {
            return response()->json([
                'message' => __('A code was just sent. Try again in :seconds seconds.', ['seconds' => $wait]),
                'retry_after' => $wait,
            ], 429);
        }

        return response()->json([
            'verified' => false,
            'message' => __('We sent a 6-digit code to :email.', ['email' => ContactEmails::normalize($email)]),
            'expires_in' => ContactEmails::CODE_MINUTES * 60,
        ]);
    }

    public function verify(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email', 'max:255'],
            'code' => ['required', 'digits:6'],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => __('Enter the 6-digit code.'), 'errors' => $validator->errors()], 422);
        }

        $problem = ContactEmails::verify($request->user(), (string) $request->input('email'), (string) $request->input('code'));

        if ($problem !== null) {
            return response()->json(['message' => $problem, 'errors' => ['code' => [$problem]]], 422);
        }

        return response()->json(['verified' => true, 'message' => __('Email verified.')]);
    }
}
