<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The establishment address (street, barangay, city, province) becomes ONE json column:
 *   {"street": "...", "barangay": "...", "city": "...", "province": "..."}
 * The Establishment model still exposes street / barangay / city / province, so the rest of the system sees the
 * four parts separately again.
 */
return new class extends Migration
{
    private const PARTS = ['street', 'barangay', 'city', 'province'];

    public function up(): void
    {
        Schema::table('establishments', function (Blueprint $table) {
            $table->json('address')->nullable();
        });

        DB::table('establishments')->orderBy('id')->each(function ($e) {
            $address = [];
            foreach (self::PARTS as $p) {
                $address[$p] = ($e->$p === null || $e->$p === '') ? null : $e->$p;
            }
            DB::table('establishments')->where('id', $e->id)->update(['address' => json_encode($address, JSON_UNESCAPED_UNICODE)]);
        });

        Schema::table('establishments', function (Blueprint $table) {
            $table->dropIndex(['barangay']);
        });
        Schema::table('establishments', function (Blueprint $table) {
            $table->dropColumn(self::PARTS);
        });
    }

    public function down(): void
    {
        Schema::table('establishments', function (Blueprint $table) {
            $table->string('street')->nullable();
            $table->string('barangay')->nullable()->index();
            $table->string('city')->nullable();
            $table->string('province')->nullable();
        });

        DB::table('establishments')->orderBy('id')->each(function ($e) {
            $a = json_decode($e->address ?? '[]', true) ?: [];
            DB::table('establishments')->where('id', $e->id)->update(array_intersect_key($a + array_fill_keys(self::PARTS, null), array_flip(self::PARTS)));
        });

        Schema::table('establishments', function (Blueprint $table) {
            $table->dropColumn('address');
        });
    }
};
