<?php

namespace App\Http\Controllers;

use App\Models\JobListing;
use App\Support\JobFeed;
use App\Support\JobSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SavedJobController extends Controller
{
    public function index(Request $request): Response
    {
        // A saved job whose employer stopped hiring drops out (and comes back
        // if the plan is renewed).
        $saved = $request->user()->savedJobs()
            ->whereHas('job', fn ($q) => $q->open())
            ->with('job:id,title,city,state,category,wage_min,wage_max,wage_type,status,latitude,longitude')
            ->latest()
            ->paginate(15);

        // km from the karigar, as in the app.
        $origin = JobFeed::for($request->user())->point();
        $saved->getCollection()->each(fn ($item) => $item->job?->setAttribute('distance_km', JobSearch::distanceTo($origin, $item->job)));

        return Inertia::render('applications/Saved', [
            'saved' => $saved,
        ]);
    }

    /**
     * Toggle a job in the user's saved list.
     */
    public function toggle(Request $request, JobListing $job): RedirectResponse
    {
        $existing = $request->user()->savedJobs()->where('job_listing_id', $job->id)->first();

        if ($existing) {
            $existing->delete();

            return back()->with('toast', ['type' => 'success', 'message' => __('Removed from saved.')]);
        }

        $request->user()->savedJobs()->create(['job_listing_id' => $job->id]);

        return back()->with('toast', ['type' => 'success', 'message' => __('Saved.')]);
    }
}
