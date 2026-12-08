<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Support for the inspector mobile app:
 *  - an inspector's login account is linked to their personnel record,
 *  - an inspection can be scheduled (status "pending") and later completed from the phone with the owner's
 *    sign-off, GPS position and photos.
 * Existing inspections stay "completed".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('personnel_id')->nullable()->constrained('personnel')->nullOnDelete();
        });

        Schema::table('inspections', function (Blueprint $table) {
            $table->string('status')->default('completed')->index();      // pending | completed
            $table->date('scheduled_for')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();               // where the inspector was
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('received_by')->nullable();                    // owner / manager who received it
            $table->string('owner_signature_path')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->string('submitted_via')->default('web');              // web | mobile
        });

        Schema::create('inspection_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_photos');

        Schema::table('inspections', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn(['status', 'scheduled_for', 'latitude', 'longitude', 'received_by', 'owner_signature_path', 'submitted_at', 'submitted_via']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['personnel_id']);
            $table->dropColumn('personnel_id');
        });
    }
};
