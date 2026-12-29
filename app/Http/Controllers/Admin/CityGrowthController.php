<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\CityGrowth;
use App\Support\Verification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Admin → City Growth: which cities have karigars enough to run job post ads. */
class CityGrowthController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/CityGrowth', [
            'cities' => CityGrowth::cities(),
            'target' => CityGrowth::target(),
            'nearKm' => CityGrowth::NEAR_KM,
            'kycAsked' => Verification::forWorkers(),
            'karigarsPerJob' => CityGrowth::KARIGARS_PER_JOB,
        ]);
    }

    public function target(Request $request): RedirectResponse
    {
        $data = $request->validate(['target' => ['required', 'integer', 'min:1', 'max:100000']]);
        Setting::set(CityGrowth::TARGET_KEY, (string) $data['target']);

        return back()->with('toast', ['type' => 'success', 'message' => __('Saved. A city is ready at :count karigars.', ['count' => $data['target']])]);
    }

    /** The admin started, or stopped, the job post ad of a city. */
    public function ad(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'state' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'running' => ['required', 'boolean'],
        ]);
        $city = CityGrowth::cities()->first(fn (array $c) => $c['state'] === $data['state'] && $c['city'] === $data['city']);
        abort_if($city === null, 404);

        CityGrowth::setAd($city, (bool) $data['running'], $request->user());

        return back()->with('toast', ['type' => 'success', 'message' => $data['running']
            ? __('Noted. New employers and jobs in :city are counted from today.', ['city' => $city['city']])
            : __('Ad in :city marked as stopped.', ['city' => $city['city']])]);
    }
}
