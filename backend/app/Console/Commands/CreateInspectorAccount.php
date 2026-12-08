<?php

namespace App\Console\Commands;

use App\Models\Personnel;
use App\Models\User;
use Illuminate\Console\Command;

/** Gives an inspector from the Personnel list a login for the mobile app (or resets its password). */
class CreateInspectorAccount extends Command
{
    protected $signature = 'inspector:create
        {email : Login email}
        {personnel : The inspector, by id or by exact full name (see the Personnel page)}
        {--password= : Leave empty to be asked}
        {--name= : Display name (defaults to the personnel name)}';

    protected $description = 'Create or update a mobile app login for an inspector';

    public function handle(): int
    {
        $key = $this->argument('personnel');
        $person = Personnel::where('role', 'inspector')
            ->where(fn ($q) => is_numeric($key) ? $q->where('id', $key) : $q->where('full_name', $key))->first();

        if (! $person) {
            $this->error('No inspector found for "'.$key.'". Check the Personnel page (role: Sanitary inspector).');

            return self::FAILURE;
        }

        $password = $this->option('password') ?: $this->secret('Password (at least 8 characters)');
        if (strlen((string) $password) < 8) {
            $this->error('The password needs at least 8 characters.');

            return self::FAILURE;
        }

        $user = User::updateOrCreate(
            ['email' => $this->argument('email')],
            ['name' => $this->option('name') ?: $person->full_name, 'password' => $password, 'role' => 'inspector', 'personnel_id' => $person->id]
        );

        $this->info("Inspector login ready: {$user->email} is {$person->full_name}.");

        return self::SUCCESS;
    }
}
