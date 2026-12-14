<?php

namespace Tests\Feature;

use App\Models\Establishment;
use App\Models\HealthCard;
use App\Models\Inspection;
use App\Models\Permit;
use App\Models\Personnel;
use App\Models\ReceiptInfo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The sanitary schema: ID formats, stored values, receipt_info and the permit links. */
class SchemaAlignmentTest extends TestCase
{
    use RefreshDatabase;

    private Personnel $inspector;
    private Personnel $physician;

    protected function setUp(): void
    {
        parent::setUp();
        $this->inspector = Personnel::create(['full_name' => 'Ray Marabillo', 'position' => 'Sanitary Inspector IV', 'role' => 'inspector', 'is_head' => true]);
        $this->physician = Personnel::create(['full_name' => 'Jabbel Jayawon, M.D.', 'position' => 'City Health Officer', 'role' => 'physician', 'is_head' => true]);
    }

    private function staff(): static
    {
        return $this->actingAs(User::firstOrCreate(['email' => 's@x.ph'], ['name' => 'S', 'password' => 'secret123', 'role' => 'staff', 'entity_no' => 'CHOSTF0001']));
    }

    private function permitPayload(array $over = []): array
    {
        return $over + [
            'application_type' => 'New', 'entity_no' => 'BUS1', 'business_name' => 'Fish Stall', 'classification' => 'food',
            'barangay' => 'Barangay IV', 'inspector_id' => $this->inspector->id, 'physician_id' => $this->physician->id,
            'or_no' => '1234567', 'or_amount' => 500, 'or_date' => now()->toDateString(),
        ];
    }

    public function test_a_permit_is_stored_the_way_the_schema_says(): void
    {
        $year = now()->year;
        $res = $this->staff()->postJson('/api/permits', $this->permitPayload(['cedula_no' => 'C0000001', 'cedula_date' => now()->toDateString(), 'cedula_amount' => 0]))
            ->assertCreated()
            ->assertJsonPath('permit_no', "SP-{$year}-00001")
            ->assertJsonPath('application_type', 'NEW')
            ->assertJsonPath('type_establishment', 'FOOD')
            ->assertJsonPath('or_no', '1234567');

        $row = DB::table('sanitary_permit')->first();
        $this->assertSame('NEW', $row->type_application);
        $this->assertSame('FOOD', $row->type_establishment);
        $this->assertSame('NEW', $row->status);          // the stored status
        $this->assertSame('CHOSTF0001', $row->created_by);
        // What the screens show is still worked out from the dates (Active, or Expiring late in the year).
        $this->assertContains($res->json('status'), ['Active', 'Expiring']);

        $receipts = ReceiptInfo::where('reference_no', "SP-{$year}-00001")->get()->keyBy('or_type');
        $this->assertCount(2, $receipts);
        $this->assertSame('1234567', $receipts['Official Receipt']->or_number);
        $this->assertSame(500.0, $receipts['Official Receipt']->or_amount);
        $this->assertSame('C0000001', $receipts['Cedula']->or_number);
        $this->assertSame('PCF-Sanitation', $receipts['Cedula']->module);
        $this->assertNotEmpty($receipts['Cedula']->receipt_id);
    }

    public function test_fixing_a_permit_receipt_replaces_it_and_deleting_the_permit_removes_receipts(): void
    {
        $id = $this->staff()->postJson('/api/permits', $this->permitPayload(['classification' => 'non_food']))->assertCreated()
            ->assertJsonPath('type_establishment', 'NON-FOOD')->json('id');

        $this->staff()->putJson("/api/permits/{$id}", [
            'or_no' => '7654321', 'or_amount' => 300, 'or_date' => now()->toDateString(),
            'inspector_id' => $this->inspector->id, 'physician_id' => $this->physician->id,
        ])->assertOk()->assertJsonPath('or_no', '7654321');
        $this->assertSame(1, ReceiptInfo::count());

        $admin = User::create(['name' => 'A', 'email' => 'a@x.ph', 'password' => 'secret123', 'role' => 'admin']);
        $this->actingAs($admin)->deleteJson("/api/permits/{$id}")->assertOk();
        $this->assertSame(0, ReceiptInfo::count());
    }

    public function test_the_receipt_number_is_at_most_11_characters(): void
    {
        $this->staff()->postJson('/api/permits', $this->permitPayload(['or_no' => '123456789012']))->assertStatus(422)->assertJsonValidationErrors(['or_no']);
    }

    public function test_a_health_card_is_linked_to_the_permit_and_follows_the_schema_formats(): void
    {
        $year = now()->year;
        $permitId = $this->staff()->postJson('/api/permits', $this->permitPayload())->assertCreated()->json('id');
        $estId = Establishment::first()->id;

        $res = $this->staff()->postJson('/api/health-cards', [
            'entity_no' => 'IND1', 'full_name' => 'Linda Tubada', 'occupation' => 'Fish vendor', 'establishment_id' => $estId,
            'street' => 'Rizal St.', 'barangay' => 'Barangay IV', 'city' => 'San Carlos City', 'province' => 'Negros Occidental',
            'inspector_id' => $this->inspector->id, 'physician_id' => $this->physician->id,
            'or_no' => '9990001', 'or_date' => now()->toDateString(), 'or_amount' => 100,
        ])->assertCreated()
            ->assertJsonPath('card.hc_no', "HC-{$year}-000001")
            ->assertJsonPath('person.occupation', 'FISH VENDOR')
            ->assertJsonPath('permit_id', $permitId);

        $card = HealthCard::first();
        $this->assertSame('RIZAL ST., BARANGAY IV, SAN CARLOS CITY, NEGROS OCCIDENTAL', $card->place_work);
        $this->assertSame($permitId, $card->permit_id);
        $this->assertSame('NEW', $card->getRawOriginal('status'));
        $this->assertSame('CHOSTF0001', $card->created_by);
        $this->assertSame('9990001', ReceiptInfo::where('reference_no', $card->hc_no)->value('or_number'));
        $res->assertJsonPath('receipts.0.or_type', 'Official Receipt');
    }

    public function test_a_person_with_an_earlier_certificate_gets_a_renewal(): void
    {
        HealthCard::create(['hc_no' => 'HC-'.(now()->year - 1).'-000001', 'issued_at' => now()->subYear(), 'expires_at' => now()->subYear()->endOfYear(), 'entity_no' => 'IND1', 'full_name' => 'Linda Tubada']);
        $this->staff()->postJson('/api/health-cards', ['entity_no' => 'IND1', 'full_name' => 'Linda Tubada', 'inspector_id' => $this->inspector->id, 'physician_id' => $this->physician->id])->assertCreated();

        $this->assertSame('RENEWAL', HealthCard::ofYear(now()->year)->where('employee', 'IND1')->first()->getRawOriginal('status'));
    }

    public function test_an_inspection_gets_a_number_a_permit_and_a_permit_count(): void
    {
        $year = now()->year;
        $permitId = $this->staff()->postJson('/api/permits', $this->permitPayload())->assertCreated()->json('id');
        $est = Establishment::first();

        $a = Inspection::create(['establishment_id' => $est->id, 'inspector_id' => $this->inspector->id, 'inspected_on' => now(), 'status' => 'completed']);
        $b = Inspection::create(['establishment_id' => $est->id, 'inspector_id' => $this->inspector->id, 'inspected_on' => now(), 'status' => 'completed']);

        $this->assertSame("IS-{$year}-000001", $a->inspection_no);
        $this->assertSame("IS-{$year}-000002", $b->inspection_no);
        $this->assertSame($permitId, $a->permit_id);
        $this->assertSame(1, $a->permit_count);
    }

    public function test_the_tables_hold_the_columns_of_the_sketches(): void
    {
        $has = fn (string $table, array $cols) => $this->assertSame([], array_values(array_diff($cols, \Illuminate\Support\Facades\Schema::getColumnListing($table))), $table);

        $has('receipt_info', ['receipt_id', 'reference_no', 'or_type', 'or_number', 'or_date', 'or_amount', 'module']);
        $has('sanitary_permit', ['permit_id', 'establishment', 'type_establishment', 'type_application', 'inspector_name', 'physician_name', 'date_expiration', 'created_by', 'created_at', 'status']);
        $has('sanitary_healthcard', ['healthcard_id', 'permit_id', 'employee', 'occupation', 'date_expiration', 'created_by', 'created_at', 'status', 'inspector_name', 'physician_name', 'place_work']);
        $has('sanitary_inspection', ['inspection_id', 'permit_id', 'date_inspection', 'inspector_name', 'sanitary_aides', 'demerit', 'assessment', 'measurement', 'sanitary_violations', 'no_personnel', 'no_healthcard', 'no_sanitarypermit', 'created_at', 'created_by']);
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('permits'));
    }

    public function test_the_demerit_field_lists_the_failed_items(): void
    {
        $this->staff()->postJson('/api/permits', $this->permitPayload())->assertCreated();
        $est = Establishment::first();

        $this->staff()->postJson('/api/inspections', [
            'establishment_id' => $est->id, 'inspected_on' => now()->toDateString(), 'inspector_id' => $this->inspector->id, 'personnel_count' => 3, 'certificate_count' => 1,
            'items' => [['item_no' => 5], ['item_no' => 1], ['item_no' => 2]],
        ])->assertCreated()->assertJsonPath('demerit', 'Demerit_01,Demerit_02,Demerit_05');

        $this->assertSame('Demerit_01,Demerit_02,Demerit_05', DB::table('sanitary_inspection')->value('demerit'));
        $this->assertSame('Demerit_01,Demerit_02,Demerit_20', Inspection::demeritCode([20, 1, 2]));
        $this->assertNull(Inspection::demeritCode([]));
    }

    public function test_an_inspection_keeps_measurement_and_the_aides_entity_numbers(): void
    {
        $this->staff()->postJson('/api/permits', $this->permitPayload())->assertCreated();
        $est = Establishment::first();
        $a1 = Personnel::create(['entity_no' => 'IND0000211', 'full_name' => 'Aide One', 'position' => 'Sanitation Aide', 'role' => 'aide']);
        $a2 = Personnel::create(['entity_no' => 'IND0000212', 'full_name' => 'Aide Two', 'position' => 'Sanitation Aide', 'role' => 'aide']);

        $this->staff()->postJson('/api/inspections', [
            'establishment_id' => $est->id, 'inspected_on' => now()->toDateString(), 'personnel_count' => 3, 'certificate_count' => 2,
            'inspector_id' => $this->inspector->id, 'aide_ids' => [$a1->id, $a2->id],
            'violations' => 'No hairnets.', 'measurement' => 'Provide hairnets within 7 days.',
        ])->assertCreated()->assertJsonPath('measurement', 'Provide hairnets within 7 days.')->assertJsonPath('sanitary_aides', 'IND0000211,IND0000212');

        $this->assertSame('IND0000211,IND0000212', DB::table('sanitary_inspection')->value('sanitary_aides'));
    }

    public function test_the_sync_command_marks_expired_documents(): void
    {
        $this->staff()->postJson('/api/permits', $this->permitPayload())->assertCreated();
        Permit::query()->update(['date_expiration' => now()->subDay()->toDateString()]);

        Artisan::call('sanitary:sync-status');

        $this->assertSame('EXPIRED', DB::table('sanitary_permit')->value('status'));
    }
}
