<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A health certificate keeps its own place-of-work address (street, barangay, city, province) as one json column,
 * so a card for a person without a registered establishment can carry an address too. When it is empty the card
 * falls back to the establishment's address.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('health_cards', function (Blueprint $table) {
            $table->json('work_address')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('health_cards', function (Blueprint $table) {
            $table->dropColumn('work_address');
        });
    }
};
