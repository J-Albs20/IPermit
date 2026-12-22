<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The administrator's changes to the wording and layout options of the printed documents (the office header, the
 * sanitary permit, the front and the back of the health certificate). Only what differs from the built-in format is stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_formats', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->json('settings');
            $table->string('updated_by', 20)->nullable();   // the administrator's entity no
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_formats');
    }
};
