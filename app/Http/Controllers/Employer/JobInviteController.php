<?php

namespace App\Http\Controllers\Employer;

use App\Http\Controllers\Controller;
use App\Models\JobListing;
use App\Models\User;
use App\Support\JobInvites;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Web side of the app's "View matched karigars" and "Invite to apply"
 * (QA 17 Dec 2026): same rules, via {@see JobInvites}.
 */
class JobInviteController extends Controller
{
    public function matches(Request $request, JobListing $job): Response
    {
        $this->authorize('view', $job);

        return Inertia::render('jobs/Matches', [
            'job' => [
                'id' => $job->id,
                'title' => $job->title,
                'city' => $job->city,
                'category' => $job->category,
                'open' => $job->isOpenForApplications(),
            ],
            'workers' => JobInvites::matches($job, $request->user()),
        ]);
    }

    public function store(Request $request, JobListing $job): RedirectResponse
    {
        $this->authorize('update', $job);

        $data = $request->validate([
            'worker_id' => ['required', 'integer', 'exists:users,id'],
            'message' => ['nullable', 'string', 'max:500'],
        ]);

        $worker = User::where('id', $data['worker_id'])->where('role', 'worker')->firstOrFail();
        $result = JobInvites::send($job, $worker, $data['message'] ?? null);

        return back()->with('toast', [
            'type' => in_array($result, [JobInvites::SENT, JobInvites::ALREADY], true) ? 'success' : 'error',
            'message' => JobInvites::message($result, $worker),
        ]);
    }
}
