<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * sanitary_inspection.demerit follows the schema sketch: "Demerit_05" instead of "D5". An inspection can fail
 * several items, so the codes are comma separated ("Demerit_01,Demerit_02,Demerit_05") and the column is widened
 * (20 codes need 219 characters). Rows saved in the old "D1,D2" form are converted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sanitary_inspection', function (Blueprint $table) {
            $table->string('demerit', 255)->nullable()->change();
        });

        DB::table('sanitary_inspection')->whereNotNull('demerit')->orderBy('inspection_id')->each(function ($row) {
            $codes = collect(explode(',', $row->demerit))
                ->map(fn ($c) => trim($c))
                ->filter()
                ->map(fn ($c) => preg_match('/^D(\d+)$/', $c, $m) ? 'Demerit_'.str_pad($m[1], 2, '0', STR_PAD_LEFT) : $c);

            DB::table('sanitary_inspection')->where('inspection_id', $row->inspection_id)->update(['demerit' => $codes->implode(',') ?: null]);
        });
    }

    public function down(): void
    {
        DB::table('sanitary_inspection')->whereNotNull('demerit')->orderBy('inspection_id')->each(function ($row) {
            $codes = collect(explode(',', $row->demerit))
                ->map(fn ($c) => preg_match('/^Demerit_0*(\d+)$/', trim($c), $m) ? 'D'.$m[1] : trim($c));

            DB::table('sanitary_inspection')->where('inspection_id', $row->inspection_id)->update(['demerit' => mb_substr($codes->implode(','), 0, 80)]);
        });

        Schema::table('sanitary_inspection', function (Blueprint $table) {
            $table->string('demerit', 80)->nullable()->change();
        });
    }
};
