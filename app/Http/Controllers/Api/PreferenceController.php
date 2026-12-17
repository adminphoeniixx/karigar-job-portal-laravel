<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\AlertPreferences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * App-level toggles from the Settings screen (theme, alert opt-outs). Stored as
 * a JSON blob on the user so the app keeps them across devices.
 */
class PreferenceController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'preferences' => AlertPreferences::for($request->user()),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'theme' => ['nullable', 'string', 'in:system,light,dark'],
            'applicant_alerts' => ['nullable', 'boolean'],
            'job_alerts' => ['nullable', 'boolean'],
            'message_alerts' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $preferences = array_merge(AlertPreferences::for($user), array_filter($data, fn ($v) => $v !== null));

        $user->update(['preferences' => $preferences]);

        return response()->json([
            'message' => __('Preferences saved.'),
            'preferences' => $preferences,
        ]);
    }
}
