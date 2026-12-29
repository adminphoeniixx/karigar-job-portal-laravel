<?php

namespace App\Http\Controllers\Admin;

use App\Enums\KycStatus;
use App\Enums\ScreeningCallStatus;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Plan;
use App\Models\User;
use App\Models\VerificationCall;
use App\Services\Verification\CallAnalysis;
use App\Services\Verification\VerificationCalls;
use App\Support\AdminAccess;
use App\Support\AdminDocuments;
use App\Support\AdminList;
use App\Support\AdminSearch;
use App\Support\DayRange;
use App\Support\EmployerSetup;
use App\Support\ReferenceData;
use App\Support\Verification;
use App\Support\WorkerSetup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Separate admin directories for employers and karigars (workers). Every column
 * of the two lists has a filter, and so do the join dates (26 Dec 2026).
 */
class DirectoryController extends Controller
{
    /**
     * The "AI call" filter: whether the AI has rung the account about its KYC, or how
     * its newest call went. A call that is only booked has not been made yet.
     *
     * @var list<string>
     */
    private const CALL_FILTERS = ['called', 'not_called', 'answered', 'missed', 'failed', 'booked'];

    /** What the filter shows latest call first, not latest sign-up first. */
    private const CALL_MADE = ['called', 'answered', 'missed', 'failed', ...CallAnalysis::RESPONSES];

    public function __construct(private VerificationCalls $verificationCalls) {}

    public function employers(Request $request): Response
    {
        $filters = $request->validate([
            ...$this->sharedRules($request),
            // "any" and "none" are about a plan running now; a number is one plan.
            'plan' => ['nullable', 'string', 'regex:/^(any|none|\d+)$/'],
            'jobs' => ['nullable', 'in:posted,none'],
            'hiring_as' => ['nullable', Rule::in(ReferenceData::HIRING_AS)],
            'industry' => ['nullable', 'string', 'max:100'],
        ]);
        $joined = DayRange::fromRequest($request);
        $seesKyc = $request->user()->adminCan('kyc', AdminAccess::VIEW);
        $seesCalls = $request->user()->adminCan('verification_calls', AdminAccess::VIEW);

        $employers = User::where('role', 'employer')
            ->whereDoesntHave('teamMembership') // owners only, not staff accounts
            ->with([
                'employerProfile',
                'workerProfile:id,user_id,phone,available,screening_calls_opted_out',
                'kyc',
                'latestDigilockerCheck',
                'teamMembership',
                'latestVerificationCall',
                'latestDialledVerificationCall',
                'subscriptions' => fn ($q) => $q->entitled()->with('plan:id,name,type')->latest(),
            ])
            ->withCount('jobListings')
            ->tap(fn (Builder $q) => $this->applyShared($q, $filters, $joined, 'employerProfile'))
            ->when($filters['plan'] ?? null, fn ($q, $plan) => match ($plan) {
                'any' => $q->whereHas('subscriptions', fn ($s) => $s->entitled()),
                'none' => $q->whereDoesntHave('subscriptions', fn ($s) => $s->entitled()),
                default => $q->whereHas('subscriptions', fn ($s) => $s->entitled()->where('plan_id', (int) $plan)),
            })
            ->when(($filters['jobs'] ?? null) === 'posted', fn ($q) => $q->has('jobListings'))
            ->when(($filters['jobs'] ?? null) === 'none', fn ($q) => $q->doesntHave('jobListings'))
            ->when($filters['hiring_as'] ?? null, fn ($q, $as) => $q->whereHas('employerProfile', fn ($p) => $p->where('hiring_as', $as)))
            ->when($filters['industry'] ?? null, fn ($q, $industry) => $q->whereHas('employerProfile', fn ($p) => $p->where('industry', $industry)))
            ->latest()
            ->paginate(AdminList::perPage())
            ->withQueryString()
            ->through(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'company' => $u->employerProfile?->company_name,
                'stopped_at' => EmployerSetup::stoppedAt($u),
                'phone' => $u->phone ?? $u->employerProfile?->phone,
                'email' => $u->email,
                'city' => $u->employerProfile?->city,
                'state' => $u->employerProfile?->state,
                'jobs' => $u->job_listings_count,
                // A job plan and a database plan can run side by side.
                'plan' => $u->subscriptions->unique('plan.type')->pluck('plan.name')->filter()->join(' + ') ?: null,
                'kyc' => $u->kyc?->status->value,
                'documents' => AdminDocuments::cell($u, $seesKyc),
                'ai_call' => $this->aiCallCell($u, $seesCalls),
                'suspended' => $u->suspended_at !== null,
                'joined' => $u->created_at?->timezone(config('app.display_timezone'))->format('d M Y, h:i A'),
                // For the Edit popup (QA 17 Dec 2026).
                'profile' => [
                    'name' => $u->name,
                    'email' => str_ends_with((string) $u->email, '@phone.karigar') ? '' : (string) $u->email,
                    'hiring_as' => $u->employerProfile?->hiring_as,
                    'company_name' => $u->employerProfile?->company_name,
                    'legal_name' => $u->employerProfile?->legal_name,
                    'industry' => $u->employerProfile?->industry,
                    'industry_other' => $u->employerProfile?->industry_other,
                    'company_size' => $u->employerProfile?->company_size,
                    'hiring_categories' => $u->employerProfile?->hiring_categories ?? [],
                    'phone' => $u->employerProfile?->phone,
                    'gstin' => $u->employerProfile?->gstin,
                    'address' => $u->employerProfile?->address,
                    'area' => $u->employerProfile?->area,
                    'city' => $u->employerProfile?->city,
                    'state' => $u->employerProfile?->state,
                    'about' => $u->employerProfile?->about,
                    'logo_url' => $u->employerProfile?->logo_url,
                ],
            ]);

        return Inertia::render('admin/Employers', [
            // Choices for the Edit popup.
            'options' => [
                'hiring_as' => ReferenceData::HIRING_AS,
                'industries' => ReferenceData::INDUSTRIES,
                'individual_work_types' => ReferenceData::INDIVIDUAL_WORK_TYPES,
                'company_sizes' => ReferenceData::COMPANY_SIZES,
                'crafts' => array_values(Category::cachedActiveNames()),
            ],
            'plans' => Plan::query()->orderBy('type')->orderBy('id')->get(['id', 'name']),
            'employers' => $employers,
            // An object even when empty: [] would reach the page as a JavaScript array.
            'filters' => (object) [...$filters, ...$joined->toArray()],
            'callRule' => $this->callRule(),
            'callCounts' => $this->callCounts(User::where('role', 'employer')->whereDoesntHave('teamMembership'), $seesCalls),
        ]);
    }

    /**
     * The filters both lists have. The join dates are read by {@see DayRange}.
     *
     * @return array<string, array<int, mixed>>
     */
    private function sharedRules(Request $request): array
    {
        // What was said on a call is for admins who may see the calls.
        $answers = $request->user()->adminCan('verification_calls', AdminAccess::VIEW) ? CallAnalysis::RESPONSES : [];

        return [
            'q' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'in:active,suspended'],
            'kyc' => ['nullable', 'string', 'in:verified,pending,rejected,none'],
            'signup' => ['nullable', 'string', 'in:finished,unfinished'],
            'docs' => ['nullable', Rule::in(AdminDocuments::FILTERS)],
            'call' => ['nullable', Rule::in([...self::CALL_FILTERS, ...$answers])],
        ];
    }

    /**
     * @param  Builder<User>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyShared(Builder $query, array $filters, DayRange $joined, string $profile): void
    {
        $query
            ->when($filters['q'] ?? null, fn (Builder $q, string $term) => AdminSearch::accounts($q, $term))
            ->when($filters['state'] ?? null, fn (Builder $q, string $state) => $q->whereHas($profile, fn (Builder $p) => $p->where('state', $state)))
            ->when($filters['city'] ?? null, fn (Builder $q, string $city) => $q->whereHas($profile, fn (Builder $p) => $p->where('city', $city)))
            ->when(($filters['status'] ?? null) === 'suspended', fn (Builder $q) => $q->whereNotNull('suspended_at'))
            ->when(($filters['status'] ?? null) === 'active', fn (Builder $q) => $q->whereNull('suspended_at'))
            ->when($filters['kyc'] ?? null, fn (Builder $q, string $kyc) => $this->withKyc($q, $kyc))
            ->when($filters['signup'] ?? null, function (Builder $q, string $signup) use ($profile) {
                $stopped = fn (Builder $who) => $profile === 'workerProfile' ? WorkerSetup::whereStopped($who) : EmployerSetup::whereStopped($who);
                $signup === 'unfinished' ? $q->where($stopped) : $q->whereNot($stopped);
            })
            ->when($filters['docs'] ?? null, fn (Builder $q, string $docs) => AdminDocuments::filter($q, $docs))
            ->when($filters['call'] ?? null, fn (Builder $q, string $call) => $this->withCall($q, $call))
            ->when(in_array($filters['call'] ?? null, self::CALL_MADE, true), fn (Builder $q) => $q->orderByDesc(VerificationCall::query()
                ->selectRaw('max(started_at)')
                ->whereColumn('verification_calls.user_id', 'users.id')
                ->whereNotIn('status', VerificationCall::NOT_DIALLED)))
            // "Call booked" is a queue: who is rung next comes first.
            ->when(($filters['call'] ?? null) === 'booked', fn (Builder $q) => $q->orderBy(VerificationCall::query()
                ->selectRaw('min(scheduled_at)')
                ->whereColumn('verification_calls.user_id', 'users.id')
                ->where('status', ScreeningCallStatus::Scheduled->value)));

        $joined->apply($query);
    }

    /**
     * Accounts by the AI calls about their KYC ({@see CALL_FILTERS}).
     *
     * @param  Builder<User>  $query
     */
    private function withCall(Builder $query, string $call): void
    {
        $notMade = VerificationCall::NOT_DIALLED;
        // How the newest call made went, as the column shows it, whatever is booked next.
        $newest = fn (ScreeningCallStatus ...$statuses) => $query->whereHas('latestDialledVerificationCall', fn (Builder $c) => $c
            ->whereIn('verification_calls.status', array_column($statuses, 'value')));

        match ($call) {
            'called' => $query->whereHas('verificationCalls', fn (Builder $c) => $c->whereNotIn('status', $notMade)),
            // Still to be rung: a KYC already sent or verified needs no call.
            'not_called' => $query->whereDoesntHave('verificationCalls', fn (Builder $c) => $c->whereNotIn('status', $notMade))
                ->whereDoesntHave('kyc', fn (Builder $k) => $k->whereIn('status', [KycStatus::Verified->value, KycStatus::Pending->value])),
            'answered' => $newest(ScreeningCallStatus::Completed),
            'missed' => $newest(ScreeningCallStatus::NoAnswer, ScreeningCallStatus::Busy),
            'failed' => $newest(ScreeningCallStatus::Failed),
            'positive', 'neutral', 'negative' => $query->whereHas('latestDialledVerificationCall', fn (Builder $c) => $c->where('verification_calls.response', $call)),
            'booked' => $query->whereHas('verificationCalls', fn (Builder $c) => $c->where('status', ScreeningCallStatus::Scheduled->value)),
        };
    }

    /**
     * How many accounts each "AI call" button shows; '' is everyone. What was
     * said is counted only for admins who may see the calls.
     *
     * @param  Builder<User>  $accounts
     * @return array<string, int>
     */
    private function callCounts(Builder $accounts, bool $seesCalls): array
    {
        $keys = [...($seesCalls ? CallAnalysis::RESPONSES : []), 'answered', 'missed', 'failed', 'booked', 'not_called'];

        return ['' => (clone $accounts)->count(), ...collect($keys)
            ->mapWithKeys(fn (string $key) => [$key => (clone $accounts)->tap(fn (Builder $q) => $this->withCall($q, $key))->count()])
            ->all()];
    }

    /**
     * Accounts whose KYC has this status; "none" is KYC never sent.
     *
     * @param  Builder<User>  $query
     */
    private function withKyc(Builder $query, string $kyc): void
    {
        $kyc === 'none'
            ? $query->whereDoesntHave('kyc')
            : $query->whereHas('kyc', fn (Builder $k) => $k->where('status', $kyc));
    }

    /**
     * When the AI rings about KYC, for the line above both lists. Null while KYC
     * verification is switched off, since nobody is rung then.
     *
     * @return array{on: bool, when: string, text: string}|null
     */
    private function callRule(): ?array
    {
        return Verification::enabled() ? VerificationCalls::rule() : null;
    }

    /**
     * The "AI call" cell on both lists: "Not called" ("No call needed" once the
     * KYC is sent or verified), or the newest call's result with the time it was made (IST). `next` is the coming KYC call; `why` says why
     * none is coming, and both are null once the KYC is sent or verified. What was
     * said, and the popup, are for admins who may see the calls.
     *
     * @return array{label: string, tone: string, at: string|null, next: string|null, why: string|null, response: string|null, outcome: string|null, seconds: int|null, audio: bool, open: bool}
     */
    private function aiCallCell(User $user, bool $seesCalls): array
    {
        $call = $user->latestDialledVerificationCall ?? $user->latestVerificationCall;
        $next = $this->verificationCalls->nextCallFor($user);
        $coming = in_array($next['state'], ['planned', 'booked'], true);
        $about = [
            'next' => $coming ? $next['label'] : null,
            'open' => $seesCalls && $call !== null && $call->status !== ScreeningCallStatus::Scheduled,
            'response' => $seesCalls ? $call?->response : null,
            'outcome' => $seesCalls ? $call?->outcome : null,
            'seconds' => $seesCalls ? $call?->duration_seconds : null,
            'audio' => $seesCalls && filled($call?->recording_path),
            'why' => $coming || in_array($next['state'], ['not_needed', 'ringing'], true) ? null : $next['label'],
        ];

        // A booked call has not been made yet, so `next` tells about it.
        if ($call === null || $call->status === ScreeningCallStatus::Scheduled) {
            // KYC sent or verified before any call: there is nothing to ring about.
            return in_array($user->kyc?->status, [KycStatus::Verified, KycStatus::Pending], true)
                ? ['label' => 'No call needed', 'tone' => 'emerald', 'at' => null, ...$about, 'why' => $next['label']]
                : ['label' => 'Not called', 'tone' => 'muted', 'at' => null, ...$about];
        }

        $when = $call->started_at ?? $call->scheduled_at ?? $call->created_at;

        return [
            'label' => $call->status === ScreeningCallStatus::Completed ? 'Picked up' : $call->status->label(),
            'tone' => match ($call->status) {
                ScreeningCallStatus::Completed => 'emerald',
                ScreeningCallStatus::Failed, ScreeningCallStatus::Cancelled => 'rose',
                ScreeningCallStatus::NoAnswer, ScreeningCallStatus::Busy => 'amber',
                default => 'sky',
            },
            'at' => $when?->timezone(config('app.display_timezone'))->format('d M Y, h:i A'),
            ...$about,
        ];
    }

    /** A karigar's résumé, for the viewer on the list. */
    public function resume(User $user): StreamedResponse
    {
        $path = $user->isWorker() ? $user->workerProfile?->resume_path : null;
        abort_if($path === null || ! Storage::disk('private')->exists($path), 404);

        return Storage::disk('private')->response($path);
    }

    public function karigars(Request $request): Response
    {
        $filters = $request->validate([
            ...$this->sharedRules($request),
            'skill' => ['nullable', 'string', 'max:60'],
            'available' => ['nullable', 'boolean'],
            'exp_min' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'exp_max' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'gender' => ['nullable', 'in:male,female,other'],
            'education' => ['nullable', Rule::in(ReferenceData::EDUCATION_LEVELS)],
            'language' => ['nullable', Rule::in(ReferenceData::SPOKEN_LANGUAGES)],
        ]);
        $joined = DayRange::fromRequest($request);
        $seesKyc = $request->user()->adminCan('kyc', AdminAccess::VIEW);
        $seesCalls = $request->user()->adminCan('verification_calls', AdminAccess::VIEW);
        $onProfile = fn (Builder $q, callable $where) => $q->whereHas('workerProfile', $where);

        $workers = User::where('role', 'worker')
            ->with(
                'workerProfile:id,user_id,resume_path,skills,city,state,phone,available,experience_years,screening_calls_opted_out',
                'kyc',
                'latestDigilockerCheck',
                'teamMembership',
                'latestVerificationCall',
                'latestDialledVerificationCall',
            )
            ->tap(fn (Builder $q) => $this->applyShared($q, $filters, $joined, 'workerProfile'))
            ->when($filters['skill'] ?? null, fn ($q, $skill) => $onProfile($q, fn ($p) => $p->whereJsonContains('skills', $skill)))
            ->when(isset($filters['available']), fn ($q) => $onProfile($q, fn ($p) => $p->where('available', (bool) $filters['available'])))
            // Blank years stay out of both: nobody knows whether they fit.
            ->when(isset($filters['exp_min']), fn ($q) => $onProfile($q, fn ($p) => $p->where('experience_years', '>=', (int) $filters['exp_min'])))
            ->when(isset($filters['exp_max']), fn ($q) => $onProfile($q, fn ($p) => $p->where('experience_years', '<=', (int) $filters['exp_max'])))
            ->when($filters['gender'] ?? null, fn ($q, $gender) => $onProfile($q, fn ($p) => $p->where('gender', $gender)))
            ->when($filters['education'] ?? null, fn ($q, $education) => $onProfile($q, fn ($p) => $p->where('education', $education)))
            ->when($filters['language'] ?? null, fn ($q, $language) => $onProfile($q, fn ($p) => $p->whereJsonContains('spoken_languages', $language)))
            ->latest()
            ->paginate(AdminList::perPage())
            ->withQueryString()
            ->through(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                // "Karigar 8379" is the system's stand-in: sign-up was left before the name.
                'name_missing' => EmployerSetup::isPlaceholderName($u->name),
                'stopped_at' => WorkerSetup::stoppedAt($u),
                'phone' => $u->phone ?? $u->workerProfile?->phone,
                'email' => $u->email,
                'skills' => $u->workerProfile?->skills ?? [],
                'city' => $u->workerProfile?->city,
                'state' => $u->workerProfile?->state,
                'experience' => $u->workerProfile?->experience_years,
                'available' => (bool) ($u->workerProfile?->available ?? false),
                'kyc' => $u->kyc?->status->value,
                'documents' => AdminDocuments::cell($u, $seesKyc),
                'ai_call' => $this->aiCallCell($u, $seesCalls),
                'suspended' => $u->suspended_at !== null,
                'joined' => $u->created_at?->timezone(config('app.display_timezone'))->format('d M Y, h:i A'),
            ]);

        return Inertia::render('admin/Karigars', [
            'workers' => $workers,
            'filters' => (object) [...$filters, ...$joined->toArray()],
            'options' => ['education' => ReferenceData::EDUCATION_LEVELS, 'languages' => ReferenceData::SPOKEN_LANGUAGES],
            'callRule' => $this->callRule(),
            'callCounts' => $this->callCounts(User::where('role', 'worker'), $seesCalls),
        ]);
    }
}
