<?php

namespace App\Http\Controllers\Api\Employer;

use App\Http\Controllers\Controller;
use App\Services\ContactEmails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Verifying the contact email an employer shows on a job post.
 */
class ContactEmailController extends Controller
{
    /**
     * Send a code to the email, unless it is verified already.
     */
    public function send(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);

        if (ContactEmails::isVerified($request->user(), $data['email'])) {
            return response()->json(['verified' => true, 'message' => __('This email is already verified.')]);
        }

        $wait = ContactEmails::sendCode($request->user(), $data['email']);

        if ($wait > 0) {
            return response()->json([
                'message' => __('A code was just sent. Try again in :seconds seconds.', ['seconds' => $wait]),
                'retry_after' => $wait,
            ], 429);
        }

        return response()->json([
            'verified' => false,
            'message' => __('We sent a 6-digit code to :email.', ['email' => ContactEmails::normalize($data['email'])]),
            'expires_in' => ContactEmails::CODE_MINUTES * 60,
        ]);
    }

    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'code' => ['required', 'digits:6'],
        ]);

        $problem = ContactEmails::verify($request->user(), $data['email'], $data['code']);

        if ($problem !== null) {
            return response()->json(['message' => $problem, 'errors' => ['code' => [$problem]]], 422);
        }

        return response()->json(['verified' => true, 'message' => __('Email verified.')]);
    }
}
