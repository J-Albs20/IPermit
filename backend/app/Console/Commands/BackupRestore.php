<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * php artisan backup:restore file [--force]
 *
 * Puts a file made by `backup:export` back. The tables must already exist (run `php artisan migrate` on an empty database first).
 * Without --force it refuses to touch a table that already has rows; with --force those tables are emptied first.
 */
class BackupRestore extends Command
{
    protected $signature = 'backup:restore {file : A file made by backup:export} {--force : Replace the rows that are already in the tables}';

    protected $description = 'Restore the database from a backup file';

    public function handle(): int
    {
        $file = $this->argument('file');
        $gz = is_file($file) ? gzopen($file, 'rb') : false;
        if (! $gz) {
            $this->error("Cannot read {$file}");

            return self::FAILURE;
        }

        // 1) read it into memory per table (an office database is small), and check that nothing would be overwritten by accident
        $tables = [];
        while (($line = gzgets($gz)) !== false) {
            $d = json_decode($line, true);
            if (is_array($d) && isset($d['t'], $d['r'])) {
                $tables[$d['t']][] = $d['r'];
            }
        }
        gzclose($gz);

        foreach ($tables as $name => $rows) {
            if (! Schema::hasTable($name)) {
                $this->error("The table {$name} does not exist. Run `php artisan migrate` first.");

                return self::FAILURE;
            }
            if (! $this->option('force') && DB::table($name)->exists()) {
                $this->error("The table {$name} already has rows. Restore into an empty database, or add --force to replace them.");

                return self::FAILURE;
            }
        }

        // 2) replace
        Schema::disableForeignKeyConstraints();
        try {
            foreach ($tables as $name => $rows) {
                DB::table($name)->delete();
                foreach (array_chunk($rows, 200) as $chunk) {
                    DB::table($name)->insert($chunk);
                }
                $this->line(sprintf('  %-28s %6d rows', $name, count($rows)));
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $this->info('Restored.');

        return self::SUCCESS;
    }
}
