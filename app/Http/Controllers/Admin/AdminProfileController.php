<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AiCreditEntry;
use App\Models\Invoice;
use App\Models\JobApplication;
use App\Models\JobListing;
use App\Models\KycCheck;
use App\Models\KycDocument;
use App\Models\Plan;
use App\Models\Review;
use App\Models\ScreeningCall;
use App\Models\Subscription;
use App\Models\TeamMember;
use App\Models\User;
use App\Models\VerificationCall;
use App\Models\WorkerContactUnlock;
use App\Services\AiCredits;
use App\Services\Verification\VerificationCalls;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin → one karigar's or employer's full profile (26 Dec 2026). Everything the
 * account has, read-only: details, KYC, work, money, calls and reviews.
 *
 * Numbers are masked (Aadhaar keeps its last four, PAN its last four). The KYC
 * documents open through the KYC review's own route, so the links are only
 * handed out to an admin who may review KYC.
 */
class AdminProfileController extends Controller
{
    /** Documents a KYC review can open, in the order the page shows them. */
    private const DOCUMENT_LABELS = [
        'aadhaar' => 'Aadhaar card',
        'pan' => 'PAN card',
        'gst' => 'GST certificate',
        'address_proof' => 'Address proof',
    ];

    public function __construct(private VerificationCalls $verificationCalls) {}

    public function karigar(Request $request, User $user): Response
    {
        abort_unless($user->role === UserRole::Worker, 404);

        $user->load(['workerProfile', 'kyc.reviewer:id,name']);

        $applications = JobApplication::query()
            ->with('job:id,title,city,employer_id', 'job.employer.employerProfile:id,user_id,company_name')
            ->where('worker_id', $user->id)
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (JobApplication $application) => [
                'id' => $application->id,
                'job' => $application->job?->title,
                'city' => $application->job?->city,
                'company' => $application->job?->employer?->employerProfile?->company_name ?? $application->job?->employer?->name,
                'status' => $this->value($application->status),
                'ai_score' => $application->ai_score,
                'rejection_reason' => $application->rejection_reason,
                'applied_at' => $this->iso($application->created_at),
            ]);

        $reviews = Review::query()
            ->with('reviewer:id,name')
            ->where('reviewee_id', $user->id)
            ->latest()
            ->limit(20)
            ->get()
            ->map(fn (Review $review) => [
                'rating' => $review->rating,
                'comment' => $review->comment,
                'by' => $review->reviewer?->name,
                'at' => $this->iso($review->created_at),
            ]);

        $calls = VerificationCall::query()
            ->where('user_id', $user->id)
            ->latest()
            ->limit(30)
            ->get()
            ->map(fn (VerificationCall $call) => [
                'kind' => 'KYC explainer',
                'status' => $this->value($call->status),
                'outcome' => $call->outcome,
                'summary' => $call->summary,
                'job' => null,
                'attempt' => $call->attempt,
                'source' => $call->source,
                'duration_seconds' => $call->duration_seconds,
                'failure_reason' => $call->failure_reason,
                'at' => $this->iso($call->created_at),
            ])
            ->concat(
                ScreeningCall::query()
                    ->with('application.job:id,title')
                    ->where('worker_id', $user->id)
                    ->latest()
                    ->limit(30)
                    ->get()
                    ->map(fn (ScreeningCall $call) => [
                        'kind' => 'Job screening call',
                        'status' => $this->value($call->status),
                        'outcome' => $call->outcome,
                        'summary' => $call->summary,
                        'job' => $call->application?->job?->title,
                        'attempt' => $call->attempt,
                        'source' => null,
                        'duration_seconds' => $call->duration_seconds,
                        'failure_reason' => $call->failure_reason,
                        'at' => $this->iso($call->created_at),
                    ]),
            )
            ->sortByDesc('at')
            ->values()
            ->take(40);

        $unlocks = WorkerContactUnlock::query()
            ->with('employer.employerProfile:id,user_id,company_name')
            ->where('worker_id', $user->id)
            ->latest()
            ->limit(30)
            ->get()
            ->map(fn (WorkerContactUnlock $unlock) => [
                'company' => $unlock->employer?->employerProfile?->company_name ?? $unlock->employer?->name,
                'source' => $unlock->source,
                'at' => $this->iso($unlock->created_at),
            ]);

        $profile = $user->workerProfile;

        return Inertia::render('admin/Profile', [
            'kind' => 'karigar',
            'person' => $this->person($user),
            'profile' => $profile === null ? null : [
                'avatar_url' => $profile->avatar_url,
                'gender' => $profile->gender,
                'birth_date' => $this->date($profile->birth_date),
                'skills' => $profile->skills ?? [],
                'experience_years' => $profile->experience_years,
                'education' => $profile->education,
                'spoken_languages' => $profile->spoken_languages ?? [],
                'english_level' => $profile->english_level,
                'bio' => $profile->bio,
                'expected_wage' => $profile->expected_wage,
                'wage_type' => $profile->wage_type,
                'shift_preferences' => $profile->shift_preferences ?? [],
                'skill_certificate' => $profile->skill_certificate,
                'resources' => $profile->resources,
                'city' => $profile->city,
                'area' => $profile->area,
                'state' => $profile->state,
                'travel_radius_km' => $profile->travel_radius_km,
                'contact_phone' => $profile->phone,
                'available' => (bool) $profile->available,
                'screening_calls_opted_out' => (bool) $profile->screening_calls_opted_out,
            ],
            'kyc' => $this->kyc($user, $request),
            'kyc_call' => $this->kycCall($user),
            'applications' => $applications,
            'reviews' => $reviews,
            'calls' => $calls,
            'unlocks' => $unlocks,
            'counts' => [
                'applications' => JobApplication::where('worker_id', $user->id)->count(),
                'unlocks' => WorkerContactUnlock::where('worker_id', $user->id)->count(),
                'saved_jobs' => $user->savedJobs()->count(),
                'devices' => $user->deviceTokens()->count(),
            ],
        ]);
    }

    public function employer(Request $request, User $user): Response
    {
        abort_unless($user->role === UserRole::Employer, 404);

        $user->load(['employerProfile', 'kyc.reviewer:id,name', 'teamMembership.owner:id,name']);
        $profile = $user->employerProfile;

        $team = TeamMember::query()
            ->with('user:id,name,email,phone')
            ->where('employer_id', $user->id)
            ->get()
            ->map(fn (TeamMember $member) => [
                'name' => $member->user?->name,
                'phone' => $member->user?->phone,
                'role' => $member->role,
            ]);

        $subscriptions = Subscription::query()
            ->with('plan:id,name')
            // What was really paid: a checkout left half way has no invoice.
            ->withSum('invoices as paid_total', 'total_amount')
            ->where('employer_id', $user->id)
            ->latest()
            ->limit(20)
            ->get()
            ->map(fn (Subscription $sub) => [
                'plan' => $sub->plan?->name,
                'status' => $this->value($sub->status),
                'status_label' => $sub->status->label(),
                'starts_at' => $this->iso($sub->starts_at),
                'ends_at' => $this->iso($sub->ends_at),
                'paid' => round((float) $sub->paid_total, 2),
            ]);

        $invoices = Invoice::query()
            ->where('employer_id', $user->id)
            ->latest('issued_at')
            ->limit(20)
            ->get()
            ->map(fn (Invoice $invoice) => [
                'number' => $invoice->number,
                'plan' => $invoice->plan_name,
                'total_amount' => (float) $invoice->total_amount,
                'issued_at' => $this->iso($invoice->issued_at),
            ]);

        $jobs = JobListing::query()
            ->withCount('applications')
            ->where('employer_id', $user->id)
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (JobListing $job) => [
                'id' => $job->id,
                'title' => $job->title,
                'city' => $job->city,
                'status' => $this->value($job->status),
                'applications' => $job->applications_count,
                'created_at' => $this->iso($job->created_at),
                'expires_at' => $this->iso($job->expires_at),
            ]);

        $credits = AiCreditEntry::query()
            ->where('employer_id', $user->id)
            ->latest()
            ->limit(20)
            ->get()
            ->map(fn (AiCreditEntry $entry) => [
                'type' => $entry->type,
                'credits' => $entry->credits,
                'balance_after' => $entry->balance_after,
                'description' => $entry->description,
                'at' => $this->iso($entry->created_at),
            ]);

        $calls = ScreeningCall::query()
            ->with('worker:id,name,phone', 'application.job:id,title,employer_id')
            ->whereHas('application.job', fn ($q) => $q->where('employer_id', $user->id))
            ->latest()
            ->limit(30)
            ->get()
            ->map(fn (ScreeningCall $call) => [
                'karigar' => $call->worker?->name,
                'job' => $call->application?->job?->title,
                'status' => $this->value($call->status),
                'outcome' => $call->outcome,
                'summary' => $call->summary,
                'duration_seconds' => $call->duration_seconds,
                'at' => $this->iso($call->created_at),
            ]);

        $reviews = Review::query()
            ->with('reviewer:id,name')
            ->where('reviewee_id', $user->id)
            ->latest()
            ->limit(20)
            ->get()
            ->map(fn (Review $review) => [
                'rating' => $review->rating,
                'comment' => $review->comment,
                'by' => $review->reviewer?->name,
                'at' => $this->iso($review->created_at),
            ]);

        // One job plan and one database plan can run side by side.
        $plans = collect([$user->activeSubscription(), $user->activeSubscription(Plan::TYPE_DATABASE)])
            ->filter()
            ->map(fn (Subscription $sub) => [
                'name' => $sub->plan?->name,
                'kind' => $sub->plan?->isDatabase() ? 'Database plan' : 'Job plan',
                'ends_at' => $this->iso($sub->ends_at),
            ])
            ->values();

        return Inertia::render('admin/Profile', [
            'kind' => 'employer',
            'person' => $this->person($user),
            'profile' => $profile === null ? null : [
                'company_name' => $profile->company_name,
                'legal_name' => $profile->legal_name,
                'business_type' => $profile->business_type,
                'hiring_as' => $profile->hiring_as,
                'industry' => $profile->industry,
                'industry_other' => $profile->industry_other,
                'company_size' => $profile->company_size,
                'hiring_frequency' => $profile->hiring_frequency,
                'hiring_categories' => $profile->hiring_categories ?? [],
                'gstin' => $profile->gstin,
                'pan_masked' => $this->masked($profile->pan_number),
                'address' => $profile->address,
                'registered_address' => $profile->registered_address,
                'city' => $profile->city,
                'area' => $profile->area,
                'state' => $profile->state,
                'about' => $profile->about,
                'contact_phone' => $profile->phone,
                'ai_credit_balance' => AiCredits::for($user)->balance(),
                'contact_quota_bonus' => (int) $profile->contact_quota_bonus,
                'contact_quota_total' => $user->contactDatabaseQuota(),
                'free_post_used_at' => $this->iso($profile->free_post_used_at),
            ],
            'plans' => $plans,
            'kyc' => $this->kyc($user, $request),
            'kyc_call' => $this->kycCall($user),
            'team' => $team,
            'subscriptions' => $subscriptions,
            'invoices' => $invoices,
            'jobs' => $jobs,
            'ai_credits' => $credits,
            'calls_made' => $calls,
            'reviews' => $reviews,
            'counts' => [
                'jobs' => JobListing::where('employer_id', $user->id)->count(),
                'applicants' => JobApplication::whereHas('job', fn ($q) => $q->where('employer_id', $user->id))->count(),
                'calls' => ScreeningCall::whereHas('application.job', fn ($q) => $q->where('employer_id', $user->id))->count(),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function person(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'phone' => $user->phone,
            'email' => $user->contactEmail(),
            'role' => $user->role->value,
            'joined_at' => $this->iso($user->created_at),
            'suspended' => $user->isSuspended(),
            'locale' => $user->locale,
            'team_of' => $user->teamMembership?->owner?->name,
        ];
    }

    /**
     * The KYC record and its documents. Documents are only linked for an admin
     * who may review KYC; the checks (DigiLocker and the like) show their result
     * and never the number that was checked.
     *
     * @return array<string, mixed>|null
     */
    private function kyc(User $user, Request $request): ?array
    {
        /** @var KycDocument|null $kyc */
        $kyc = $user->kyc;
        $canSeeDocuments = $request->user()?->adminCan('kyc') ?? false;

        $checks = KycCheck::query()
            ->where('user_id', $user->id)
            ->latest()
            ->limit(20)
            ->get()
            ->map(fn (KycCheck $check) => [
                'document' => $check->document,
                'method' => $check->method,
                'status' => $this->value($check->status),
                'name' => $check->name,
                'message' => $check->message,
                'at' => $this->iso($check->completed_at ?? $check->created_at),
            ])
            ->values();

        if ($kyc === null && $checks->isEmpty()) {
            return null;
        }

        $documents = collect(self::DOCUMENT_LABELS)
            ->filter(fn (string $label, string $key) => $kyc !== null && KycDocument::pathFor($kyc, $key) !== null)
            ->map(fn (string $label, string $key) => [
                'label' => $label,
                'url' => $canSeeDocuments && $kyc !== null ? route('admin.kyc.document', [$kyc, $key]) : null,
            ])
            ->values();

        return [
            'status' => $kyc === null ? null : $this->value($kyc->status),
            'remarks' => $kyc?->remarks,
            'reviewed_at' => $this->iso($kyc?->reviewed_at),
            'reviewed_by' => $kyc?->reviewer?->name,
            'aadhaar_last4' => $kyc?->aadhaar_last4,
            'auto_verified' => (bool) $kyc?->auto_verified,
            'can_see_documents' => $canSeeDocuments,
            'documents' => $documents,
            'checks' => $checks,
        ];
    }

    /**
     * When the AI rings this account about its KYC, and the rule behind it. Null
     * once the KYC is sent or verified, since no call is due then.
     *
     * @return array{label: string, rule: string}|null
     */
    private function kycCall(User $user): ?array
    {
        $next = $this->verificationCalls->nextCallFor($user);

        return $next['state'] === 'not_needed' ? null : [
            'label' => $next['label'],
            'rule' => VerificationCalls::rule()['text'],
        ];
    }

    private function value(mixed $value): ?string
    {
        if ($value instanceof \BackedEnum) {
            return (string) $value->value;
        }

        return $value === null ? null : (string) $value;
    }

    private function iso(?CarbonInterface $at): ?string
    {
        return $at?->toIso8601String();
    }

    private function date(?CarbonInterface $at): ?string
    {
        return $at?->toDateString();
    }

    private function masked(?string $number): ?string
    {
        return $number === null || $number === '' ? null : str_repeat('X', max(strlen($number) - 4, 0)).substr($number, -4);
    }
}
