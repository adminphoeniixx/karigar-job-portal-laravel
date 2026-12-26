<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\AdminRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Makes an admin account from the server console (26 Dec 2026), for when nobody
 * can sign in to the panel. Takes the password the same way admin:password does.
 */
class AdminCreate extends Command
{
    protected $signature = 'admin:create
        {email : The email the admin signs in with}
        {--name= : Their name (defaults to the part of the email before @)}
        {--role= : The role name, such as "Super admin" (the default)}
        {--password= : The password; asked for when left out, so it stays out of shell history}';

    protected $description = 'Create an admin account with a role, from the server console';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));

        $existing = User::query()->where('email', $email)->first();

        if ($existing !== null) {
            $this->error($existing->isAdmin()
                ? "{$email} is already an admin. Use admin:password to set a new password."
                : "{$email} belongs to a karigar or employer account. Use a different email.");

            return self::FAILURE;
        }

        $role = $this->role();

        if ($role === null) {
            $this->error('No admin role called "'.$this->option('role').'". Roles are listed under Admin → Roles & permissions.');

            return self::FAILURE;
        }

        $password = $this->password();

        if ($password === null) {
            return self::FAILURE;
        }

        $admin = User::query()->create([
            'name' => $this->option('name') ?: explode('@', $email)[0],
            'email' => $email,
            'role' => UserRole::Admin,
            'admin_role_id' => $role->id,
            'password' => $password,
            'email_verified_at' => now(),
        ]);

        $this->info("Admin #{$admin->id} ({$admin->email}) created with the role \"{$role->name}\". Sign in at /admin/login.");

        return self::SUCCESS;
    }

    private function role(): ?AdminRole
    {
        $name = $this->option('role');

        if ($name === null || $name === '') {
            return AdminRole::superRole();
        }

        return AdminRole::query()->whereRaw('lower(name) = ?', [mb_strtolower(trim((string) $name))])->first();
    }

    private function password(): ?string
    {
        $password = (string) ($this->option('password') ?? $this->secret('Password'));

        $errors = Validator::make(['password' => $password], ['password' => ['required', 'string', Password::defaults()]])->errors()->all();

        if ($errors !== []) {
            $this->error(implode(' ', $errors));

            return null;
        }

        if ($this->option('password') === null && $this->secret('Repeat the password') !== $password) {
            $this->error('The two passwords do not match.');

            return null;
        }

        return $password;
    }
}
