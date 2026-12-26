<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Exceptions\AdminTeamRefused;
use App\Models\AdminRole;
use App\Models\User;
use App\Support\AdminAccess;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Throwable;

/**
 * Who may hold admin access, and who may change whom (26 Dec 2026).
 *
 * The rules, in one place so the panel and the console commands agree:
 * - An admin only hands out access they hold themselves. The super admin holds all.
 * - An admin only changes an admin whose access they fully hold. Only the super
 *   admin changes the super admin.
 * - Nobody changes, suspends or demotes their own account here.
 * - At least one active super admin always remains.
 */
class AdminTeam
{
    /**
     * Make an admin account. It gets a random password nobody knows, and an email
     * with a link to choose its own.
     *
     * @param  array{name: string, email: string, phone?: string|null, admin_role_id: int}  $data
     */
    public function create(array $data, User $actor): User
    {
        $role = AdminRole::query()->findOrFail($data['admin_role_id']);
        $this->assertCanGive($actor, $role);

        $admin = User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'role' => UserRole::Admin,
            'admin_role_id' => $role->id,
            'password' => Str::password(48),
            'email_verified_at' => now(),
        ]);

        try {
            $this->sendSetupLink($admin);
        } catch (Throwable) {
            throw new AdminTeamRefused(
                __(':name was added, but the email with the setup link could not be sent. Use "Send reset link" on their row to try again.', ['name' => $admin->name]),
            );
        }

        return $admin;
    }

    public function changeRole(User $admin, AdminRole $role, User $actor): void
    {
        $this->assertNotSelf($actor, $admin);
        $this->assertCanChange($actor, $admin);
        $this->assertCanGive($actor, $role);

        if ($admin->adminRole?->is_super && ! $role->is_super) {
            $this->assertNotLastSuper($admin);
        }

        $admin->forceFill(['admin_role_id' => $role->id])->save();
    }

    public function suspend(User $admin, User $actor): void
    {
        $this->assertNotSelf($actor, $admin);
        $this->assertCanChange($actor, $admin);

        if ($admin->isSuspended()) {
            return;
        }

        $this->assertNotLastSuper($admin);

        $admin->forceFill(['suspended_at' => now()])->save();
    }

    public function reinstate(User $admin, User $actor): void
    {
        $this->assertNotSelf($actor, $admin);
        $this->assertCanChange($actor, $admin);

        $admin->forceFill(['suspended_at' => null])->save();
    }

    /**
     * Email the admin a link to choose a new password. Used for "I forgot it" when
     * another admin is the one who can help, or when the admin asks for their own link.
     */
    public function sendResetLink(User $admin, User $actor): void
    {
        if (! $actor->is($admin)) {
            $this->assertCanChange($actor, $admin);
        }

        try {
            $status = $this->sendSetupLink($admin);
        } catch (Throwable) {
            throw new AdminTeamRefused(__('The reset email could not be sent. Try again in a minute.'));
        }

        if ($status !== Password::RESET_LINK_SENT) {
            throw new AdminTeamRefused(__('A reset link was sent a moment ago. Wait a minute, then try again.'));
        }
    }

    /**
     * Switch an admin's two-factor sign-in off, for a lost phone. They set it up again
     * before the admin panel opens for them.
     */
    public function resetTwoFactor(User $admin, User $actor): void
    {
        $this->assertNotSelf($actor, $admin);
        $this->assertCanChange($actor, $admin);

        app(DisableTwoFactorAuthentication::class)($admin);
    }

    /**
     * Whether this admin may change another admin at all (role, suspension, reset).
     */
    public function canChange(User $actor, User $admin): bool
    {
        if (! $admin->isAdmin() || $actor->is($admin) || ! $actor->adminCan('admins', AdminAccess::MANAGE)) {
            return false;
        }

        if ($actor->adminRole?->is_super) {
            return true;
        }

        if ($admin->adminRole?->is_super) {
            return false;
        }

        return $actor->adminHolds($admin->adminRole?->grantedSections() ?? []);
    }

    /**
     * Whether this admin may hand out a role: they must hold everything it gives.
     */
    public function canGive(User $actor, AdminRole $role): bool
    {
        return $actor->adminHolds($role->grantedSections());
    }

    /**
     * Whether this admin may edit or delete a role: they must hold all of it now.
     */
    public function canEditRole(User $actor, AdminRole $role): bool
    {
        return ! $role->is_super && $this->canGive($actor, $role);
    }

    public function activeSuperCount(): int
    {
        return User::query()
            ->where('role', UserRole::Admin)
            ->whereNull('suspended_at')
            ->whereHas('adminRole', fn ($q) => $q->where('is_super', true))
            ->count();
    }

    private function sendSetupLink(User $admin): string
    {
        return Password::sendResetLink(['email' => $admin->email]);
    }

    private function assertNotSelf(User $actor, User $admin): void
    {
        if ($actor->is($admin)) {
            throw new AdminTeamRefused(__('You cannot change your own admin account. Ask another admin.'));
        }
    }

    private function assertCanChange(User $actor, User $admin): void
    {
        if (! $admin->isAdmin()) {
            throw new AdminTeamRefused(__('That account is not an admin.'));
        }

        if (! $this->canChange($actor, $admin)) {
            throw new AdminTeamRefused(__('Only a super admin can change an admin with more access than you hold.'));
        }
    }

    /**
     * The reason this admin may not hand out a role, or null when they may.
     */
    public function roleRefusal(User $actor, AdminRole $role): ?string
    {
        if ($this->canGive($actor, $role)) {
            return null;
        }

        return __('The role ":role" gives access you do not have, so you cannot give it out.', ['role' => $role->name]);
    }

    private function assertCanGive(User $actor, AdminRole $role): void
    {
        $refusal = $this->roleRefusal($actor, $role);

        if ($refusal !== null) {
            throw new AdminTeamRefused($refusal);
        }
    }

    private function assertNotLastSuper(User $admin): void
    {
        $isActiveSuper = $admin->adminRole?->is_super && ! $admin->isSuspended();

        if ($isActiveSuper && $this->activeSuperCount() <= 1) {
            throw new AdminTeamRefused(__('At least one active super admin must remain. Make another super admin first.'));
        }
    }
}
