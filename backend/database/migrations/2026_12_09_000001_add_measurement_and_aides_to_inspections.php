<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Last two columns of the sanitary_inspection sketch:
 *  - measurement: free text (what must be done), next to assessment and violations
 *  - sanitary_aides: varchar(60), the entity numbers of the aides, comma separated (up to 4)
 * The inspection_aides table stays the source the app reads; sanitary_aides is kept in step with it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inspections', function (Blueprint $table) {
            $table->text('measurement')->nullable();
            $table->string('sanitary_aides', 60)->nullable();
        });

        DB::table('inspections')->orderBy('id')->each(function ($i) {
            $nos = DB::table('inspection_aides')
                ->join('personnel', 'personnel.id', '=', 'inspection_aides.personnel_id')
                ->where('inspection_aides.inspection_id', $i->id)
                ->whereNotNull('personnel.entity_no')
                ->orderBy('personnel.id')
                ->pluck('personnel.entity_no')->all();

            if ($nos) {
                DB::table('inspections')->where('id', $i->id)->update(['sanitary_aides' => mb_substr(implode(',', $nos), 0, 60)]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('inspections', function (Blueprint $table) {
            $table->dropColumn(['measurement', 'sanitary_aides']);
        });
    }
};
