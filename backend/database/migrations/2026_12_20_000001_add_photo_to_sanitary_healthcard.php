<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The 1x1 ID photo printed on a health certificate. It is kept as a small JPEG/PNG data URL (the screen resizes it to
 * 480 x 480 before it is sent), so it needs no file storage or public link and prints straight from the certificate.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sanitary_healthcard', function (Blueprint $table) {
            $table->longText('photo')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sanitary_healthcard', function (Blueprint $table) {
            $table->dropColumn('photo');
        });
    }
};
