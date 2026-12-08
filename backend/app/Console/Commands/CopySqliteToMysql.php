<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * php artisan db:copy-from-sqlite
 *
 * Copies every row of the old SQLite file (database/database.sqlite) into the database the app is NOW set up to use
 * (MySQL). The SQLite file is only read, never changed, so it stays as your backup.
 *
 * Order of work: set DB_CONNECTION=mysql in .env, create the empty `ipermit` database, run `php artisan migrate`
 * (creates the empty tables), then run this command (fills them).
 */
class CopySqliteToMysql extends Command
{
    protected $signature = 'db:copy-from-sqlite
        {path? : Path to the .sqlite file (default: database/database.sqlite)}
        {--force : Replace rows that are already in the MySQL tables (otherwise tables that already have rows are skipped)}';

    protected $description = 'Copy all data from the old SQLite file into the database the app is now configured to use';

    public function handle(): int
    {
        $path = $this->argument('path') ?: database_path('database.sqlite');

        if (!is_file($path)) {
            $this->error("SQLite file not found: {$path}");

            return self::FAILURE;
        }

        if (config('database.default') === 'sqlite') {
            $this->error('The app still uses SQLite. Set DB_CONNECTION=mysql in .env, run `php artisan config:clear`, then `php artisan migrate`, then try again.');

            return self::FAILURE;
        }

        config([
            'database.connections.legacy_sqlite' => [
                'driver' => 'sqlite',
                'database' => $path,
                'prefix' => '',
                'foreign_key_constraints' => false,
            ]
        ]);

        $source = DB::connection('legacy_sqlite');
        $target = DB::connection();

        $tables = collect($source->select("select name from sqlite_master where type = 'table' and name not like 'sqlite_%'"))
            ->pluck('name')
            ->reject(fn($name) => $name === 'migrations') // the target keeps its own migration history
            ->values();

        $this->info("Copying {$tables->count()} tables from {$path} into the '{$target->getDatabaseName()}' database...");

        $report = [];
        Schema::disableForeignKeyConstraints();

        try {
            foreach ($tables as $table) {
                if (!Schema::hasTable($table)) {
                    $report[] = [$table, $source->table($table)->count(), 0, 'skipped: no such table in MySQL (run php artisan migrate)'];
                    continue;
                }

                $existing = $target->table($table)->count();
                if ($existing > 0 && !$this->option('force')) {
                    $report[] = [$table, $source->table($table)->count(), $existing, 'skipped: already has rows (use --force to replace)'];
                    continue;
                }
                if ($existing > 0) {
                    $target->table($table)->truncate();
                }

                // Only the columns both sides have, so a table that differs a little between the two does not stop the copy.
                $columns = Schema::getColumnListing($table);
                $copied = 0;

                foreach ($source->table($table)->cursor()->chunk(500) as $chunk) {
                    $rows = $chunk->map(fn($row) => Arr::only((array) $row, $columns))->values()->all();
                    $target->table($table)->insert($rows);
                    $copied += count($rows);
                }

                $report[] = [$table, $source->table($table)->count(), $copied, 'ok'];
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $this->table(['Table', 'Rows in SQLite', 'Rows copied', 'Result'], $report);
        $this->info('Done. Check a few screens, then keep the .sqlite file somewhere safe as a backup.');

        return self::SUCCESS;
    }
}