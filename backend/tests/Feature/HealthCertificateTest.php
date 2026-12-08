<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Establishment;
use App\Models\HealthCard;
use App\Models\Permit;
use App\Models\Personnel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HealthCertificateTest extends TestCase
{
    use RefreshDatabase;

    private Personnel $inspector;
    private Personnel $physician;

    protected function setUp(): void
    {
        parent::setUp();
        $this->inspector = Personnel::create(['full_name' => 'Ray Marabillo', 'position' => 'Sanitation Inspector IV/OIC', 'role' => 'inspector', 'is_head' => true]);
        $this->physician = Personnel::create(['full_name' => 'Jabbel Jayawon, M.D.', 'position' => 'CGDH-1, City Health Office', 'role' => 'physician', 'is_head' => true]);
    }

    private function staff(): static
    {
        return $this->actingAs(User::firstOrCreate(['email' => 's@x.ph'], ['name' => 'S', 'password' => 'secret123', 'role' => 'staff']));
    }

    private function admin(): static
    {
        return $this->actingAs(User::firstOrCreate(['email' => 'a@x.ph'], ['name' => 'A', 'password' => 'secret123', 'role' => 'admin']));
    }

    private function payload(array $over = []): array
    {
        return $over + [
            'entity_no' => 'IND0001', 'full_name' => 'Linda P. Tubada', 'occupation' => 'Fish vendor',
            'age' => 41, 'sex' => 'Female', 'nationality' => 'Filipino',
            'street' => 'Rizal St.', 'barangay' => 'Barangay IV', 'city' => 'San Carlos City', 'province' => 'Negros Occidental',
            'inspector_id' => $this->inspector->id, 'physician_id' => $this->physician->id,
        ];
    }

    private function establishment(string $entity = 'BUS1'): Establishment
    {
        $est = Establishment::create(['entity_no' => $entity, 'business_name' => 'Fish Stall', 'classification' => 'food', 'barangay' => 'Barangay IV', 'city' => 'San Carlos City']);
        Permit::create(['permit_no' => 'SP-'.now()->year.'-00001', 'establishment_id' => $est->id, 'application_type' => 'New', 'issued_at' => now()->startOfYear()->addDays(5), 'expires_at' => now()->endOfYear(),
            'inspector_id' => $this->inspector->id, 'physician_id' => $this->physician->id]);

        return $est;
    }

    public function test_a_certificate_can_be_issued_without_any_establishment(): void
    {
        $year = now()->year;
        $res = $this->staff()->postJson('/api/health-cards', $this->payload())->assertCreated();

        $res->assertJsonPath('card.hc_no', "HC-{$year}-000001")
            ->assertJsonPath('card.issued_at', now()->toDateString())
            ->assertJsonPath('card.expires_at', "{$year}-12-31")
            ->assertJsonPath('card.establishment_id', null)
            ->assertJsonPath('person.full_name', 'Linda P. Tubada')
            ->assertJsonPath('person.age', 41)
            ->assertJsonPath('place_of_work', null)
            ->assertJsonPath('address', 'RIZAL ST., BARANGAY IV, SAN CARLOS CITY, NEGROS OCCIDENTAL')
            ->assertJsonPath('inspector.full_name', 'Ray Marabillo')
            ->assertJsonPath('physician.full_name', 'Jabbel Jayawon, M.D.');
        $this->assertSame(0, Establishment::count());
    }

    public function test_only_a_name_and_signatories_are_required(): void
    {
        $this->staff()->postJson('/api/health-cards', [])->assertStatus(422)->assertJsonValidationErrors(['full_name', 'inspector_id', 'physician_id']);
        $this->staff()->postJson('/api/health-cards', ['full_name' => 'No Entity', 'inspector_id' => $this->inspector->id, 'physician_id' => $this->physician->id])->assertCreated();
    }

    public function test_the_same_person_cannot_get_two_certificates_in_a_year(): void
    {
        $this->staff()->postJson('/api/health-cards', $this->payload())->assertCreated();
        $this->staff()->postJson('/api/health-cards', $this->payload())->assertStatus(422);
        $this->assertSame(1, HealthCard::count());
    }

    public function test_sex_and_age_are_validated(): void
    {
        $this->staff()->postJson('/api/health-cards', $this->payload(['sex' => 'Other', 'age' => 200]))->assertStatus(422)->assertJsonValidationErrors(['sex', 'age']);
    }

    public function test_choosing_an_establishment_puts_the_person_on_its_employee_list(): void
    {
        $est = $this->establishment();
        $this->staff()->postJson('/api/health-cards', $this->payload(['establishment_id' => $est->id, 'place_of_work' => '']))->assertCreated()
            ->assertJsonPath('place_of_work', 'Fish Stall')->assertJsonPath('establishment.business_name', 'Fish Stall');

        $this->assertSame(1, $est->employees()->count());
        $show = $this->staff()->getJson("/api/establishments/{$est->id}")->assertOk();
        $this->assertSame('Linda P. Tubada', $show->json('employees.0.full_name'));
        $this->assertNotNull($show->json('employees.0.health_card.hc_no'));
    }

    public function test_an_employees_certificate_is_made_once_from_their_details_and_the_permit_signatories(): void
    {
        $est = $this->establishment();
        $emp = $est->employees()->create(['entity_no' => 'IND77', 'full_name' => 'Ben Santos', 'occupation' => 'Cook']);
        $other = Personnel::create(['full_name' => 'Other Inspector', 'position' => 'SI I', 'role' => 'inspector']);
        $est->permits()->first()->update(['inspector_id' => $other->id]);

        $a = $this->staff()->postJson("/api/establishments/{$est->id}/employees/{$emp->id}/health-card")->assertCreated();
        $b = $this->staff()->postJson("/api/establishments/{$est->id}/employees/{$emp->id}/health-card")->assertCreated();

        $this->assertSame($a->json('card.hc_no'), $b->json('card.hc_no'));
        $this->assertSame(1, HealthCard::count());
        $a->assertJsonPath('person.full_name', 'Ben Santos')->assertJsonPath('person.occupation', 'COOK')->assertJsonPath('place_of_work', 'Fish Stall')
            ->assertJsonPath('inspector.full_name', 'Other Inspector')->assertJsonPath('address', 'BARANGAY IV, SAN CARLOS CITY');
    }

    public function test_details_can_be_corrected_but_the_number_stays(): void
    {
        $id = $this->staff()->postJson('/api/health-cards', $this->payload())->json('card.id');
        $no = HealthCard::find($id)->hc_no;

        $this->staff()->putJson("/api/health-cards/{$id}", $this->payload(['age' => 42, 'nationality' => 'Chinese']))->assertOk()
            ->assertJsonPath('person.age', 42)->assertJsonPath('person.nationality', 'Chinese')->assertJsonPath('card.hc_no', $no);
    }

    public function test_the_list_filters_by_affiliation_status_and_search(): void
    {
        $est = $this->establishment();
        $this->staff()->postJson('/api/health-cards', $this->payload(['entity_no' => 'A1', 'full_name' => 'Alice Walker', 'place_of_work' => null]))->assertCreated();
        $this->staff()->postJson('/api/health-cards', $this->payload(['entity_no' => 'B1', 'full_name' => 'Bob Baker', 'establishment_id' => $est->id]))->assertCreated();
        HealthCard::where('full_name', 'Alice Walker')->update(['expires_at' => now()->subDay()]);

        $this->staff()->getJson('/api/health-cards')->assertJsonPath('total', 2);
        $this->staff()->getJson('/api/health-cards?affiliation=without')->assertJsonPath('total', 1)->assertJsonPath('data.0.full_name', 'Alice Walker');
        $this->staff()->getJson('/api/health-cards?affiliation=with')->assertJsonPath('total', 1)->assertJsonPath('data.0.full_name', 'Bob Baker');
        $this->staff()->getJson('/api/health-cards?status=Expired')->assertJsonPath('total', 1)->assertJsonPath('data.0.full_name', 'Alice Walker');
        $this->staff()->getJson('/api/health-cards?q=baker')->assertJsonPath('total', 1);
        $this->staff()->getJson('/api/health-cards?entity_no=A1')->assertJsonPath('total', 1)->assertJsonPath('data.0.full_name', 'Alice Walker');
    }

    public function test_printing_existing_cards_by_id_and_by_establishment(): void
    {
        $est = $this->establishment();
        $est->employees()->create(['entity_no' => 'IND5', 'full_name' => 'Cara Dee', 'occupation' => 'Server']);
        $standalone = $this->staff()->postJson('/api/health-cards', $this->payload())->json('card.id');

        $byId = $this->staff()->postJson('/api/print/health-cards', ['card_ids' => [$standalone]])->assertOk();
        $this->assertCount(1, $byId->json('data'));
        $this->assertSame('Linda P. Tubada', $byId->json('data.0.person.full_name'));

        $both = $this->staff()->postJson('/api/print/health-cards', ['establishment_ids' => [$est->id], 'card_ids' => [$standalone]])->assertOk();
        $this->assertCount(2, $both->json('data'));
        $this->assertSame(2, HealthCard::count());
    }

    public function test_only_admin_can_delete_a_certificate(): void
    {
        $id = $this->staff()->postJson('/api/health-cards', $this->payload())->json('card.id');
        $this->staff()->deleteJson("/api/health-cards/{$id}")->assertForbidden();
        $this->admin()->deleteJson("/api/health-cards/{$id}")->assertOk();
        $this->assertSame(0, HealthCard::count());
    }

    public function test_scims_individual_search_returns_what_the_form_fills(): void
    {
        config(['scims.enabled' => true, 'scims.base_url' => 'https://scims.test/api', 'scims.auth_type' => 'bearer', 'scims.api_key' => 'k',
            'scims.paths.individuals' => '/individuals', 'scims.list_key' => 'data', 'scims.search_param' => 'filter[search]']);
        Http::fake(['scims.test/*' => Http::response(['data' => [[
            'id' => 'AAAHDF1203', 'first_name' => 'Josephine', 'middle_name' => 'Lopez', 'last_name' => 'Bubuli',
            'gender' => 'F', 'birthdate' => now()->subYears(30)->subDays(10)->toDateString(), 'nationality' => 'Filipino', 'occupation' => 'Cashier',
        ]]])]);

        $row = $this->staff()->getJson('/api/scims/individuals?q=bubuli')->assertOk()->assertJsonPath('enabled', true)->json('results.0');
        $this->assertSame('AAAHDF1203', $row['entity_no']);
        $this->assertSame('Josephine L. Bubuli', $row['full_name']);
        $this->assertSame('Female', $row['sex']);
        $this->assertSame(30, $row['age']);
        $this->assertSame('Filipino', $row['nationality']);
        $this->assertSame('Cashier', $row['occupation']);
    }

    public function test_scims_individual_search_is_off_by_default(): void
    {
        $this->staff()->getJson('/api/scims/individuals?q=anyone')->assertOk()->assertJsonPath('enabled', false);
    }

    public function test_the_migration_fills_old_cards_from_their_employee_and_permit(): void
    {
        // Go back to the old shape (before the schema alignment, the address json, work address, standalone cards and
        // mobile changes), where an establishment still has street / barangay / city / province as separate columns
        // and a permit still holds its own receipt.
        Artisan::call('migrate:rollback', ['--step' => 6]);

        $estId = DB::table('establishments')->insertGetId([
            'entity_no' => 'BUS1', 'business_name' => 'Fish Stall', 'classification' => 'food',
            'barangay' => 'Barangay IV', 'city' => 'San Carlos City', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $permitId = DB::table('permits')->insertGetId([
            'permit_no' => 'SP-'.now()->year.'-00001', 'establishment_id' => $estId, 'application_type' => 'New',
            'issued_at' => now()->startOfYear()->addDays(5)->toDateString(), 'expires_at' => now()->endOfYear()->toDateString(),
            'or_no' => '1234567', 'or_amount' => 500, 'or_date' => now()->toDateString(),
            'inspector_id' => $this->inspector->id, 'physician_id' => $this->physician->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $empId = DB::table('employees')->insertGetId([
            'establishment_id' => $estId, 'entity_no' => 'IND9', 'full_name' => 'Old Card Holder', 'occupation' => 'Baker',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('health_cards')->insert([
            'hc_no' => 'HC-'.now()->year.'-00001', 'establishment_id' => $estId, 'employee_id' => $empId, 'year' => now()->year,
            'issued_at' => now()->toDateString(), 'expires_at' => now()->endOfYear()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        Artisan::call('migrate');

        $card = HealthCard::first();
        $this->assertSame('Old Card Holder', $card->full_name);
        $this->assertSame('IND9', $card->entity_no);
        $this->assertSame('BAKER', $card->occupation);
        $this->assertSame('BARANGAY IV, SAN CARLOS CITY', $card->place_work);
        $this->assertSame('HC-'.now()->year.'-000001', $card->hc_no);
        $this->assertSame($permitId, $card->permit_id);
        $this->assertSame('NEW', $card->getRawOriginal('status'));
        $this->assertSame($this->inspector->id, $card->inspector_id);
        $this->assertSame($this->physician->id, $card->physician_id);

        // The establishment's four address columns were merged into the json column and read back separately.
        $est = Establishment::find($estId);
        $this->assertSame('Barangay IV', $est->barangay);
        $this->assertSame('San Carlos City', $est->city);
        $this->assertNull($est->street);
        $this->assertSame('Barangay IV, San Carlos City', $est->full_address);

        // The permit became NEW / FOOD and its receipt moved to receipt_info.
        $permit = DB::table('permits')->find($permitId);
        $this->assertSame('NEW', $permit->application_type);
        $this->assertSame('FOOD', $permit->type_establishment);
        $this->assertSame('NEW', $permit->status);
        $receipt = DB::table('receipt_info')->where('reference_no', $permit->permit_no)->first();
        $this->assertSame('Official Receipt', $receipt->or_type);
        $this->assertSame('1234567', $receipt->or_number);
        $this->assertSame('PCF-Sanitation', $receipt->module);
    }
}
