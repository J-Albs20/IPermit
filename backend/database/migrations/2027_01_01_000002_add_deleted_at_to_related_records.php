<?php

use App\Models\HealthCard;
use App\Models\Inspection;
use App\Models\Permit;
use App\Models\SanitaryOrder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const MODELS = [Permit::class, Inspection::class, HealthCard::class, SanitaryOrder::class];

    public function up(): void
    {
        foreach (self::MODELS as $model) {
            $table = (new $model)->getTable();
            if (! Schema::hasColumn($table, 'deleted_at')) {
                Schema::table($table, fn (Blueprint $t) => $t->timestamp('deleted_at')->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (self::MODELS as $model) {
            Schema::table((new $model)->getTable(), fn (Blueprint $t) => $t->dropColumn('deleted_at'));
        }
    }
};
