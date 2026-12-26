<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who did what, and when: records created, changed and deleted, sign-ins and password changes. Kept so a deleted record's data is not lost. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('actor', 150);                       // name (or email for a failed sign-in) at the time, kept even if the account is deleted
            $table->string('actor_entity_no', 20)->nullable();
            $table->string('action', 30)->index();             // created, updated, deleted, login, login_failed, password_changed
            $table->string('subject_type', 40)->nullable()->index();
            $table->string('subject_id', 60)->nullable();
            $table->string('summary', 300);
            $table->json('changes')->nullable();               // updated: {field: {from, to}}; created / deleted: the record's values
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
