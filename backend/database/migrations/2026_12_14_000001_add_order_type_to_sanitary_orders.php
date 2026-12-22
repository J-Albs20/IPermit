<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which of the City Health Office's printed forms a sanitary order uses:
 * general | sari_sari (Sari-sari store) | piggery_poultry | water_refilling (Water refilling station).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sanitary_orders', function (Blueprint $table) {
            $table->string('order_type', 20)->default('general')->after('inspection_id');
        });
    }

    public function down(): void
    {
        Schema::table('sanitary_orders', function (Blueprint $table) {
            $table->dropColumn('order_type');
        });
    }
};
