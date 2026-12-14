<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The sanitary schema, written the way the sketches and the ERD describe it:
 *
 *   sanitary_permit      (PK permit_id      SP-YYYY-00000)
 *   sanitary_healthcard  (PK healthcard_id  HC-YYYY-000000, FK permit_id)
 *   sanitary_inspection  (PK inspection_id  IS-YYYY-000000, FK permit_id)
 *   receipt_info         (PK receipt_id, reference_no = an SP or HC number)
 *
 * People are stored by ENTITY NO (char 15): inspector_name, physician_name, employee, created_by, and the
 * establishment of a permit. `personnel` and `establishments` stay as local lookup tables for those entity numbers
 * (names, positions, address, map pin). A few columns beyond the sketches are marked "app" below: they exist only
 * because a screen or the inspector phone app needs them.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---- lookups (entity no -> details)
        Schema::create('personnel', function (Blueprint $table) {
            $table->id();
            $table->char('entity_no', 15)->unique();
            $table->string('full_name');
            $table->string('position');                    // e.g. "Sanitary Inspector IV"
            $table->string('role');                        // inspector | aide | physician
            $table->boolean('is_head')->default(false);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->char('entity_no', 15)->nullable();     // what created_by records
            $table->foreignId('personnel_id')->nullable()->constrained('personnel')->nullOnDelete();
        });

        Schema::create('establishments', function (Blueprint $table) {
            $table->id();
            $table->char('entity_no', 15)->unique();       // juridical_info entity no = sanitary_permit.establishment
            $table->string('etracs_id')->nullable();
            $table->string('business_name');
            $table->string('owner_name')->nullable();
            $table->string('nature_of_business')->nullable();
            $table->string('classification');              // food | non_food
            $table->json('address')->nullable();           // {street, barangay, city, province}
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('logo_path')->nullable();
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->char('entity_no', 15);
            $table->string('full_name');
            $table->string('occupation')->nullable();
            $table->string('employment_status')->nullable();
            $table->string('employment_type')->nullable();
            $table->timestamps();

            $table->unique(['establishment_id', 'entity_no']);
        });

        // ---- receipt_info
        Schema::create('receipt_info', function (Blueprint $table) {
            $table->string('receipt_id', 100)->primary();       // random string
            $table->string('reference_no', 50)->index();        // SP-YYYY-00000 or HC-YYYY-000000
            $table->string('or_type', 50)->default('Cedula');   // Cedula | Official Receipt
            $table->char('or_number', 11);
            $table->date('or_date');
            $table->decimal('or_amount', 10, 2)->default(0);
            $table->string('module', 25)->default('PCF-Sanitation');
        });

        // ---- sanitary_permit
        Schema::create('sanitary_permit', function (Blueprint $table) {
            $table->char('permit_id', 15)->primary();           // SP-2026-00001
            $table->char('establishment', 15)->index();         // entity no (juridical_info)
            $table->char('type_establishment', 8);              // FOOD | NON-FOOD
            $table->char('type_application', 7);                // NEW | RENEWAL
            $table->char('inspector_name', 15)->nullable();     // entity no (physician_info)
            $table->char('physician_name', 15)->nullable();     // entity no (physician_info)
            $table->date('date_expiration');
            $table->char('created_by', 15)->nullable();         // user's entity no (logs)
            $table->timestamp('created_at')->nullable();
            $table->char('status', 7)->index();                 // NEW | RENEWAL | EXPIRED
        });

        // ---- sanitary_healthcard
        Schema::create('sanitary_healthcard', function (Blueprint $table) {
            $table->char('healthcard_id', 15)->primary();       // HC-2026-000001
            $table->char('permit_id', 15)->nullable()->index(); // from sanitary_permit
            $table->char('employee', 15)->nullable()->index();  // the person's entity no
            $table->string('occupation', 50)->nullable();       // upper case
            $table->date('date_expiration');
            $table->char('created_by', 15)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->char('status', 7)->index();                 // NEW | RENEWAL | EXPIRED
            $table->char('inspector_name', 15)->nullable();
            $table->char('physician_name', 15)->nullable();
            $table->string('place_work', 150)->nullable();      // Street, Brgy, City, Province (upper case)
            // app: the certificate prints these, and a person typed by hand has no entity no
            $table->string('full_name', 150)->default('');
            $table->unsignedTinyInteger('age')->nullable();
            $table->string('sex', 10)->nullable();
            $table->string('nationality', 60)->nullable();
            $table->json('work_address')->nullable();

            $table->foreign('permit_id')->references('permit_id')->on('sanitary_permit')->nullOnDelete();
        });

        // ---- sanitary_inspection
        Schema::create('sanitary_inspection', function (Blueprint $table) {
            $table->char('inspection_id', 15)->primary();       // IS-2026-000001
            $table->char('permit_id', 15)->nullable()->index();
            $table->date('date_inspection');
            $table->char('inspector_name', 15)->nullable();     // entity no
            $table->string('sanitary_aides', 60)->nullable();   // entity nos, comma separated (up to 4)
            $table->string('demerit', 80)->nullable();          // the failed checklist items: D1,D2,D5
            $table->text('assessment')->nullable();
            $table->text('measurement')->nullable();
            $table->text('sanitary_violations')->nullable();
            $table->unsignedInteger('no_personnel')->default(0);     // current total personnel
            $table->unsignedInteger('no_healthcard')->default(0);    // number of health cards released
            $table->unsignedInteger('no_sanitarypermit')->default(0); // number of permits released
            $table->timestamp('created_at')->nullable();
            $table->char('created_by', 15)->nullable();
            // app: score, scheduling and the phone app
            $table->unsignedInteger('demerit_total')->default(0);
            $table->unsignedInteger('rating')->nullable();
            $table->string('standard')->nullable();
            $table->string('status')->default('completed')->index();   // pending | completed
            $table->date('scheduled_for')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('received_by')->nullable();
            $table->string('owner_signature_path')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->string('submitted_via')->default('web');

            $table->index('date_inspection');
            $table->foreign('permit_id')->references('permit_id')->on('sanitary_permit')->nullOnDelete();
        });

        // The rows of the food checklist: which of the 20 items failed, what was found, what must be done.
        Schema::create('inspection_items', function (Blueprint $table) {
            $table->id();
            $table->char('inspection_id', 15);
            $table->unsignedTinyInteger('item_no');
            $table->text('assessment')->nullable();
            $table->text('corrective_measure')->nullable();

            $table->unique(['inspection_id', 'item_no']);
            $table->foreign('inspection_id')->references('inspection_id')->on('sanitary_inspection')->cascadeOnDelete();
        });

        Schema::create('inspection_photos', function (Blueprint $table) {
            $table->id();
            $table->char('inspection_id', 15);
            $table->string('path');
            $table->timestamps();

            $table->foreign('inspection_id')->references('inspection_id')->on('sanitary_inspection')->cascadeOnDelete();
        });

        Schema::create('sanitary_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->char('inspection_id', 15)->nullable();
            $table->unsignedTinyInteger('sequence')->default(1);      // 1st, 2nd, 3rd order
            $table->date('inspected_on');
            $table->date('reinspected_on')->nullable();
            $table->date('processed_on');
            $table->text('violations_noted');
            $table->text('order_text');
            $table->foreignId('head_inspector_id')->nullable()->constrained('personnel')->nullOnDelete();
            $table->foreignId('physician_id')->nullable()->constrained('personnel')->nullOnDelete();
            $table->timestamps();

            $table->foreign('inspection_id')->references('inspection_id')->on('sanitary_inspection')->nullOnDelete();
        });

        Schema::create('sanitary_order_personnel', function (Blueprint $table) {
            $table->foreignId('sanitary_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('personnel_id')->constrained('personnel')->cascadeOnDelete();
            $table->primary(['sanitary_order_id', 'personnel_id']);
        });
    }

    public function down(): void
    {
        foreach (['sanitary_order_personnel', 'sanitary_orders', 'inspection_photos', 'inspection_items', 'sanitary_inspection', 'sanitary_healthcard', 'sanitary_permit', 'receipt_info', 'employees', 'establishments'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['personnel_id']);
            $table->dropColumn(['personnel_id', 'entity_no']);
        });
        Schema::dropIfExists('personnel');
    }
};
