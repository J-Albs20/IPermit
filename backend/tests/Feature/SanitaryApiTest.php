<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Establishment;
use App\Models\Permit;
use App\Models\Personnel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SanitaryApiTest extends TestCase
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
        return $this->actingAs(User::firstOrCreate(['email' => 's@x.ph'], ['name' => 'S', 'password' => 'secret123', 'role' => 'staff']));
    }

    private function admin(): static
    {
        return $this->actingAs(User::firstOrCreate(['email' => 'a@x.ph'], ['name' => 'A', 'password' => 'secret123', 'role' => 'admin']));
    }

    private function newPermitPayload(array $over = []): array
    {
        return $over + [
            'application_type' => 'New',
            'entity_no' => 'BUS000100',
            'etracs_id' => 'B142202401',
            'business_name' => 'Lola Nena Eatery',
            'owner_name' => 'Nena Cruz',
            'nature_of_business' => 'Eatery',
            'classification' => 'food',
            'street' => 'Rizal St.',
            'barangay' => 'Barangay I',
            'city' => 'San Carlos City',
            'province' => 'Negros Occidental',
            'employees' => [
                ['entity_no' => 'IND1', 'full_name' => 'Ana B. Reyes', 'occupation' => 'Cashier', 'employment_status' => 'Fulltime', 'employment_type' => 'Current Work'],
                ['entity_no' => 'IND2', 'full_name' => 'Ben C. Santos', 'occupation' => 'Cook'],
            ],
            'inspector_id' => $this->inspector->id,
            'physician_id' => $this->physician->id,
            'or_no' => '1234567',
            'or_amount' => 500,
            'or_date' => now()->toDateString(),
        ];
    }

    public function test_api_requires_login(): void
    {
        $this->getJson('/api/establishments')->assertUnauthorized();
    }

    public function test_new_permit_creates_establishment_employees_and_numbered_permit(): void
    {
        $res = $this->staff()->postJson('/api/permits', $this->newPermitPayload())->assertCreated();

        $year = now()->year;
        $res->assertJsonPath('permit_no', "SP-{$year}-00001")
            ->assertJsonPath('issued_at', now()->toDateString())
            ->assertJsonPath('expires_at', "{$year}-12-31")
            ->assertJsonPath('establishment.business_name', 'Lola Nena Eatery');
        $this->assertSame(2, Employee::count());

        // The next permit continues the sequence.
        $second = $this->newPermitPayload(['entity_no' => 'BUS000101', 'business_name' => 'Other']);
        $this->staff()->postJson('/api/permits', $second)->assertCreated()->assertJsonPath('permit_no', "SP-{$year}-00002");
    }

    public function test_one_permit_per_establishment_per_year(): void
    {
        $this->staff()->postJson('/api/permits', $this->newPermitPayload())->assertCreated();
        $this->staff()->postJson('/api/permits', $this->newPermitPayload())->assertStatus(422);

        $this->assertSame(1, Permit::count());
        $this->assertSame(1, Establishment::count());
    }

    public function test_renewal_uses_the_existing_establishment(): void
    {
        $est = Establishment::create(['entity_no' => 'BUS9', 'business_name' => 'Old Shop', 'classification' => 'non_food', 'barangay' => 'Rizal']);
        Permit::create([
            'permit_no' => 'SP-2025-00001', 'establishment_id' => $est->id, 'application_type' => 'New',
            'issued_at' => '2025-03-01', 'expires_at' => '2025-12-31',
        ]);

        $this->staff()->postJson('/api/permits', [
            'application_type' => 'Renewal', 'establishment_id' => $est->id,
            'inspector_id' => $this->inspector->id, 'physician_id' => $this->physician->id,
            'or_no' => '77', 'or_amount' => 300, 'or_date' => now()->toDateString(),
        ])->assertCreated()->assertJsonPath('application_type', 'RENEWAL');

        $this->assertSame(2, $est->permits()->count());
        $this->assertSame(1, Establishment::count());
    }

    public function test_permit_needs_a_receipt_and_signatories(): void
    {
        $this->staff()->postJson('/api/permits', ['application_type' => 'New'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['entity_no', 'business_name', 'classification', 'barangay', 'inspector_id', 'physician_id', 'or_no', 'or_amount', 'or_date']);
    }

    public function test_permit_status_follows_the_dates(): void
    {
        $est = Establishment::create(['entity_no' => 'B1', 'business_name' => 'X', 'classification' => 'food']);
        $mk = fn ($exp, $issued) => Permit::create([
            'permit_no' => 'SP-'.$issued.'-'.random_int(10000, 99999), 'establishment_id' => $est->id, 'application_type' => 'New',
            'issued_at' => $issued.'-01-01', 'expires_at' => $exp,
        ])->status;

        $this->assertSame('Expired', $mk(now()->subDay()->toDateString(), 2001));
        $this->assertSame('Expiring', $mk(now()->addDays(10)->toDateString(), 2002));
        $this->assertSame('Active', $mk(now()->addDays(90)->toDateString(), 2003));
    }

    public function test_establishment_list_shows_latest_permit_and_filters_by_status_and_year(): void
    {
        $a = Establishment::create(['entity_no' => 'A', 'business_name' => 'Alpha Bakery', 'classification' => 'food', 'barangay' => 'Rizal']);
        $b = Establishment::create(['entity_no' => 'B', 'business_name' => 'Beta Hardware', 'classification' => 'non_food', 'barangay' => 'Punao']);
        $mk = fn ($est, $no, $issued, $expires) => Permit::create(['permit_no' => $no, 'establishment_id' => $est->id, 'application_type' => 'New', 'issued_at' => $issued, 'expires_at' => $expires]);
        $mk($a, 'SP-2024-00001', '2024-02-01', '2024-12-31');
        $mk($a, 'SP-2025-00001', '2025-02-01', now()->addDays(120)->toDateString());
        $mk($b, 'SP-2024-00002', '2024-03-01', '2024-12-31');

        $all = $this->staff()->getJson('/api/establishments')->assertOk();
        $this->assertSame(2, $all->json('total'));
        $alpha = collect($all->json('data'))->firstWhere('business_name', 'Alpha Bakery');
        $this->assertSame('SP-2025-00001', $alpha['permit']['permit_no']); // newest one

        $this->staff()->getJson('/api/establishments?status=Expired')->assertJsonPath('total', 1)->assertJsonPath('data.0.business_name', 'Beta Hardware');
        $this->staff()->getJson('/api/establishments?status=Active')->assertJsonPath('total', 1)->assertJsonPath('data.0.business_name', 'Alpha Bakery');
        $this->staff()->getJson('/api/establishments?year=2024')->assertJsonPath('total', 2);
        $this->staff()->getJson('/api/establishments?classification=non_food')->assertJsonPath('total', 1);
        $this->staff()->getJson('/api/establishments?q=SP-2025-00001')->assertJsonPath('total', 1);
    }

    public function test_batch_health_card_print_issues_one_card_per_employee_per_year(): void
    {
        $this->staff()->postJson('/api/permits', $this->newPermitPayload())->assertCreated();
        $est = Establishment::first();

        $first = $this->staff()->postJson('/api/print/health-cards', ['establishment_ids' => [$est->id]])->assertOk();
        $this->assertCount(2, $first->json('data'));
        $year = now()->year;
        $this->assertSame("HC-{$year}-000001", $first->json('data.0.card.hc_no'));

        // Printing again reuses the same cards.
        $again = $this->staff()->postJson('/api/print/health-cards', ['establishment_ids' => [$est->id]])->assertOk();
        $this->assertSame($first->json('data.0.card.hc_no'), $again->json('data.0.card.hc_no'));
        $this->assertSame(2, \App\Models\HealthCard::count());
        $this->assertSame($this->physician->full_name, $again->json('data.0.physician.full_name'));
        $this->assertSame($this->inspector->full_name, $again->json('data.0.inspector.full_name'));
    }

    public function test_batch_permit_print_returns_the_latest_permit_of_each_business(): void
    {
        $this->staff()->postJson('/api/permits', $this->newPermitPayload())->assertCreated();
        $this->staff()->postJson('/api/permits', $this->newPermitPayload(['entity_no' => 'BUS2', 'business_name' => 'Two']))->assertCreated();
        $ids = Establishment::pluck('id')->all();

        $res = $this->staff()->postJson('/api/print/permits', ['establishment_ids' => $ids])->assertOk();
        $this->assertCount(2, $res->json('data'));
        $this->assertNotNull($res->json('data.0.establishment.business_name'));
        $this->assertSame('Ray Marabillo', $res->json('data.0.inspector.full_name'));
    }

    private function inspectionPayload(Establishment $est, array $items, array $over = []): array
    {
        $aide = Personnel::firstOrCreate(['full_name' => 'Aide One', 'role' => 'aide'], ['position' => 'Sanitation Aide']);

        return $over + [
            'establishment_id' => $est->id,
            'inspected_on' => now()->toDateString(),
            'personnel_count' => 5,
            'certificate_count' => 3,
            'inspector_id' => $this->inspector->id,
            'aide_ids' => [$aide->id],
            'violations' => 'Dirty kitchen',
            'items' => $items,
        ];
    }

    public function test_food_inspection_is_scored_5_demerits_per_item(): void
    {
        $est = Establishment::create(['entity_no' => 'F', 'business_name' => 'Food Place', 'classification' => 'food']);
        $items = [
            ['item_no' => 1, 'assessment' => 'a', 'corrective_measure' => 'c'],
            ['item_no' => 3, 'assessment' => 'a', 'corrective_measure' => 'c'],
            ['item_no' => 5, 'assessment' => 'a', 'corrective_measure' => 'c'],
            ['item_no' => 17, 'assessment' => 'a', 'corrective_measure' => 'c'],
            ['item_no' => 10, 'assessment' => 'a', 'corrective_measure' => 'c'],
        ];

        $this->staff()->postJson('/api/inspections', $this->inspectionPayload($est, $items))
            ->assertCreated()
            ->assertJsonPath('demerit_total', 25)
            ->assertJsonPath('rating', 75)
            ->assertJsonPath('standard', 'Very Satisfactory')
            ->assertJsonCount(5, 'items');
    }

    public function test_rating_standards_and_clean_inspection(): void
    {
        $est = Establishment::create(['entity_no' => 'F', 'business_name' => 'Food Place', 'classification' => 'food']);
        $rows = fn (int $n) => collect(range(1, $n))->map(fn ($i) => ['item_no' => $i])->all();

        $this->staff()->postJson('/api/inspections', $this->inspectionPayload($est, []))->assertJsonPath('rating', 100)->assertJsonPath('standard', 'Excellent');
        $this->staff()->postJson('/api/inspections', $this->inspectionPayload($est, $rows(2)))->assertJsonPath('rating', 90)->assertJsonPath('standard', 'Excellent');
        $this->staff()->postJson('/api/inspections', $this->inspectionPayload($est, $rows(6)))->assertJsonPath('rating', 70)->assertJsonPath('standard', 'Very Satisfactory');
        $this->staff()->postJson('/api/inspections', $this->inspectionPayload($est, $rows(10)))->assertJsonPath('rating', 50)->assertJsonPath('standard', 'Satisfactory');
        $this->staff()->postJson('/api/inspections', $this->inspectionPayload($est, $rows(11)))->assertJsonPath('rating', 45)->assertJsonPath('standard', 'Unsatisfactory');
    }

    public function test_non_food_inspection_has_no_checklist_or_rating(): void
    {
        $est = Establishment::create(['entity_no' => 'N', 'business_name' => 'Hardware', 'classification' => 'non_food']);

        $res = $this->staff()->postJson('/api/inspections', $this->inspectionPayload($est, [['item_no' => 1]]))->assertCreated();
        $this->assertNull($res->json('rating'));
        $this->assertNull($res->json('standard'));
        $this->assertSame(0, $res->json('demerit_total'));
        $this->assertSame([], $res->json('items'));
    }

    public function test_inspection_rejects_repeated_items_and_too_many_aides(): void
    {
        $est = Establishment::create(['entity_no' => 'F', 'business_name' => 'Food Place', 'classification' => 'food']);

        $this->staff()->postJson('/api/inspections', $this->inspectionPayload($est, [['item_no' => 2], ['item_no' => 2]]))
            ->assertStatus(422)->assertJsonValidationErrors(['items.0.item_no']);

        $aides = collect(range(1, 5))->map(fn ($i) => Personnel::create(['full_name' => "Aide $i", 'position' => 'SA', 'role' => 'aide'])->id)->all();
        $this->staff()->postJson('/api/inspections', $this->inspectionPayload($est, [], ['aide_ids' => $aides]))
            ->assertStatus(422)->assertJsonValidationErrors(['aide_ids']);
    }

    public function test_editing_an_inspection_rescored_it(): void
    {
        $est = Establishment::create(['entity_no' => 'F', 'business_name' => 'Food Place', 'classification' => 'food']);
        $id = $this->staff()->postJson('/api/inspections', $this->inspectionPayload($est, [['item_no' => 1], ['item_no' => 2]]))->json('id');

        $this->staff()->putJson("/api/inspections/$id", $this->inspectionPayload($est, [['item_no' => 4]]))
            ->assertOk()->assertJsonPath('rating', 95)->assertJsonCount(1, 'items');
    }

    public function test_sanitary_order_sequence_and_person_limit(): void
    {
        $est = Establishment::create(['entity_no' => 'P', 'business_name' => 'Piggery', 'classification' => 'non_food']);
        $payload = fn () => [
            'establishment_id' => $est->id, 'inspected_on' => '2026-03-01', 'processed_on' => '2026-03-02',
            'violations_noted' => 'No business permit.', 'order_text' => 'Transfer within 15 days.',
            'head_inspector_id' => $this->inspector->id, 'physician_id' => $this->physician->id,
            'personnel_ids' => [$this->inspector->id],
        ];

        $this->staff()->postJson('/api/sanitary-orders', $payload())->assertCreated()->assertJsonPath('sequence', 1);
        $this->staff()->postJson('/api/sanitary-orders', $payload())->assertCreated()->assertJsonPath('sequence', 2);

        $many = collect(range(1, 6))->map(fn ($i) => Personnel::create(['full_name' => "I $i", 'position' => 'SI', 'role' => 'inspector'])->id)->all();
        $this->staff()->postJson('/api/sanitary-orders', ['personnel_ids' => $many] + $payload())->assertStatus(422)->assertJsonValidationErrors(['personnel_ids']);
    }

    public function test_a_sanitary_order_follows_one_of_the_printed_forms(): void
    {
        $est = Establishment::create(['entity_no' => 'P2', 'business_name' => 'Purisima Farm', 'classification' => 'non_food']);
        $payload = fn (array $over = []) => $over + [
            'establishment_id' => $est->id, 'inspected_on' => '2026-03-01', 'processed_on' => '2026-03-31',
            'violations_noted' => 'No business permit.', 'order_text' => 'Transfer within 15 days.',
        ];

        // no form given: the general one
        $first = $this->staff()->postJson('/api/sanitary-orders', $payload())->assertCreated()->assertJsonPath('order_type', 'general')->assertJsonPath('previous_processed_on', null);

        $second = $this->staff()->postJson('/api/sanitary-orders', $payload(['order_type' => 'piggery_poultry', 'processed_on' => '2026-04-24']))
            ->assertCreated()->assertJsonPath('order_type', 'piggery_poultry')->assertJsonPath('sequence', 2)->assertJsonPath('previous_processed_on', '2026-03-31');

        $this->staff()->postJson('/api/sanitary-orders', $payload(['order_type' => 'nonsense']))->assertStatus(422)->assertJsonValidationErrors('order_type');

        // editing without a form keeps it; the list and the single order both carry the previous date for printing
        $this->staff()->putJson('/api/sanitary-orders/'.$second->json('id'), $payload(['processed_on' => '2026-04-25']))->assertOk()->assertJsonPath('order_type', 'piggery_poultry');
        $this->staff()->putJson('/api/sanitary-orders/'.$second->json('id'), $payload(['order_type' => 'water_refilling']))->assertOk()->assertJsonPath('order_type', 'water_refilling');
        $this->staff()->getJson('/api/sanitary-orders/'.$second->json('id'))->assertOk()->assertJsonPath('previous_processed_on', '2026-03-31');
        $this->staff()->getJson('/api/sanitary-orders')->assertOk()->assertJsonPath('data.0.previous_processed_on', '2026-03-31');
    }

    public function test_dashboard_and_summary_report(): void
    {
        $this->staff()->postJson('/api/permits', $this->newPermitPayload())->assertCreated();
        $this->staff()->postJson('/api/permits', $this->newPermitPayload(['entity_no' => 'BUS3', 'business_name' => 'Hardware', 'classification' => 'non_food', 'barangay' => 'Rizal']))->assertCreated();
        $this->staff()->postJson('/api/print/health-cards', ['establishment_ids' => [Establishment::first()->id]])->assertOk();

        $d = $this->staff()->getJson('/api/dashboard')->assertOk();
        $this->assertSame(2, $d->json('totals.permits'));
        $this->assertSame(1, $d->json('totals.food'));
        $this->assertSame(1, $d->json('totals.non_food'));
        $this->assertSame(2, $d->json('totals.health_cards'));
        $this->assertCount(12, $d->json('permits_by_month'));

        $r = $this->staff()->getJson('/api/reports/summary')->assertOk();
        $this->assertSame(2, $r->json('totals.permits'));
        $this->assertCount(2, $r->json('rows'));
        $this->assertCount(2, $r->json('by_barangay'));
        $this->staff()->getJson('/api/reports/summary?classification=food')->assertJsonPath('totals.permits', 1);
    }

    public function test_only_admin_can_delete_and_manage_personnel(): void
    {
        $this->staff()->postJson('/api/permits', $this->newPermitPayload())->assertCreated();
        $permit = Permit::first();

        $this->staff()->deleteJson("/api/permits/{$permit->id}")->assertForbidden();
        $this->staff()->postJson('/api/personnel', ['full_name' => 'X', 'position' => 'SA', 'role' => 'aide'])->assertForbidden();

        $this->admin()->postJson('/api/personnel', ['full_name' => 'New Aide', 'position' => 'Sanitation Aide', 'role' => 'aide'])->assertCreated();
        $this->admin()->deleteJson("/api/permits/{$permit->id}")->assertOk();
        $this->assertSame(0, Permit::count());
    }

    public function test_scims_search_falls_back_when_disabled(): void
    {
        $this->staff()->getJson('/api/scims/juridicals?q=gaisano')->assertOk()->assertJsonPath('enabled', false);
    }

    public function test_login_logout(): void
    {
        User::create(['name' => 'S', 'email' => 'login@x.ph', 'password' => 'secret123', 'role' => 'staff']);

        $this->withHeader('Referer', 'http://localhost:5173')->postJson('/api/login', ['email' => 'login@x.ph', 'password' => 'wrong'])->assertStatus(422);
        $this->withHeader('Referer', 'http://localhost:5173')->postJson('/api/login', ['email' => 'login@x.ph', 'password' => 'secret123'])->assertOk()->assertJsonPath('user.email', 'login@x.ph');
    }

    public function test_logo_upload_is_stored_and_exposed(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $est = Establishment::create(['entity_no' => 'L1', 'business_name' => 'Logo Shop', 'classification' => 'food']);

        $res = $this->staff()->post("/api/establishments/{$est->id}/logo", ['logo' => \Illuminate\Http\UploadedFile::fake()->image('logo.png', 200, 200)], ['Accept' => 'application/json'])->assertOk();

        $this->assertNotNull($res->json('logo_url'));
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($est->fresh()->logo_path);
        $this->staff()->post("/api/establishments/{$est->id}/logo", ['logo' => \Illuminate\Http\UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertStatus(422);
    }
}
