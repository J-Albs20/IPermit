<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The people who sign and carry out the work: inspectors, sanitation aides and the city physician.
        Schema::create('personnel', function (Blueprint $table) {
            $table->id();
            $table->string('entity_no')->nullable();
            $table->string('full_name');
            $table->string('position');                    // e.g. "Sanitary Inspector IV"
            $table->string('role');                        // inspector | aide | physician
            $table->boolean('is_head')->default(false);    // head inspector / head physician
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        // A business. Its details come from SCIMS (the juridical) and are copied here when a permit is issued.
        Schema::create('establishments', function (Blueprint $table) {
            $table->id();
            $table->string('entity_no')->unique();
            $table->string('etracs_id')->nullable();
            $table->string('business_name');
            $table->string('owner_name')->nullable();
            $table->string('nature_of_business')->nullable();
            $table->string('classification');              // food | non_food
            $table->string('street')->nullable();
            $table->string('barangay')->nullable()->index();
            $table->string('city')->nullable();
            $table->string('province')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('logo_path')->nullable();
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('entity_no');
            $table->string('full_name');
            $table->string('occupation')->nullable();
            $table->string('employment_status')->nullable(); // Fulltime, Part-time ...
            $table->string('employment_type')->nullable();   // Current Work ...
            $table->timestamps();

            $table->unique(['establishment_id', 'entity_no']);
        });

        // One sanitary permit per establishment per year (SP-YYYY-00000).
        Schema::create('permits', function (Blueprint $table) {
            $table->id();
            $table->string('permit_no')->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('application_type');             // New | Renewal
            $table->date('issued_at');
            $table->date('expires_at');
            $table->string('or_no')->nullable();
            $table->decimal('or_amount', 10, 2)->nullable();
            $table->date('or_date')->nullable();
            $table->foreignId('inspector_id')->nullable()->constrained('personnel')->nullOnDelete();
            $table->foreignId('physician_id')->nullable()->constrained('personnel')->nullOnDelete();
            $table->timestamps();

            $table->index('issued_at');
        });

        // One health card per employee per year (HC-YYYY-00000), made when it is printed.
        Schema::create('health_cards', function (Blueprint $table) {
            $table->id();
            $table->string('hc_no')->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->date('issued_at');
            $table->date('expires_at');
            $table->timestamps();

            $table->unique(['employee_id', 'year']);
        });

        Schema::create('inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inspector_id')->nullable()->constrained('personnel')->nullOnDelete();
            $table->date('inspected_on');
            $table->unsignedInteger('personnel_count')->default(0);   // "No. of personnel"
            $table->unsignedInteger('certificate_count')->default(0); // "No. of certificates" (health cards)
            $table->date('expires_on')->nullable();                   // "Date exp"
            $table->text('violations')->nullable();
            $table->unsignedInteger('demerit_total')->default(0);     // food only
            $table->unsignedInteger('rating')->nullable();            // food only, 100 - demerits
            $table->string('standard')->nullable();                   // food only
            $table->timestamps();

            $table->index('inspected_on');
        });

        Schema::create('inspection_aides', function (Blueprint $table) {
            $table->foreignId('inspection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('personnel_id')->constrained('personnel')->cascadeOnDelete();
            $table->primary(['inspection_id', 'personnel_id']);
        });

        // The rows of the food checklist: which of the 20 items failed, what was found, what must be done.
        Schema::create('inspection_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('item_no');
            $table->text('assessment')->nullable();
            $table->text('corrective_measure')->nullable();

            $table->unique(['inspection_id', 'item_no']);
        });

        Schema::create('sanitary_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inspection_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('sequence')->default(1);      // 1st, 2nd, 3rd order
            $table->date('inspected_on');
            $table->date('reinspected_on')->nullable();               // some orders cite two inspection dates
            $table->date('processed_on');                             // "date of process"
            $table->text('violations_noted');
            $table->text('order_text');                               // "Sanitary order for implementation"
            $table->foreignId('head_inspector_id')->nullable()->constrained('personnel')->nullOnDelete();
            $table->foreignId('physician_id')->nullable()->constrained('personnel')->nullOnDelete();
            $table->timestamps();
        });

        // Inspectors and aides named on a sanitary order (4-5 at most).
        Schema::create('sanitary_order_personnel', function (Blueprint $table) {
            $table->foreignId('sanitary_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('personnel_id')->constrained('personnel')->cascadeOnDelete();
            $table->primary(['sanitary_order_id', 'personnel_id']);
        });
    }

    public function down(): void
    {
        foreach (['sanitary_order_personnel', 'sanitary_orders', 'inspection_items', 'inspection_aides', 'inspections', 'health_cards', 'permits', 'employees', 'establishments', 'personnel'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
