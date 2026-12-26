<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ScreeningCallStatus;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\User;
use App\Support\ReferenceData;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Separate admin directories for employers and karigars (workers),
 * with search and location-based filters.
 */
class DirectoryController extends Controller
{
    public function employers(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'in:active,suspended'],
        ]);

        $employers = User::where('role', 'employer')
            ->whereDoesntHave('teamMembership') // owners only, not staff accounts
            ->with('employerProfile', 'kyc:id,user_id,status')
            ->withCount('jobListings')
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($sub) => $sub
                ->where('name', 'ilike', "%{$term}%")
                ->orWhere('email', 'ilike', "%{$term}%")
                ->orWhere('phone', 'like', "%{$term}%")
                ->orWhereHas('employerProfile', fn ($p) => $p->where('company_name', 'ilike', "%{$term}%"))))
            ->when($filters['state'] ?? null, fn ($q, $state) => $q->whereHas('employerProfile', fn ($p) => $p->where('state', $state)))
            ->when($filters['city'] ?? null, fn ($q, $city) => $q->whereHas('employerProfile', fn ($p) => $p->where('city', $city)))
            ->when(($filters['status'] ?? null) === 'suspended', fn ($q) => $q->whereNotNull('suspended_at'))
            ->when(($filters['status'] ?? null) === 'active', fn ($q) => $q->whereNull('suspended_at'))
            ->latest()
            ->paginate(50)
            ->withQueryString()
            ->through(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'company' => $u->employerProfile?->company_name,
                'phone' => $u->phone ?? $u->employerProfile?->phone,
                'email' => $u->email,
                'city' => $u->employerProfile?->city,
                'state' => $u->employerProfile?->state,
                'jobs' => $u->job_listings_count,
                'plan' => $u->activeSubscription()?->plan->name,
                'kyc' => $u->kyc?->status->value,
                'suspended' => $u->suspended_at !== null,
                'joined' => $u->created_at?->timezone(config('app.display_timezone'))->format('d M Y, h:i A'),
                // For the Edit popup (QA 17 Dec 2026).
                'profile' => [
                    'name' => $u->name,
                    'email' => str_ends_with((string) $u->email, '@phone.karigar') ? '' : (string) $u->email,
                    'hiring_as' => $u->employerProfile?->hiring_as,
                    'company_name' => $u->employerProfile?->company_name,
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
            'employers' => $employers,
            'filters' => $filters,
        ]);
    }

    /**
     * The "AI call" cell on the karigar list: "Not called", or the newest call's result
     * with the time it was made (IST).
     *
     * @return array{label: string, tone: string, at: string|null}
     */
    private function aiCallCell(User $user): array
    {
        $call = $user->latestVerificationCall;

        if ($call === null) {
            return ['label' => 'Not called', 'tone' => 'muted', 'at' => null];
        }

        $when = $call->started_at ?? $call->scheduled_at ?? $call->created_at;

        return [
            'label' => $call->status->label(),
            'tone' => match ($call->status) {
                ScreeningCallStatus::Completed => 'emerald',
                ScreeningCallStatus::Failed, ScreeningCallStatus::Cancelled => 'rose',
                ScreeningCallStatus::NoAnswer, ScreeningCallStatus::Busy => 'amber',
                default => 'sky',
            },
            'at' => $when?->timezone(config('app.display_timezone'))->format('d M Y, h:i A'),
        ];
    }

    public function karigars(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'skill' => ['nullable', 'string', 'max:60'],
            'kyc' => ['nullable', 'string', 'in:verified,pending,none'],
            'available' => ['nullable', 'boolean'],
        ]);

        $workers = User::where('role', 'worker')
            ->with(
                'workerProfile:id,user_id,skills,city,state,phone,available,experience_years',
                'kyc:id,user_id,status',
                'latestVerificationCall',
            )
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($sub) => $sub
                ->where('name', 'ilike', "%{$term}%")
                ->orWhere('email', 'ilike', "%{$term}%")
                ->orWhere('phone', 'like', "%{$term}%")))
            ->when($filters['state'] ?? null, fn ($q, $state) => $q->whereHas('workerProfile', fn ($p) => $p->where('state', $state)))
            ->when($filters['city'] ?? null, fn ($q, $city) => $q->whereHas('workerProfile', fn ($p) => $p->where('city', $city)))
            ->when($filters['skill'] ?? null, fn ($q, $skill) => $q->whereHas('workerProfile', fn ($p) => $p->whereJsonContains('skills', $skill)))
            ->when(($filters['kyc'] ?? null) === 'verified', fn ($q) => $q->whereHas('kyc', fn ($k) => $k->where('status', 'verified')))
            ->when(($filters['kyc'] ?? null) === 'pending', fn ($q) => $q->whereHas('kyc', fn ($k) => $k->where('status', 'pending')))
            ->when(($filters['kyc'] ?? null) === 'none', fn ($q) => $q->whereDoesntHave('kyc'))
            ->when(isset($filters['available']), fn ($q) => $q->whereHas('workerProfile', fn ($p) => $p->where('available', $filters['available'])))
            ->latest()
            ->paginate(50)
            ->withQueryString()
            ->through(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'phone' => $u->phone ?? $u->workerProfile?->phone,
                'email' => $u->email,
                'skills' => $u->workerProfile?->skills ?? [],
                'city' => $u->workerProfile?->city,
                'state' => $u->workerProfile?->state,
                'experience' => $u->workerProfile?->experience_years,
                'available' => (bool) ($u->workerProfile?->available ?? false),
                'kyc' => $u->kyc?->status->value,
                'ai_call' => $this->aiCallCell($u),
                'suspended' => $u->suspended_at !== null,
                'joined' => $u->created_at?->timezone(config('app.display_timezone'))->format('d M Y, h:i A'),
            ]);

        return Inertia::render('admin/Karigars', [
            'workers' => $workers,
            'filters' => $filters,
        ]);
    }
}
