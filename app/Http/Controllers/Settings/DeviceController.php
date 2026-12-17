<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Settings → Devices (QA 17 Dec 2026): the apps' "Login & security →
 * device sessions" on the web. Lists the phones signed in to the app and
 * the browsers signed in to the website, and signs any of them out. No
 * password asked: OTP accounts have none.
 */
class DeviceController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $apps = $user->tokens()
            ->latest('last_used_at')
            ->get()
            ->map(fn (PersonalAccessToken $token) => [
                'id' => $token->id,
                'device' => $token->name,
                'last_used_ago' => $token->last_used_at?->diffForHumans(),
                'signed_in' => $token->created_at?->timezone(config('app.display_timezone'))->format('d M Y'),
            ]);

        $browsers = config('session.driver') === 'database'
            ? DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->orderByDesc('last_activity')
                ->get()
                ->map(fn ($s) => [
                    'id' => $s->id,
                    'browser' => self::browser((string) $s->user_agent),
                    'ip' => $s->ip_address,
                    'current' => $s->id === $request->session()->getId(),
                    'last_active_ago' => CarbonImmutable::createFromTimestamp($s->last_activity)->diffForHumans(),
                ])
            : collect();

        return Inertia::render('settings/Devices', [
            'apps' => $apps,
            'browsers' => $browsers,
        ]);
    }

    /** Signs a phone out of the app. */
    public function destroyApp(Request $request, int $token): RedirectResponse
    {
        abort_if($request->user()->tokens()->where('id', $token)->delete() === 0, 404);

        return back()->with('toast', ['type' => 'success', 'message' => __('Device signed out.')]);
    }

    /** Signs every phone out of the app. */
    public function destroyAllApps(Request $request): RedirectResponse
    {
        $request->user()->tokens()->delete();

        return back()->with('toast', ['type' => 'success', 'message' => __('All phones signed out.')]);
    }

    /** Signs another browser out of the website. */
    public function destroyBrowser(Request $request, string $session): RedirectResponse
    {
        abort_if(config('session.driver') !== 'database' || $session === $request->session()->getId(), 404);

        $deleted = DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
            ->where('id', $session)
            ->where('user_id', $request->user()->id)
            ->delete();
        abort_if($deleted === 0, 404);

        return back()->with('toast', ['type' => 'success', 'message' => __('Device signed out.')]);
    }

    /** "Chrome on Windows" from a user agent, roughly. */
    private static function browser(string $agent): string
    {
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Safari/') => 'Safari',
            default => __('Browser'),
        };
        $os = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone'), str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return $os ? __(':browser on :os', ['browser' => $browser, 'os' => $os]) : $browser;
    }
}
