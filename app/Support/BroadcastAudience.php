<?php

namespace App\Support;

use App\Enums\KycStatus;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * Who a message sent by hand goes to: the pushes on Admin → Push Notifications and
 * the emails on Admin → Email Templates. Karigars or employers, and of those
 * everyone, one person, a city, a category, everyone at one point of their KYC, or
 * everyone who left sign-up halfway.
 *
 * Suspended accounts and employers' staff never get one. A group skips karigars who
 * switched "Available for work" off; one picked by name still gets it.
 */
final class BroadcastAudience
{
    /** "worker" is one person, karigar or employer: the name is older than employers here. */
    public const TYPES = ['all', 'worker', 'city', 'category', 'kyc', 'unfinished'];

    /**
     * The KYC states to choose from, worded to follow "Karigars" or "Employers".
     *
     * @var array<string, string>
     */
    public const KYC = [
        'none' => 'KYC not done',
        'missing' => 'KYC document missing',
        'rejected' => 'KYC rejected',
        'pending' => 'KYC waiting for review',
        'verified' => 'KYC verified',
    ];

    /**
     * @return array<string, array<int, ValidationRule|string|\Stringable>>
     */
    public static function rules(): array
    {
        return [
            'role' => ['nullable', 'in:worker,employer'],
            'audience' => ['required', Rule::in(self::TYPES)],
            'worker_id' => ['required_if:audience,worker', 'nullable', 'integer', 'exists:users,id'],
            'city' => ['required_if:audience,city', 'nullable', 'string', 'max:120'],
            'category' => ['required_if:audience,category', 'nullable', 'string', 'max:120'],
            'kyc' => ['required_if:audience,kyc', 'nullable', Rule::in(array_keys(self::KYC))],
        ];
    }

    /**
     * @param  array<string, mixed>  $data  validated by {@see rules()}
     * @return Builder<User>
     */
    public static function query(array $data): Builder
    {
        $role = self::role($data);
        $profile = $role === UserRole::Worker ? 'workerProfile' : 'employerProfile';
        $crafts = $role === UserRole::Worker ? 'skills' : 'hiring_categories';

        $query = self::people($role);

        match ($data['audience']) {
            'worker' => $query->whereKey($data['worker_id']),
            'city' => $query->whereHas($profile, fn (Builder $p) => $p->where('city', $data['city'])),
            'category' => $query->whereHas($profile, fn (Builder $p) => $p->whereJsonContains($crafts, $data['category'])),
            'kyc' => self::atKyc($query, $data['kyc']),
            'unfinished' => $role === UserRole::Worker
                ? RequiredLocation::whereSignUpUnfinished($query)
                : EmployerSetup::whereNeeded($query),
            default => null,
        };

        if ($role === UserRole::Worker && $data['audience'] !== 'worker') {
            $query->whereDoesntHave('workerProfile', fn (Builder $p) => $p->where('available', false));
        }

        return $query;
    }

    /**
     * Everybody of a role who may be written to.
     *
     * @return Builder<User>
     */
    public static function people(UserRole $role): Builder
    {
        return User::query()->where('role', $role)->whereNull('suspended_at')->whereDoesntHave('teamMembership');
    }

    /**
     * Up to 20 people of a role for the "One person" search box.
     *
     * @return array<int, array{id: int, name: string, phone: string|null, email: string|null}>
     */
    public static function search(mixed $role, string $term, bool $withEmail = false): array
    {
        return self::people($role === UserRole::Employer->value ? UserRole::Employer : UserRole::Worker)
            ->when($withEmail, fn (Builder $q) => $q->withRealEmail())
            ->when(trim($term) !== '', fn (Builder $q) => AdminSearch::accounts($q, $term))
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name', 'phone', 'email'])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'phone' => $u->phone, 'email' => $u->contactEmail()])
            ->all();
    }

    /**
     * What to keep with a sent message, so its row can still say who it was for.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    public static function target(array $data): ?array
    {
        $about = match ($data['audience']) {
            'worker' => ['worker_id' => (int) $data['worker_id'], 'worker_name' => User::find($data['worker_id'])?->name],
            'city' => ['city' => $data['city']],
            'category' => ['category' => $data['category']],
            'kyc' => ['kyc' => $data['kyc']],
            default => [],
        };

        if (self::role($data) === UserRole::Employer) {
            $about['role'] = UserRole::Employer->value;
        }

        return $about === [] ? null : $about;
    }

    /**
     * "All karigars", "Employer: Naina", "Karigars, KYC not done".
     *
     * @param  array<string, mixed>|null  $target  as {@see target()} made it
     */
    public static function label(string $audience, ?array $target): string
    {
        $employers = ($target['role'] ?? null) === UserRole::Employer->value;
        $many = $employers ? 'Employers' : 'Karigars';

        return match ($audience) {
            'worker' => ($employers ? 'Employer: ' : 'Karigar: ').($target['worker_name'] ?? $target['worker_id'] ?? '—'),
            'city' => "{$many}, city: ".($target['city'] ?? '—'),
            'category' => "{$many}, category: ".($target['category'] ?? '—'),
            'kyc' => "{$many}, ".(self::KYC[$target['kyc'] ?? ''] ?? 'KYC'),
            'unfinished' => "{$many}, profile not finished",
            default => 'All '.strtolower($many),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function role(array $data): UserRole
    {
        return UserRole::from(($data['role'] ?? null) ?: UserRole::Worker->value);
    }

    /**
     * @param  Builder<User>  $query
     */
    private static function atKyc(Builder $query, string $state): void
    {
        match ($state) {
            'none' => $query->whereDoesntHave('kyc'),
            // Sent, but without one of the documents (or an Aadhaar number typed
            // without its photo), and nobody has decided on it yet.
            'missing' => $query->whereHas('kyc', fn (Builder $k) => $k
                ->where('status', KycStatus::Pending->value)
                ->where(fn (Builder $q) => $q->where('has_missing_documents', true)
                    ->orWhere(fn (Builder $n) => $n->whereNotNull('aadhaar_number')->whereNull('aadhaar_doc_path')))),
            default => $query->whereHas('kyc', fn (Builder $k) => $k->where('status', $state)),
        };
    }
}
