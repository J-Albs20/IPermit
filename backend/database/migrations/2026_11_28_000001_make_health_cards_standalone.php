<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A health certificate no longer needs an establishment. The card keeps its own copy of the person's details and
 * its signatories; establishment_id / employee_id become optional links. Existing cards are filled from their
 * employee, establishment and permit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('health_cards', function (Blueprint $table) {
            $table->unsignedBigInteger('establishment_id')->nullable()->change();
            $table->unsignedBigInteger('employee_id')->nullable()->change();
            $table->string('entity_no')->nullable()->index();
            $table->string('full_name')->default('');
            $table->string('occupation')->nullable();
            $table->unsignedTinyInteger('age')->nullable();
            $table->string('sex')->nullable();
            $table->string('nationality')->nullable();
            $table->string('place_of_work')->nullable();
            $table->foreignId('inspector_id')->nullable()->constrained('personnel')->nullOnDelete();
            $table->foreignId('physician_id')->nullable()->constrained('personnel')->nullOnDelete();
        });

        $headInspector = DB::table('personnel')->where('role', 'inspector')->orderByDesc('is_head')->value('id');
        $headPhysician = DB::table('personnel')->where('role', 'physician')->orderByDesc('is_head')->value('id');

        DB::table('health_cards')->orderBy('id')->each(function ($card) use ($headInspector, $headPhysician) {
            $employee = $card->employee_id ? DB::table('employees')->find($card->employee_id) : null;
            $establishment = $card->establishment_id ? DB::table('establishments')->find($card->establishment_id) : null;
            $permit = $card->establishment_id
                ? DB::table('permits')->where('establishment_id', $card->establishment_id)
                    ->where('issued_at', '>=', $card->year.'-01-01')->where('issued_at', '<=', $card->year.'-12-31')->first()
                : null;

            DB::table('health_cards')->where('id', $card->id)->update([
                'entity_no' => $employee->entity_no ?? null,
                'full_name' => $employee->full_name ?? '',
                'occupation' => $employee->occupation ?? null,
                'place_of_work' => $establishment->business_name ?? null,
                'inspector_id' => $permit->inspector_id ?? $headInspector,
                'physician_id' => $permit->physician_id ?? $headPhysician,
            ]);
        });
    }

    public function down(): void
    {
        DB::table('health_cards')->whereNull('establishment_id')->orWhereNull('employee_id')->delete(); // cannot exist before this change

        Schema::table('health_cards', function (Blueprint $table) {
            $table->dropForeign(['inspector_id']);
            $table->dropForeign(['physician_id']);
            $table->dropIndex(['entity_no']);
            $table->dropColumn(['entity_no', 'full_name', 'occupation', 'age', 'sex', 'nationality', 'place_of_work', 'inspector_id', 'physician_id']);
        });
        Schema::table('health_cards', function (Blueprint $table) {
            $table->unsignedBigInteger('establishment_id')->nullable(false)->change();
            $table->unsignedBigInteger('employee_id')->nullable(false)->change();
        });
    }
};
