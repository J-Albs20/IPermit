<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * php artisan backup:export [path]
 *
 * Writes every table of the database to one compressed file (one JSON line per row), including the accounts' password
 * hashes, so it must be kept private. Works on any database the app can use (MySQL, TiDB, SQLite), needs no mysqldump, and
 * can be run from your own computer against the online database. Restore it with `php artisan backup:restore`.
 * Uploaded photos and logos are not in it: they live in the R2 bucket.
 */
class BackupExport extends Command
{
    /** Tables that are rebuilt by themselves and are left out. */
    public const SKIP = ['migrations', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens', 'personal_access_tokens'];

    protected $signature = 'backup:export {path? : Where to write the file (default: storage/app/backups/ipermit-DATE.jsonl.gz)}';

    protected $description = 'Save every table of the database into one compressed backup file';

    public function handle(): int
    {
        $path = $this->argument('path') ?: storage_path('app/backups/ipermit-'.now()->format('Y-m-d_His').'.jsonl.gz');
        @mkdir(dirname($path), 0775, true);

        $gz = gzopen($path, 'wb9');
        if (! $gz) {
            $this->error("Cannot write {$path}");

            return self::FAILURE;
        }

        $rows = 0;
        foreach (Schema::getTables() as $table) {
            $name = $table['name'];
            if (in_array($name, self::SKIP, true)) {
                continue;
            }
            $n = 0;
            foreach (DB::table($name)->cursor() as $row) {
                gzwrite($gz, json_encode(['t' => $name, 'r' => $row], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
                $n++;
            }
            $rows += $n;
            $this->line(sprintf('  %-28s %6d rows', $name, $n));
        }
        gzclose($gz);

        $this->info(sprintf('Backup written: %s (%d rows, %s). Keep it private: it contains the password hashes.', $path, $rows, $this->size(filesize($path))));

        return self::SUCCESS;
    }

    private function size(int $bytes): string
    {
        return $bytes > 1048576 ? round($bytes / 1048576, 1).' MB' : round($bytes / 1024).' KB';
    }
}
