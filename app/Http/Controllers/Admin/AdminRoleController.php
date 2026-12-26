<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminRole;
use App\Services\AdminTeam;
use App\Support\AdminAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin → Roles & permissions (26 Dec 2026): what each role may view or manage.
 * An admin can only create or edit a role within the access they hold themselves.
 */
class AdminRoleController extends Controller
{
    public function index(Request $request, AdminTeam $team): Response
    {
        $actor = $request->user();

        $roles = AdminRole::query()
            ->withCount('users')
            ->orderByDesc('is_super')
            ->orderBy('name')
            ->get()
            ->map(fn (AdminRole $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'description' => $role->description,
                'is_super' => $role->is_super,
                'admins' => $role->users_count,
                'permissions' => $role->grantedSections(),
                'can_edit' => $team->canEditRole($actor, $role),
                'can_delete' => $team->canEditRole($actor, $role) && $role->users_count === 0,
            ])
            ->values();

        return Inertia::render('admin/Roles', [
            'roles' => $roles,
            'sections' => collect(AdminAccess::SECTIONS)
                ->map(fn (array $section, string $key) => ['key' => $key, 'label' => $section[0], 'description' => $section[1]])
                ->values(),
            // What the signed-in admin holds, so the matrix can grey out what they cannot give.
            'actorLevels' => $actor->adminAccess()['sections'],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('admin_roles', 'name')],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['in:view,manage,none'],
        ]);

        $permissions = AdminAccess::clean($data['permissions']);

        if (! $request->user()->adminHolds($permissions)) {
            return back()->with('error', __('This role would give access you do not have, so you cannot save it.'));
        }

        $role = AdminRole::query()->create([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'permissions' => $permissions,
            'is_super' => false,
        ]);

        return back()->with('success', __('The role :name is saved.', ['name' => $role->name]));
    }

    public function update(Request $request, AdminRole $role, AdminTeam $team): RedirectResponse
    {
        if (! $team->canEditRole($request->user(), $role)) {
            return back()->with('error', $role->is_super
                ? __('The super admin role always has full access, so it cannot be changed.')
                : __('You can only edit a role whose access you hold yourself.'));
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('admin_roles', 'name')->ignore($role->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['in:view,manage,none'],
        ]);

        $permissions = AdminAccess::clean($data['permissions']);

        if (! $request->user()->adminHolds($permissions)) {
            return back()->with('error', __('This role would give access you do not have, so you cannot save it.'));
        }

        $role->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'permissions' => $permissions,
        ]);

        return back()->with('success', __('The role :name is saved. Its admins get the new access on their next page load.', ['name' => $role->name]));
    }

    public function destroy(Request $request, AdminRole $role, AdminTeam $team): RedirectResponse
    {
        if (! $team->canEditRole($request->user(), $role)) {
            return back()->with('error', __('This role cannot be deleted by you.'));
        }

        if ($role->users()->exists()) {
            return back()->with('error', __('Move the admins in this role to another role first.'));
        }

        $name = $role->name;
        $role->delete();

        return back()->with('success', __('The role :name is deleted.', ['name' => $name]));
    }
}
