<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Exceptions\AdminTeamRefused;
use App\Http\Controllers\Controller;
use App\Models\AdminRole;
use App\Models\User;
use App\Services\AdminTeam;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin → Admin team (26 Dec 2026): the admin accounts, the role each one holds,
 * and the controls for their password and access. The rules are in AdminTeam.
 */
class AdminTeamController extends Controller
{
    public function index(Request $request, AdminTeam $team): Response
    {
        $actor = $request->user();

        $admins = User::query()
            ->with('adminRole:id,name,is_super')
            ->where('role', UserRole::Admin)
            ->orderBy('name')
            ->get()
            ->map(fn (User $admin) => [
                'id' => $admin->id,
                'name' => $admin->name,
                'email' => $admin->email,
                'phone' => $admin->phone,
                'role' => $admin->adminRole === null ? null : [
                    'id' => $admin->adminRole->id,
                    'name' => $admin->adminRole->name,
                    'is_super' => $admin->adminRole->is_super,
                ],
                'suspended' => $admin->isSuspended(),
                'two_factor' => $admin->hasEnabledTwoFactorAuthentication(),
                'is_self' => $actor->is($admin),
                'can_change' => $team->canChange($actor, $admin),
                'created_at' => $admin->created_at?->timezone(config('app.display_timezone'))->format('d M Y, h:i A'),
            ])
            ->values();

        $roles = AdminRole::query()
            ->orderByDesc('is_super')
            ->orderBy('name')
            ->get(['id', 'name', 'description', 'is_super'])
            ->map(fn (AdminRole $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'description' => $role->description,
                'is_super' => $role->is_super,
                // Roles this admin may hand out. The rest show greyed out.
                'can_give' => $team->canGive($actor, $role),
            ])
            ->values();

        return Inertia::render('admin/Team', [
            'admins' => $admins,
            'roles' => $roles,
        ]);
    }

    public function store(Request $request, AdminTeam $team): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:20', Rule::unique('users', 'phone')],
            'admin_role_id' => ['required', 'integer', Rule::exists('admin_roles', 'id')],
        ]);

        // A role the admin does not hold is refused before anything is saved. The reason goes on
        // the role field, so the form keeps what was typed and the dialog stays open.
        $role = AdminRole::query()->find($data['admin_role_id']);
        $refusal = $role === null ? null : $team->roleRefusal($request->user(), $role);

        if ($refusal !== null) {
            return back()->withErrors(['admin_role_id' => $refusal]);
        }

        try {
            $admin = $team->create($data, $request->user());
        } catch (AdminTeamRefused $e) {
            // Only the setup email can fail now: the admin exists, so the form closes and the note says what to do.
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __(':name is added. They have been emailed a link to choose their password.', ['name' => $admin->name]));
    }

    public function updateRole(Request $request, User $user, AdminTeam $team): RedirectResponse
    {
        $data = $request->validate([
            'admin_role_id' => ['required', 'integer', Rule::exists('admin_roles', 'id')],
        ]);

        $role = AdminRole::query()->findOrFail($data['admin_role_id']);

        try {
            $team->changeRole($user, $role, $request->user());
        } catch (AdminTeamRefused $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __(':name now has the role :role.', ['name' => $user->name, 'role' => $role->name]));
    }

    public function resetLink(Request $request, User $user, AdminTeam $team): RedirectResponse
    {
        try {
            $team->sendResetLink($user, $request->user());
        } catch (AdminTeamRefused $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('A password reset link was emailed to :email.', ['email' => $user->email]));
    }

    public function suspend(Request $request, User $user, AdminTeam $team): RedirectResponse
    {
        try {
            $team->suspend($user, $request->user());
        } catch (AdminTeamRefused $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __(':name is suspended and cannot sign in.', ['name' => $user->name]));
    }

    public function unsuspend(Request $request, User $user, AdminTeam $team): RedirectResponse
    {
        try {
            $team->reinstate($user, $request->user());
        } catch (AdminTeamRefused $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __(':name can sign in again.', ['name' => $user->name]));
    }

    /**
     * Switch an admin's two-factor sign-in off, for a lost phone. They set it up again at their next sign-in.
     */
    public function resetTwoFactor(Request $request, User $user, AdminTeam $team): RedirectResponse
    {
        try {
            $team->resetTwoFactor($user, $request->user());
        } catch (AdminTeamRefused $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __(':name will set up two-factor sign-in again at their next sign-in.', ['name' => $user->name]));
    }
}
