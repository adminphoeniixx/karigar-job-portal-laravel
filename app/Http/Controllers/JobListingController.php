<?php

namespace App\Http\Controllers;

use App\Enums\JobStatus;
use App\Http\Requests\JobListingRequest;
use App\Models\JobListing;
use App\Models\User;
use App\Services\AiCredits;
use App\Services\ContactEmails;
use App\Services\JobDescriptionWriter;
use App\Services\JobPostingGate;
use App\Services\JobRepost;
use App\Support\EmployerVerification;
use App\Support\JobAnnouncer;
use App\Support\JobFormOptions;
use App\Support\JobModeration;
use App\Support\JobProfileMatcher;
use App\Support\MatchingKarigars;
use App\Support\SiteInfo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class JobListingController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'in:draft,active,closed,expired'],
        ]);

        $jobs = $request->user()->employerAccount()->jobListings()
            ->withCount('applications')
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where('title', 'ilike', "%{$term}%"))
            ->when($filters['status'] ?? null, function ($q, $status) {
                if ($status === 'expired') {
                    return $q->whereNotNull('expires_at')->where('expires_at', '<=', now());
                }

                return $q->where('status', $status)
                    ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('jobs/Index', [
            'jobs' => $jobs,
            'filters' => $filters,
            // The job plan ran out: live jobs are out of search and closed to applications.
            'hiringPaused' => $request->user()->employerAccount()->jobPlanLapsed(),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', JobListing::class);

        $account = $request->user()->employerAccount();

        $options = JobFormOptions::for($request->user());

        return Inertia::render('jobs/Form', [
            'job' => null,
            // Show a "your first post is free" hint when this applies.
            'freePostAvailable' => JobPostingGate::evaluate($account)['consumesFreePost'],
            // Why the job cannot go live yet (business verification), if so.
            'verificationBlock' => EmployerVerification::blockMessage($account),
            'verificationStatus' => EmployerVerification::status($account),
            'categorySkills' => $options['category_skills'],
            'jobProfiles' => $options['job_profiles'],
            'perkOptions' => $options['perks'],
            'aiOptions' => $options['ai'],
            ...self::detailProps($options, $account),
        ]);
    }

    /**
     * What the stepped job form needs on top of the options above: the
     * choice lists for the job details, each category's suggested
     * requirements, the support line for "Need help?", and the business
     * name the preview shows under the title.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private static function detailProps(array $options, User $account): array
    {
        return [
            'detailOptions' => $options['details'],
            'requirementDefaults' => $options['requirement_defaults'],
            'support' => ['phone' => SiteInfo::get('support_phone'), 'hours' => SiteInfo::get('support_hours')],
            'companyName' => $account->employerProfile?->company_name ?: $account->name,
            // "Fill from my business profile" under the contact box, as in the app.
            'savedCompany' => self::savedCompany($account),
            // A new job starts with its plan's live period, as in the app.
            'defaultExpiresAt' => $options['default_expires_at'] ?? null,
        ];
    }

    /**
     * The business name and address from the profile, when it has any.
     *
     * @return array{name: string, address: string}|null
     */
    private static function savedCompany(User $account): ?array
    {
        $profile = $account->employerProfile;

        if ($profile === null) {
            return null;
        }

        $name = trim((string) $profile->company_name);
        $address = collect([$profile->address, $profile->area, $profile->city, $profile->state])
            ->map(fn ($part) => trim((string) $part))
            ->filter()
            ->implode(', ');

        return $name === '' && $address === '' ? null : ['name' => $name, 'address' => $address];
    }

    /**
     * Karigars who fit the job as the form has it so far, before it is
     * posted: a count and the top five (MatchingKarigars). Read by fetch(),
     * so the 422 is built here.
     */
    public function matchingKarigars(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), MatchingKarigars::RULES);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        return response()->json(MatchingKarigars::preview($validator->validated(), $request->user()));
    }

    /**
     * AI-drafted descriptions for the title the employer has typed, fetched by
     * the job form when they reach the description box. Read-only from the
     * app's side — nothing is saved until they post the job, so this is open to
     * any employer (the edit form uses it too) and rate-limited on the route
     * rather than gated on the posting quota.
     */
    public function suggestDescription(Request $request, JobDescriptionWriter $writer): JsonResponse
    {
        // Validated by hand: the app only renders JSON errors under /api/* (see
        // bootstrap/app.php), and this endpoint is read by fetch(), not Inertia.
        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'category' => ['nullable', 'string', 'max:80'],
            'skills' => ['nullable', 'array', 'max:20'],
            'skills.*' => ['string', 'max:60'],
            'city' => ['nullable', 'string', 'max:80'],
            'state' => ['nullable', 'string', 'max:80'],
            // en | hi (Devanagari)
            'language' => ['nullable', 'string', 'in:'.implode(',', JobDescriptionWriter::LANGUAGES)],
            // The rest of the form so far ("Shift: 9 AM – 6 PM"), as the app sends it.
            'details' => ['nullable', 'array', 'max:20'],
            'details.*' => ['string', 'max:200'],
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $data = $validator->validated();

        return response()->json([
            'suggestions' => $writer->suggest(
                $data['title'],
                $data['category'] ?? null,
                array_values($data['skills'] ?? []),
                $data['city'] ?? null,
                $data['state'] ?? null,
                $data['language'] ?? 'en',
                array_values($data['details'] ?? []),
            ),
        ]);
    }

    /**
     * The category and skills a job title suggests (the API's twin). Web
     * validation would redirect, so the 422 is built here.
     */
    public function suggestCategory(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), ['title' => ['required', 'string', 'max:255']]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        return response()->json(['suggestion' => JobProfileMatcher::suggest((string) $request->input('title'))]);
    }

    public function store(JobListingRequest $request): RedirectResponse
    {
        $this->authorize('create', JobListing::class);

        $account = $request->user()->employerAccount();

        // Only a job going live spends the quota; a draft is always saved.
        $gate = $request->input('status') === JobStatus::Active->value
            ? JobPostingGate::evaluate($account)
            : null;

        if ($gate !== null && ! $gate['allowed']) {
            return self::keptAsDraft($account, $request->validated(), $gate);
        }

        $data = $request->validated();

        // AI calls are paid for with credits: switching them on needs some.
        if ($creditBlock = AiCredits::jobGate($account, $data)) {
            return back()->withErrors(['ai_call_enabled' => $creditBlock])->with('toast', ['type' => 'error', 'message' => $creditBlock]);
        }

        // Safety check, on the queue: the job waits as a draft until it
        // passes, and only then goes live, spends the free post and alerts
        // karigars (JobModeration).
        $check = JobModeration::needsCheck($data);

        if ($check) {
            JobModeration::begin($data);
        }

        $job = $account->jobListings()->create($data);

        if ($check) {
            JobModeration::queue($job);
        } elseif ($job->status === JobStatus::Active) {
            if ($gate !== null && $gate['consumesFreePost']) {
                JobPostingGate::consumeFreePost($account);
            }

            JobAnnouncer::announce($job);
        }

        Inertia::flash('toast', $this->savedToast($job, $check, $job->isDraft() ? __('Draft saved.') : __('Job posted.')));

        return to_route('jobs.index');
    }

    /**
     * A job that may not go live yet (business not verified, no plan) is kept
     * in Drafts, everything typed included: the employer leaves the form to
     * sort that out and must find the job again (29 Dec 2026).
     *
     * @param  array<string, mixed>  $data
     * @param  array{message: ?string, code: ?string}  $gate
     */
    private static function keptAsDraft(User $account, array $data, array $gate, ?JobListing $job = null): RedirectResponse
    {
        $data['status'] = JobStatus::Draft->value;

        // Never lose the job over AI calls the account has no credits for.
        if (AiCredits::jobGate($account, $data, $job)) {
            $data['ai_call_enabled'] = false;
        }

        $job === null ? $job = $account->jobListings()->create($data) : $job->update($data);

        return to_route('jobs.edit', $job)->with('toast', [
            'type' => 'info',
            'message' => $gate['code'] === 'verification_required'
                ? __('Your job is saved in My Jobs, under Drafts. You can post it once your business is verified.')
                : __('Your job is saved in My Jobs, under Drafts.').' '.$gate['message'],
        ]);
    }

    /**
     * The toast after a save: the safety check's word when one was queued
     * (still checking, or held), else $saved.
     *
     * @return array{type: string, message: string}
     */
    private function savedToast(JobListing $job, bool $checked, string $saved): array
    {
        $outcome = $checked ? JobModeration::outcome($job->fresh()) : ['message' => null, 'code' => null];

        return match ($outcome['code']) {
            'job_checking' => ['type' => 'info', 'message' => $outcome['message']],
            'job_under_review' => ['type' => 'error', 'message' => $outcome['message']],
            default => ['type' => 'success', 'message' => $saved],
        };
    }

    public function edit(Request $request, JobListing $job): Response
    {
        $this->authorize('update', $job);

        $options = JobFormOptions::for($request->user());

        return Inertia::render('jobs/Form', [
            'job' => $job,
            'verificationBlock' => $job->published_at === null
                ? EmployerVerification::blockMessage($request->user()->employerAccount())
                : null,
            'verificationStatus' => EmployerVerification::status($request->user()->employerAccount()),
            'categorySkills' => $options['category_skills'],
            'jobProfiles' => $options['job_profiles'],
            'perkOptions' => $options['perks'],
            'aiOptions' => $options['ai'],
            ...self::detailProps($options, $request->user()->employerAccount()),
            // The saved contact email needs no new code when it was proved already.
            'contactEmailVerified' => $job->contact_email !== null && ContactEmails::isVerified($request->user(), $job->contact_email),
        ]);
    }

    public function update(JobListingRequest $request, JobListing $job): RedirectResponse
    {
        $this->authorize('update', $job);

        // Its check decides in a minute; an edit now would race it.
        if (JobModeration::isChecking($job)) {
            return back()->with('toast', ['type' => 'info', 'message' => JobModeration::busyMessage()]);
        }

        $account = $request->user()->employerAccount();

        // A job that has never been live (a draft) is being published: that is
        // the moment it is checked against the plan, as a new post would be.
        $goingLive = $job->published_at === null && $request->input('status') === JobStatus::Active->value;
        $gate = $goingLive ? JobPostingGate::evaluate($account) : null;

        if ($gate !== null && ! $gate['allowed']) {
            return self::keptAsDraft($account, $request->validated(), $gate, $job);
        }

        $data = $request->validated();

        if ($creditBlock = AiCredits::jobGate($account, $data, $job)) {
            return back()->withErrors(['ai_call_enabled' => $creditBlock])->with('toast', ['type' => 'error', 'message' => $creditBlock]);
        }

        // Safety check when it goes live, or a live job's words change: off
        // the site until the queued check passes it.
        $check = JobModeration::needsCheck($data, $job);

        if ($check) {
            JobModeration::begin($data);
        }

        $job->update($data);

        if ($check) {
            JobModeration::queue($job);
        } elseif ($gate !== null) {
            if ($gate['consumesFreePost']) {
                JobPostingGate::consumeFreePost($account);
            }

            JobAnnouncer::announce($job);
        }

        $toast = $this->savedToast($job, $check, match (true) {
            $goingLive => __('Job posted.'),
            $job->isDraft() => __('Draft saved.'),
            default => __('Job updated.'),
        });

        // An edit of a job that was already live: same words as the app.
        if (! $goingLive && $job->published_at !== null && $toast['type'] === 'info') {
            $toast['message'] = __('Changes saved. We’ll notify you once the updated job goes live.');
        }

        Inertia::flash('toast', $toast);

        return to_route('jobs.index');
    }

    public function destroy(JobListing $job): RedirectResponse
    {
        $this->authorize('delete', $job);

        $job->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Job deleted.')]);

        return to_route('jobs.index');
    }

    /**
     * Close a live job from the list, as the app's "Close job" does
     * (QA 17 Dec 2026). Reopen it later with Repost.
     */
    public function close(JobListing $job): RedirectResponse
    {
        $this->authorize('update', $job);

        if (JobModeration::isChecking($job)) {
            return back()->with('toast', ['type' => 'error', 'message' => JobModeration::busyMessage()]);
        }

        $job->update(['status' => JobStatus::Closed]);

        return back()->with('toast', ['type' => 'success', 'message' => __('Job closed.')]);
    }

    /**
     * Repost a closed or expired job: a new copy, live today (JobRepost).
     */
    public function repost(JobListing $job): RedirectResponse
    {
        $this->authorize('update', $job);

        $result = JobRepost::repost($job);

        if (is_string($result)) {
            return back()->with('toast', ['type' => 'error', 'message' => $result]);
        }

        return to_route('jobs.index')->with('toast', [
            'type' => 'success',
            'message' => __('Job reposted. It is live again.'),
        ]);
    }
}
