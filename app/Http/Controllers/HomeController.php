<?php

namespace App\Http\Controllers;

use App\Enums\KycStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\JobListing;
use App\Models\User;
use App\Models\WorkerProfile;
use App\Services\JobPostingGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(): Response
    {
        // The landing page is designed light and carries no dark: variants, so
        // it must not inherit a visitor's dark appearance. Overrides the value
        // HandleAppearance shared, for this response only.
        View::share('appearance', 'light');

        // "Open right now" sits directly under the crafts index, so it has to
        // draw from the same list of crafts. Without this it showed whatever
        // was posted most recently — which on a seeded database means
        // plumbing and electrical work left over from before the catalogue was
        // narrowed to handmade crafts, read as jobs in crafts we do not offer.
        //
        // Filtering here rather than fixing the rows means the section stays
        // honest whatever ends up in the table. If nothing matches, the
        // section already has its own empty state.
        $latestJobs = JobListing::active()->hiring()
            ->whereIn('category', Category::cachedActiveNames())
            ->with('employer:id,name', 'employer.kyc', 'employer.employerProfile:id,user_id,company_name,logo_path')
            ->latest()
            ->limit(6)
            ->get()
            ->each->forPublicPage();

        // Every town we are really in: where a karigar lives or a job is open.
        // Counted from the jobs alone it said "1+ cities" with karigars in 51.
        $towns = WorkerProfile::query()->toBase()
            ->selectRaw('lower(trim(city)) as town')
            ->whereNotNull('city')
            ->where('city', '!=', '')
            ->union(JobListing::active()->hiring()->toBase()
                ->selectRaw('lower(trim(city)) as town')
                ->whereNotNull('city')
                ->where('city', '!=', ''));

        $karigars = User::where('role', UserRole::Worker->value);

        return Inertia::render('Welcome', [
            'stats' => [
                'jobs' => JobListing::active()->hiring()->count(),
                'workers' => (clone $karigars)->count(),
                // Only these may stand under "KYC Verified".
                'verified_workers' => (clone $karigars)
                    ->whereHas('kyc', fn ($kyc) => $kyc->where('status', KycStatus::Verified->value))
                    ->count(),
                'employers' => User::where('role', UserRole::Employer->value)->count(),
                'cities' => DB::query()->fromSub($towns, 'towns')->count(),
            ],
            'latestJobs' => $latestJobs,
            // "First job post free" on the employer panel (Admin → Settings).
            'firstPostFree' => JobPostingGate::advertiseFreePost(auth()->user()),
        ]);
    }
}
