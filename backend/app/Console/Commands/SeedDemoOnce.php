<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/** Loads the demo data only into an empty database, so a restart never seeds twice. */
class SeedDemoOnce extends Command
{
    protected $signature = 'demo:seed-once';

    protected $description = 'Seed the demo data when there are no users yet';

    public function handle(): int
    {
        if (User::query()->exists()) {
            $this->info('Users already exist: demo data not seeded.');

            return self::SUCCESS;
        }

        $this->call('db:seed', ['--force' => true]);

        return self::SUCCESS;
    }
}
