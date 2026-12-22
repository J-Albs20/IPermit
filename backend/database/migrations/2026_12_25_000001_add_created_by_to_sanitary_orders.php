<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who made the sanitary order (a user's entity no), like the permits, certificates and inspections already record.
 * Orders made before this have no author and show as "not linked to an account" in the account activity.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sanitary_orders', function (Blueprint $table) {
            $table->char('created_by', 15)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('sanitary_orders', function (Blueprint $table) {
            $table->dropColumn('created_by');
        });
    }
};
