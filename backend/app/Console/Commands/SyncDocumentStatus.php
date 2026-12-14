<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Marks permits and health certificates whose expiry date has passed as EXPIRED (the stored status). */
class SyncDocumentStatus extends Command
{
    protected $signature = 'sanitary:sync-status';

    protected $description = 'Set the stored status of expired sanitary permits and health certificates to EXPIRED';

    public function handle(): int
    {
        $today = now()->toDateString();
        $permits = DB::table('sanitary_permit')->where('date_expiration', '<', $today)->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'EXPIRED'))->update(['status' => 'EXPIRED']);
        $cards = DB::table('sanitary_healthcard')->where('date_expiration', '<', $today)->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'EXPIRED'))->update(['status' => 'EXPIRED']);

        $this->info("Marked {$permits} permit(s) and {$cards} health certificate(s) as EXPIRED.");

        return self::SUCCESS;
    }
}
