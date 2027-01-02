<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lets an employee stay after the establishment is erased.
        Schema::table('employees', fn (Blueprint $t) => $t->unsignedBigInteger('establishment_id')->nullable()->change());
    }

    public function down(): void {}
};
