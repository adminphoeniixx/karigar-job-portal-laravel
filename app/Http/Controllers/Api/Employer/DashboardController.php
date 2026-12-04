<?php

namespace App\Http\Controllers\Api\Employer;

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\ApplicantResource;
use App\Http\Resources\Api\EmployerJobResource;
use App\Http\Resources\Api\EmployerProfileResource;
use App\Models\ChatMessage;
use App\Models\JobApplication;
use App\Models\Plan;
use App\Models\Setting;
use App\Services\AiCredits;
use App\Services\ApplicantAccess;
use App\Services\ContactUnlocks;
use App\Support\ApplicantSignals;
use App\Support\EmployerVerification;
use App\Support\PlanCard;
use App\Support\Verification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Everything the employer home screen needs in one call.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $account = $user->employerAccount();
        $profile = $account->employerProfile()->firstOrCreate([]);
        $profile->setRelation('user', $account);

        $jobs = $account->jobListings();
        $jobIds = (clone $jobs)->pluck('id');

        $applications = JobApplication::whereIn('job_listing_id', $jobIds);

        $recentJobs = (clone $jobs)
            ->where('status', JobStatus::Active)
            ->withCount([
                'applications',
                'applications as shortlisted_count' => fn ($q) => $q->whereNotNull('shortlisted_at')->whereIn('status', [ApplicationStatus::Pending, ApplicationStatus::Accepted]),
                'applications as interview_count' => fn ($q) => $q->whereNotNull('interview_at')
                    ->whereNotIn('status', [ApplicationStatus::Accepted, ApplicationStatus::Rejected]),
                'applications as hired_count' => fn ($q) => $q->where('status', ApplicationStatus::Accepted),
            ])
            ->latest()
            ->limit(5)
            ->get();

        // Only applicants the employer may see: released in a batch under a
        // job plan, or kept (ApplicantAccess). The newest few that qualify.
        $access = ApplicantAccess::for($user);
        $recentApplicants = JobApplication::whereIn('job_listing_id', $jobIds)
            ->with('worker:id,name,email,phone', 'worker.workerProfile', 'worker.kyc', 'job', 'latestScreeningCall')
            ->latest()
            ->limit(50)
            ->get()
            ->filter(fn (JobApplication $application) => $access->isVisible($application))
            ->take(5)
            ->values();
        ApplicantSignals::attach($recentApplicants, $user);

        return response()->json([
            'greeting' => $account->name,
            'profile' => new EmployerProfileResource($profile),
            // Unlock allowances, and the "Worker Database" card on the home screen.
            'unlocks' => ContactUnlocks::for($account)->summary(),
            'database' => ContactUnlocks::for($account)->database(),
            // The "My plan" card: days left, job posts and unlocks left.
            'plan' => PlanCard::for($account),
            // AI call credit balance with its Buy button; null while AI
            // calls are free.
            'ai_credits' => AiCredits::enabled() ? AiCredits::for($account)->summary() : null,
            'stats' => [
                'active_jobs' => (clone $jobs)->where('status', JobStatus::Active)->count(),
                // The applicants the employer can open, the same number the
                // Applicants list shows; the rest wait for a job plan.
                'total_applicants' => $access->visibleApplications()->whereHas('worker')->count(),
                'all_applicants' => (clone $applications)->count(),
                'shortlisted' => (clone $applications)->whereNotNull('shortlisted_at')->whereIn('status', [ApplicationStatus::Pending, ApplicationStatus::Accepted])->count(),
                'hired' => (clone $applications)->where('status', ApplicationStatus::Accepted)->count(),
                'interview' => (clone $applications)->whereNotNull('interview_at')
                    ->whereNotIn('status', [ApplicationStatus::Accepted, ApplicationStatus::Rejected])->count(),
                'unread_notifications' => $user->unreadNotifications()->count(),
                'unread_messages' => ChatMessage::whereNull('read_at')
                    ->whereHas('conversation', fn ($q) => $q->where('employer_id', $account->id)
                        ->whereColumn('conversations.worker_id', 'chat_messages.sender_id'))
                    ->count(),
                'verified' => $account->isKycVerified(),
                // not_started | pending | verified | rejected: Home said
                // "Complete KYC" right after the proofs were sent.
                'kyc_status' => $account->kyc?->status?->value ?? 'not_started',
                // Home says "Welcome", not "Welcome back", on the first day.
                'first_day' => $account->created_at?->gt(now()->subDay()) ?? false,
                'profile_completion' => (new EmployerProfileResource($profile))->toArray($request)['completion'],
            ],
            // Admin-controlled feature flags; the app hides its KYC screens when
            // verification_enabled is false.
            'features' => [
                'verification_enabled' => Setting::bool('kyc_verification_enabled', true),
                'employer_verification_required' => EmployerVerification::required(),
                // Karigars can be verified; when false, hide the "Only
                // KYC-verified" filter and any karigar badge.
                'worker_verification_enabled' => Verification::forWorkers(),
            ],
            // The job plan ran out: live jobs are hidden from karigars and
            // closed to applications until it is renewed.
            'hiring_paused' => $account->jobPlanLapsed(),
            // Whether a job can go live yet; when not, show `message` and a
            // button to the business-verification screen.
            'verification' => EmployerVerification::summary($account),
            'active_jobs' => EmployerJobResource::collection($recentJobs),
            'recent_applicants' => ApplicantResource::collection($recentApplicants),
        ]);
    }
}
