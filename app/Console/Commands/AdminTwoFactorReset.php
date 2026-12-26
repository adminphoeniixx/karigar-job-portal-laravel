<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;

/**
 * Switches an admin's two-factor sign-in off from the server console (26 Dec 2026): the way back
 * in when the phone and the recovery codes are both lost. The admin sets it up again at their next
 * sign-in, before the admin panel opens.
 */
class AdminTwoFactorReset extends Command
{
    protected $signature = 'admin:two-factor-reset
        {email : The admin\'s sign-in email}';

    protected $description = 'Switch two-factor sign-in off for an admin account, so they set it up again at sign-in';

    public function handle(DisableTwoFactorAuthentication $disable): int
    {
        $email = strtolower(trim((string) $this->argument('email')));

        $admin = User::query()->where('email', $email)->where('role', UserRole::Admin)->first();

        if ($admin === null) {
            $this->error("No admin account has the email {$email}.");

            return self::FAILURE;
        }

        $disable($admin);

        $this->info("Two-factor sign-in is off for {$admin->email}. They set it up again at their next sign-in, before the admin panel opens.");

        return self::SUCCESS;
    }
}
