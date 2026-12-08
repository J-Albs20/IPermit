<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Brings the tables in line with the sanitary schema (ERD):
 *  - receipt_info (reference_no = SP or HC number): receipts move out of the permit row
 *  - permits: NEW / RENEWAL, type_establishment (FOOD / NON-FOOD), stored status (NEW, RENEWAL, EXPIRED), created_by
 *  - health_cards: permit_id, stored status, created_by, place_work (the address, upper case), HC-YYYY-000000, upper-case occupation
 *  - inspections: inspection_no (IS-YYYY-000000), permit_id, permit_count, created_by
 *  - users: entity_no (what created_by records)
 */
return new class extends Migration
{
    private const PARTS = ['street', 'barangay', 'city', 'province'];

    public function up(): void
    {
        Schema::create('receipt_info', function (Blueprint $table) {
            $table->string('receipt_id', 100)->primary();
            $table->string('reference_no', 50)->index();        // SP-YYYY-00000 or HC-YYYY-000000
            $table->string('or_type', 50)->default('Cedula');   // Cedula | Official Receipt
            $table->char('or_number', 11);
            $table->date('or_date');
            $table->decimal('or_amount', 10, 2)->default(0);
            $table->string('module', 25)->default('PCF-Sanitation');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('entity_no', 15)->nullable();
        });

        // ---- permits
        Schema::table('permits', function (Blueprint $table) {
            $table->string('type_establishment', 8)->nullable();
            $table->string('status', 7)->nullable()->index();
            $table->string('created_by', 15)->nullable();
        });
        $classification = DB::table('establishments')->pluck('classification', 'id');
        DB::table('permits')->orderBy('id')->each(function ($p) use ($classification) {
            $type = strtoupper($p->application_type);
            DB::table('permits')->where('id', $p->id)->update([
                'application_type' => $type,
                'type_establishment' => ($classification[$p->establishment_id] ?? null) === 'food' ? 'FOOD' : 'NON-FOOD',
                'status' => Carbon::parse($p->expires_at)->endOfDay()->isPast() ? 'EXPIRED' : $type,
            ]);
            if ($p->or_no) {
                DB::table('receipt_info')->insert([
                    'receipt_id' => (string) Str::uuid(), 'reference_no' => $p->permit_no, 'or_type' => 'Official Receipt',
                    'or_number' => substr((string) $p->or_no, 0, 11), 'or_date' => $p->or_date ?? $p->issued_at,
                    'or_amount' => $p->or_amount ?? 0, 'module' => 'PCF-Sanitation',
                ]);
            }
        });
        Schema::table('permits', function (Blueprint $table) {
            $table->dropColumn(['or_no', 'or_amount', 'or_date']);
        });

        // ---- health cards
        Schema::table('health_cards', function (Blueprint $table) {
            $table->renameColumn('place_of_work', 'place_work');
        });
        Schema::table('health_cards', function (Blueprint $table) {
            $table->foreignId('permit_id')->nullable()->constrained('permits')->nullOnDelete();
            $table->string('status', 7)->nullable()->index();
            $table->string('created_by', 15)->nullable();
        });
        $addresses = DB::table('establishments')->pluck('address', 'id');
        $firstYear = DB::table('health_cards')->whereNotNull('entity_no')->selectRaw('entity_no, min(year) as y')->groupBy('entity_no')->pluck('y', 'entity_no');
        DB::table('health_cards')->orderBy('id')->each(function ($c) use ($addresses, $firstYear) {
            $parts = $this->parts($c->work_address) ?: ($c->establishment_id ? $this->parts($addresses[$c->establishment_id] ?? null) : []);
            $place = $parts ? implode(', ', $parts) : (string) ($c->place_work ?? '');
            $hc = preg_match('/^HC-(\d{4})-(\d+)$/', $c->hc_no, $m) ? 'HC-'.$m[1].'-'.str_pad($m[2], 6, '0', STR_PAD_LEFT) : $c->hc_no;
            $renewal = $c->entity_no && ($firstYear[$c->entity_no] ?? $c->year) < $c->year;

            DB::table('health_cards')->where('id', $c->id)->update([
                'hc_no' => $hc,
                'occupation' => $c->occupation === null ? null : mb_strtoupper($c->occupation),
                'place_work' => $place === '' ? null : mb_strtoupper(Str::limit($place, 150, '')),
                'status' => Carbon::parse($c->expires_at)->endOfDay()->isPast() ? 'EXPIRED' : ($renewal ? 'RENEWAL' : 'NEW'),
                'permit_id' => $c->establishment_id
                    ? DB::table('permits')->where('establishment_id', $c->establishment_id)->whereYear('issued_at', $c->year)->value('id')
                    : null,
            ]);
        });

        // ---- inspections
        Schema::table('inspections', function (Blueprint $table) {
            $table->string('inspection_no', 15)->nullable()->unique();
            $table->foreignId('permit_id')->nullable()->constrained('permits')->nullOnDelete();
            $table->unsignedInteger('permit_count')->default(0);
            $table->string('created_by', 15)->nullable();
        });
        $counters = [];
        DB::table('inspections')->orderBy('id')->each(function ($i) use (&$counters) {
            $year = Carbon::parse($i->inspected_on ?? $i->scheduled_for ?? $i->created_at)->year;
            $counters[$year] = ($counters[$year] ?? 0) + 1;
            $permit = DB::table('permits')->where('establishment_id', $i->establishment_id);
            $permitId = (clone $permit)->whereYear('issued_at', $year)->value('id') ?? (clone $permit)->orderByDesc('issued_at')->value('id');

            DB::table('inspections')->where('id', $i->id)->update([
                'inspection_no' => sprintf('IS-%d-%06d', $year, $counters[$year]),
                'permit_id' => $permitId,
                'permit_count' => DB::table('permits')->where('establishment_id', $i->establishment_id)->count(),
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('inspections', function (Blueprint $table) {
            $table->dropUnique(['inspection_no']);
        });
        Schema::table('inspections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('permit_id');
            $table->dropColumn(['inspection_no', 'permit_count', 'created_by']);
        });

        Schema::table('health_cards', function (Blueprint $table) {
            $table->dropIndex(['status']);
        });
        Schema::table('health_cards', function (Blueprint $table) {
            $table->dropConstrainedForeignId('permit_id');
            $table->dropColumn(['status', 'created_by']);
        });
        Schema::table('health_cards', function (Blueprint $table) {
            $table->renameColumn('place_work', 'place_of_work');
        });

        Schema::table('permits', function (Blueprint $table) {
            $table->string('or_no')->nullable();
            $table->decimal('or_amount', 10, 2)->nullable();
            $table->date('or_date')->nullable();
        });
        DB::table('permits')->orderBy('id')->each(function ($p) {
            $r = DB::table('receipt_info')->where('reference_no', $p->permit_no)->where('or_type', 'Official Receipt')->first();
            DB::table('permits')->where('id', $p->id)->update([
                'application_type' => ucfirst(strtolower($p->application_type)),
                'or_no' => $r->or_number ?? null, 'or_amount' => $r->or_amount ?? null, 'or_date' => $r->or_date ?? null,
            ]);
        });
        Schema::table('permits', function (Blueprint $table) {
            $table->dropIndex(['status']);
        });
        Schema::table('permits', function (Blueprint $table) {
            $table->dropColumn(['type_establishment', 'status', 'created_by']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('entity_no');
        });
        Schema::dropIfExists('receipt_info');
    }

    /** The non-empty parts of a json address, in order: street, barangay, city, province. */
    private function parts(?string $json): array
    {
        $a = json_decode($json ?? 'null', true) ?: [];
        $out = [];
        foreach (self::PARTS as $p) {
            if (! empty($a[$p])) {
                $out[] = $a[$p];
            }
        }

        return $out;
    }
};
