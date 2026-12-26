<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Creates the first administrator from ADMIN_EMAIL / ADMIN_PASSWORD (and ADMIN_NAME) when that email has no account yet.
 * It never changes an existing account, so it is safe to run on every start. The password is temporary: the
 * administrator must choose their own at the first sign-in.
 */
class EnsureAdmin extends Command
{
    protected $signature = 'admin:ensure';

    protected $description = 'Create the first administrator from the ADMIN_* settings if it does not exist';

    public function handle(): int
    {
        $c = config('sanitary.bootstrap_admin');
        if (empty($c['email']) || empty($c['password'])) {
            $this->info('ADMIN_EMAIL / ADMIN_PASSWORD are not set: nothing to do.');

            return self::SUCCESS;
        }
        if (strlen($c['password']) < 8) {
            $this->error('ADMIN_PASSWORD needs at least 8 characters.');

            return self::FAILURE;
        }
        if (User::where('email', $c['email'])->exists()) {
            $this->info('The administrator already exists.');

            return self::SUCCESS;
        }

        User::create(['name' => $c['name'] ?: 'Administrator', 'email' => $c['email'], 'password' => $c['password'], 'role' => 'admin', 'must_change_password' => true]);
        $this->info("Administrator {$c['email']} created. They must choose a new password at the first sign-in.");

        return self::SUCCESS;
    }
}
