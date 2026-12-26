<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Exceptions\AccountDeletionRefused;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountDeletion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    /**
     * Paginated, searchable user list with role & status filters.
     */
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'string', 'in:worker,employer,admin'],
            'status' => ['nullable', 'string', 'in:active,suspended'],
        ]);

        $users = User::query()
            ->with('employerProfile:id,user_id,contact_quota_bonus')
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(
                fn ($sub) => $sub->where('name', 'ilike', "%{$term}%")
                    ->orWhere('email', 'ilike', "%{$term}%")
                    ->when(preg_replace('/\D/', '', $term), fn ($q, $digits) => $q->orWhere('phone', 'like', "%{$digits}%"))
            ))
            ->when($filters['role'] ?? null, fn ($q, $role) => $q->where('role', $role))
            ->when(($filters['status'] ?? null) === 'suspended', fn ($q) => $q->whereNotNull('suspended_at'))
            ->when(($filters['status'] ?? null) === 'active', fn ($q) => $q->whereNull('suspended_at'))
            ->latest()
            ->paginate(50)
            ->withQueryString()
            ->through(function (User $u) {
                $isEmployer = $u->role === UserRole::Employer;

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    // Most accounts sign up by phone OTP and only have a placeholder email.
                    'email' => $u->contactEmail(),
                    'phone' => $u->phone,
                    'role' => $u->role->value,
                    'suspended' => $u->suspended_at !== null,
                    'created_at' => $u->created_at?->diffForHumans(),
                    'joined' => $u->created_at?->timezone(config('app.display_timezone'))->format('d M Y, h:i A'),
                    'is_employer' => $isEmployer,
                    'quota_bonus' => $isEmployer ? (int) ($u->employerProfile?->contact_quota_bonus ?? 0) : null,
                    'quota_total' => $isEmployer ? $u->contactDatabaseQuota() : null,
                ];
            });

        return Inertia::render('admin/Users', [
            'users' => $users,
            'filters' => $filters,
        ]);
    }

    public function suspend(User $user, Request $request): RedirectResponse
    {
        if ($user->id === $request->user()->id) {
            return back()->with('error', __('You cannot suspend your own account.'));
        }

        if ($user->role === UserRole::Admin) {
            return back()->with('error', __('Admin accounts cannot be suspended.'));
        }

        $user->forceFill(['suspended_at' => now()])->save();

        return back()->with('success', __(':name has been suspended.', ['name' => $user->name]));
    }

    public function unsuspend(User $user): RedirectResponse
    {
        $user->forceFill(['suspended_at' => null])->save();

        return back()->with('success', __(':name has been reinstated.', ['name' => $user->name]));
    }

    /**
     * Permanently delete a user account, the same way its owner would
     * ({@see AccountDeletion}): plans stopped at Razorpay first, invoices and
     * the reviews they wrote kept, files deleted, the rest cascades. The shared
     * test logins are not protected here: an admin deletes them on purpose.
     */
    public function destroy(User $user, Request $request, AccountDeletion $deletion): RedirectResponse
    {
        if ($user->id === $request->user()->id) {
            return back()->with('error', __('You cannot delete your own account.'));
        }

        if ($user->role === UserRole::Admin) {
            return back()->with('error', __('Admin accounts cannot be deleted.'));
        }

        $name = $user->name;

        try {
            $deletion->delete($user);
        } catch (AccountDeletionRefused $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __(':name has been permanently deleted.', ['name' => $name]));
    }

    /**
     * Grant/adjust an employer's bonus worker-database contacts (on top of plan quota).
     */
    public function updateQuota(User $user, Request $request): RedirectResponse
    {
        abort_unless($user->role === UserRole::Employer, 403);

        $data = $request->validate([
            'contact_quota_bonus' => ['required', 'integer', 'min:0', 'max:1000000'],
        ]);

        $user->employerProfile()->firstOrCreate([])->update([
            'contact_quota_bonus' => $data['contact_quota_bonus'],
        ]);

        return back()->with('success', __('Extra Karigar Database contacts for :name set to :n (AI credits are added under AI Credits).', ['name' => $user->name, 'n' => $data['contact_quota_bonus']]));
    }
}
