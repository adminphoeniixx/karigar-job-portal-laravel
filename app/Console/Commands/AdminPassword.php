<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Sets an admin's password from the server console (26 Dec 2026): the way back in
 * when the reset email does not arrive. Ends every "remember me" session of that admin.
 */
class AdminPassword extends Command
{
    protected $signature = 'admin:password
        {email : The admin\'s sign-in email}
        {--password= : The new password; asked for when left out, so it stays out of shell history}';

    protected $description = 'Set a new password for an admin account, from the server console';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));

        $admin = User::query()->where('email', $email)->where('role', UserRole::Admin)->first();

        if ($admin === null) {
            $this->error("No admin account has the email {$email}.");

            return self::FAILURE;
        }

        $password = (string) ($this->option('password') ?? $this->secret('New password'));

        $errors = Validator::make(['password' => $password], ['password' => ['required', 'string', Password::defaults()]])->errors()->all();

        if ($errors !== []) {
            $this->error(implode(' ', $errors));

            return self::FAILURE;
        }

        if ($this->option('password') === null && $this->secret('Repeat the new password') !== $password) {
            $this->error('The two passwords do not match.');

            return self::FAILURE;
        }

        $admin->forceFill([
            'password' => $password,
            'remember_token' => Str::random(60),
        ])->save();

        $this->info("The password for {$admin->email} is changed. Sign in with it now.");

        if ($admin->isSuspended()) {
            $this->warn('This account is suspended, so it still cannot sign in. Reinstate it under Admin → Admin team.');
        }

        return self::SUCCESS;
    }
}
