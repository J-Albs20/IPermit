<?php

namespace Tests\Feature;

use App\Models\Establishment;
use App\Models\HealthCard;
use App\Models\Inspection;
use App\Models\Permit;
use App\Models\Personnel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileInspectorTest extends TestCase
{
    use RefreshDatabase;

    private Personnel $me;       // the signed-in inspector
    private Personnel $other;    // another inspector
    private Personnel $aide1;
    private Personnel $aide2;
    private User $inspector;
    private Establishment $food;
    private Establishment $nonFood;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->me = Personnel::create(['full_name' => 'Ray Marabillo', 'position' => 'Sanitation Inspector IV/OIC', 'role' => 'inspector', 'is_head' => true]);
        $this->other = Personnel::create(['full_name' => 'Harfel Dolubio', 'position' => 'Sanitary Inspector I', 'role' => 'inspector']);
        $this->aide1 = Personnel::create(['full_name' => 'Janet Lopez', 'position' => 'Sanitation Aide', 'role' => 'aide']);
        $this->aide2 = Personnel::create(['full_name' => 'Rico Salas', 'position' => 'Sanitation Aide', 'role' => 'aide']);
        $this->inspector = User::create(['name' => 'Ray', 'email' => 'ray@cho.ph', 'password' => 'secret123', 'role' => 'inspector', 'personnel_id' => $this->me->id]);

        $this->food = $this->establishment('F1', 'Lola Nena Eatery', 'food');
        $this->nonFood = $this->establishment('N1', 'Rizal Hardware', 'non_food');
    }

    private function establishment(string $entity, string $name, string $class): Establishment
    {
        $est = Establishment::create(['entity_no' => $entity, 'business_name' => $name, 'classification' => $class, 'street' => 'Rizal St.', 'barangay' => 'Barangay I', 'city' => 'San Carlos City', 'latitude' => 10.49, 'longitude' => 123.41, 'owner_name' => 'Nena Cruz']);
        $est->employees()->createMany([['entity_no' => $entity.'a', 'full_name' => 'A'], ['entity_no' => $entity.'b', 'full_name' => 'B'], ['entity_no' => $entity.'c', 'full_name' => 'C']]);
        Permit::create(['permit_no' => 'SP-'.now()->year.'-'.($class === 'food' ? '00001' : '00002'), 'establishment_id' => $est->id, 'application_type' => 'Renewal', 'issued_at' => now()->startOfYear()->addDays(3), 'expires_at' => now()->endOfYear()]);

        return $est;
    }

    private function pending(Establishment $est, ?Personnel $who = null): Inspection
    {
        return Inspection::create(['establishment_id' => $est->id, 'inspector_id' => ($who ?? $this->me)->id, 'status' => 'pending', 'scheduled_for' => now()->addDay(), 'inspected_on' => now()->addDay(), 'personnel_count' => 3, 'certificate_count' => 1]);
    }

    private function asInspector(): static
    {
        Sanctum::actingAs($this->inspector, ['inspector']);

        return $this;
    }

    /** The checklist exactly as the app sends it: all 20 items, the given item numbers not complying. */
    private function checklist(array $failedNos): string
    {
        return json_encode(collect(config('sanitary.items'))->map(fn ($label, $no) => [
            'item' => $label,
            'passed' => ! in_array($no, $failedNos, true),
            'assessment' => in_array($no, $failedNos, true) ? "Found problem at $no" : '',
            'measure' => in_array($no, $failedNos, true) ? "Fix item $no" : '',
        ])->values()->all());
    }

    private function body(array $over = []): array
    {
        return $over + [
            'inspected_on' => now()->toDateString(), 'remarks' => 'Dirty kitchen', 'received_by' => 'Nena Cruz',
            'checklist' => $this->checklist([2, 4, 6, 8]), 'personnel_count' => 5, 'health_certificates' => 3,
            'latitude' => 10.4936, 'longitude' => 123.4175, 'team' => [$this->aide1->id, $this->aide2->id],
            'photos' => [UploadedFile::fake()->image('a.jpg', 300, 300), UploadedFile::fake()->image('b.jpg', 300, 300)],
            'owner_signature' => UploadedFile::fake()->image('sig.png', 200, 100),
        ];
    }

    private function submit(Inspection $i, array $body): \Illuminate\Testing\TestResponse
    {
        return $this->asInspector()->post("/api/inspector/inspections/{$i->id}/submit", $body, ['Accept' => 'application/json']);
    }

    // ---------------- sign in ----------------

    public function test_an_inspector_signs_in_with_a_token(): void
    {
        $res = $this->postJson('/api/mobile/login', ['email' => 'ray@cho.ph', 'password' => 'secret123', 'device_name' => 'Pixel 7'])->assertOk();
        $this->assertNotEmpty($res->json('token'));
        $res->assertJsonPath('user.email', 'ray@cho.ph')->assertJsonPath('user.role', 'inspector');

        $this->withHeader('Authorization', 'Bearer '.$res->json('token'))->getJson('/api/user')->assertOk()->assertJsonPath('name', 'Ray');
    }

    public function test_wrong_password_staff_and_unlinked_accounts_cannot_use_the_app(): void
    {
        $this->postJson('/api/mobile/login', ['email' => 'ray@cho.ph', 'password' => 'nope', 'device_name' => 'x'])->assertStatus(422);

        User::create(['name' => 'Office', 'email' => 'office@cho.ph', 'password' => 'secret123', 'role' => 'staff']);
        $this->postJson('/api/mobile/login', ['email' => 'office@cho.ph', 'password' => 'secret123', 'device_name' => 'x'])->assertForbidden();

        User::create(['name' => 'Loose', 'email' => 'loose@cho.ph', 'password' => 'secret123', 'role' => 'inspector']);
        $this->postJson('/api/mobile/login', ['email' => 'loose@cho.ph', 'password' => 'secret123', 'device_name' => 'x'])->assertForbidden();
    }

    public function test_logout_revokes_the_token(): void
    {
        $token = $this->postJson('/api/mobile/login', ['email' => 'ray@cho.ph', 'password' => 'secret123', 'device_name' => 'x'])->json('token');
        $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/mobile/logout')->assertOk();
        $this->assertSame(0, $this->inspector->tokens()->count());
    }

    public function test_an_inspector_token_reaches_nothing_in_the_office_api_and_staff_cannot_use_the_app_api(): void
    {
        $this->asInspector()->getJson('/api/establishments')->assertForbidden();
        $this->asInspector()->getJson('/api/dashboard')->assertForbidden();
        $this->asInspector()->postJson('/api/permits', [])->assertForbidden();

        Sanctum::actingAs(User::create(['name' => 'Office', 'email' => 'o@cho.ph', 'password' => 'secret123', 'role' => 'staff']));
        $this->getJson('/api/inspector/inspections')->assertForbidden();
    }

    public function test_inspectors_cannot_sign_in_to_the_office_web_app(): void
    {
        $this->withHeader('Referer', 'http://localhost:5173')->postJson('/api/login', ['email' => 'ray@cho.ph', 'password' => 'secret123'])
            ->assertStatus(422)->assertJsonValidationErrors('email');
    }

    // ---------------- the inspector's list ----------------

    public function test_the_list_holds_only_my_inspections_in_the_shape_the_app_reads(): void
    {
        $mine = $this->pending($this->food);
        $this->pending($this->nonFood, $this->other);
        // the count is how many of the establishment's personnel hold a valid certificate: a person counts once,
        // an expired card does not count, and a card of someone who is not on the employee list does not count
        HealthCard::create(['hc_no' => 'HC-1', 'establishment_id' => $this->food->id, 'entity_no' => 'F1a', 'issued_at' => now(), 'expires_at' => now()->endOfYear(), 'full_name' => 'A']);
        HealthCard::create(['hc_no' => 'HC-2', 'establishment_id' => $this->food->id, 'entity_no' => 'F1a', 'issued_at' => now(), 'expires_at' => now()->endOfYear(), 'full_name' => 'A']);
        HealthCard::create(['hc_no' => 'HC-3', 'establishment_id' => $this->food->id, 'entity_no' => 'F1b', 'issued_at' => now()->subYears(2), 'expires_at' => now()->subYear(), 'full_name' => 'B']);
        HealthCard::create(['hc_no' => 'HC-4', 'entity_no' => 'NOTME', 'issued_at' => now(), 'expires_at' => now()->endOfYear(), 'full_name' => 'Z']);

        $res = $this->asInspector()->getJson('/api/inspector/inspections')->assertOk();
        $this->assertCount(1, $res->json('data'));
        $row = $res->json('data.0');

        $this->assertSame($mine->id, $row['id']);
        $this->assertSame('pending', $row['status']);
        $this->assertNull($row['result']);
        $this->assertSame(now()->addDay()->toDateString(), $row['scheduled_date']);
        $this->assertSame('SP-'.now()->year.'-00001', $row['sanitary_permit_no']);
        $this->assertSame('renewal', $row['application_type']);
        $this->assertSame(3, $row['personnel_count']);
        $this->assertSame(1, $row['health_certificates']);
        $this->assertSame([], $row['checklist']);
        $this->assertSame('Lola Nena Eatery', $row['establishment']['name']);
        $this->assertSame('Rizal St., Barangay I, San Carlos City', $row['establishment']['address']);
        $this->assertSame('food', $row['establishment']['type']);
        $this->assertSame(10.49, $row['establishment']['latitude']);
        $this->assertSame('Nena Cruz', $row['establishment']['owner_name']);
    }

    public function test_the_list_filters_by_status_and_someone_elses_inspection_is_not_found(): void
    {
        $open = $this->pending($this->food);
        $done = $this->pending($this->nonFood);
        $done->update(['status' => 'completed']);
        $theirs = $this->pending($this->food, $this->other);

        $this->asInspector()->getJson('/api/inspector/inspections?status=pending')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $open->id);
        $this->asInspector()->getJson('/api/inspector/inspections?status=completed')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $done->id);
        $this->asInspector()->getJson("/api/inspector/inspections/{$open->id}")->assertOk();
        $this->asInspector()->getJson("/api/inspector/inspections/{$theirs->id}")->assertNotFound();
        $this->asInspector()->postJson("/api/inspector/inspections/{$theirs->id}/submit", [])->assertNotFound();
    }

    public function test_the_team_list_is_the_sanitation_aides(): void
    {
        $res = $this->asInspector()->getJson('/api/inspector/staff')->assertOk();
        $this->assertSame(['Janet Lopez', 'Rico Salas'], collect($res->json('data'))->pluck('name')->all());
        $this->assertSame(['id', 'entity_no', 'name', 'position', 'employment', 'title', 'is_head', 'is_physician'], array_keys($res->json('data.0')));
    }

    // ---------------- submitting ----------------

    public function test_a_food_inspection_is_submitted_scored_and_stored(): void
    {
        $i = $this->pending($this->food);

        $res = $this->submit($i, $this->body())->assertOk();

        // scored on the server: 4 items x 5 = 20 demerits
        $res->assertJsonPath('data.status', 'completed')->assertJsonPath('data.rating', 80)->assertJsonPath('data.standard', 'Very Satisfactory')
            ->assertJsonPath('data.demerit_points', 20)->assertJsonPath('data.result', 'passed')
            ->assertJsonPath('data.received_by', 'Nena Cruz')->assertJsonPath('data.remarks', 'Dirty kitchen');
        $this->assertCount(20, $res->json('data.checklist'));
        $this->assertCount(4, collect($res->json('data.checklist'))->where('passed', false));
        $this->assertCount(2, $res->json('data.photos'));
        $this->assertCount(2, $res->json('data.team'));
        $this->assertNotEmpty($res->json('data.owner_signature'));

        $i->refresh();
        $this->assertSame('completed', $i->status);
        $this->assertSame('mobile', $i->submitted_via);
        $this->assertSame(5, $i->personnel_count);
        $this->assertSame(3, $i->certificate_count);
        $this->assertEqualsWithDelta(10.4936, $i->latitude, 0.00001);
        $this->assertSame([2, 4, 6, 8], $i->items()->pluck('item_no')->all());
        $this->assertSame('Fix item 4', $i->items()->where('item_no', 4)->value('corrective_measure'));
        $this->assertEqualsCanonicalizing([$this->aide1->id, $this->aide2->id], $i->aides->pluck('id')->all());
        $this->assertSame($this->aide1->entity_no.','.$this->aide2->entity_no, $i->sanitary_aides);
        $this->assertSame(2, $i->photos()->count());
        $this->assertStringContainsString('Found problem at 4', (string) $i->assessment);
        $this->assertStringContainsString('Fix item 4', (string) $i->measurement);
        foreach ($i->photos as $p) {
            Storage::disk('public')->assertExists($p->path);
        }
        Storage::disk('public')->assertExists($i->owner_signature_path);
    }

    public function test_a_poor_food_inspection_fails(): void
    {
        $i = $this->pending($this->food);

        $this->submit($i, $this->body(['checklist' => $this->checklist(range(1, 11))]))->assertOk()
            ->assertJsonPath('data.rating', 45)->assertJsonPath('data.standard', 'Unsatisfactory')->assertJsonPath('data.result', 'failed');
    }

    public function test_a_non_food_inspection_has_no_checklist_or_rating(): void
    {
        $i = $this->pending($this->nonFood);

        $res = $this->submit($i, $this->body(['checklist' => $this->checklist([1, 2, 3])]))->assertOk();
        $this->assertNull($res->json('data.rating'));
        $this->assertNull($res->json('data.standard'));
        $this->assertSame([], $res->json('data.checklist'));
        $this->assertSame(0, $i->items()->count());
        $res->assertJsonPath('data.result', 'failed'); // violations were noted

        $clean = $this->pending($this->nonFood);
        $this->submit($clean, $this->body(['remarks' => '', 'checklist' => '[]']))->assertOk()->assertJsonPath('data.result', 'passed');
    }

    public function test_it_cannot_be_submitted_twice(): void
    {
        $i = $this->pending($this->food);
        $this->submit($i, $this->body())->assertOk();
        $this->submit($i, $this->body())->assertStatus(409);
        $this->assertSame(4, $i->items()->count());
    }

    public function test_bad_submissions_are_refused_and_nothing_is_saved(): void
    {
        $i = $this->pending($this->food);
        $badItem = json_encode([['item' => 'Made up item', 'passed' => false, 'assessment' => '', 'measure' => '']]);

        $this->submit($i, $this->body(['checklist' => $badItem]))->assertStatus(422)->assertJsonValidationErrors('checklist.0.item');
        $this->submit($i, $this->body(['team' => [$this->other->id]]))->assertStatus(422)->assertJsonValidationErrors('team.0');
        $this->submit($i, $this->body(['inspected_on' => now()->addDays(3)->toDateString()]))->assertStatus(422)->assertJsonValidationErrors('inspected_on');
        $this->submit($i, $this->body(['latitude' => 400]))->assertStatus(422)->assertJsonValidationErrors('latitude');
        $this->submit($i, $this->body(['photos' => array_map(fn ($n) => UploadedFile::fake()->image("$n.jpg", 50, 50), range(1, 11))]))->assertStatus(422)->assertJsonValidationErrors('photos');

        $this->assertSame('pending', $i->fresh()->status);
        $this->assertSame(0, $i->items()->count());
        $this->assertSame(0, $i->photos()->count());
    }

    public function test_the_office_sees_what_the_inspector_sent(): void
    {
        $i = $this->pending($this->food);
        $this->submit($i, $this->body())->assertOk();

        Sanctum::actingAs(User::create(['name' => 'Office', 'email' => 'o@cho.ph', 'password' => 'secret123', 'role' => 'staff']));
        $web = $this->getJson("/api/inspections/{$i->id}")->assertOk();
        $web->assertJsonPath('status', 'completed')->assertJsonPath('submitted_via', 'mobile')->assertJsonPath('received_by', 'Nena Cruz')->assertJsonPath('rating', 80);
        $this->assertCount(2, $web->json('photos'));
        $this->assertNotEmpty($web->json('photos.0.url'));
        $this->assertNotEmpty($web->json('owner_signature_url'));
        $this->assertEqualsWithDelta(123.4175, $web->json('longitude'), 0.00001);
        $this->assertArrayNotHasKey('owner_signature_path', $web->json());
    }

    // ---------------- scheduling from the office ----------------

    private function office(): static
    {
        Sanctum::actingAs(User::firstOrCreate(['email' => 'office@cho.ph'], ['name' => 'Office', 'password' => 'secret123', 'role' => 'staff']));

        return $this;
    }

    public function test_the_office_schedules_an_inspection_that_appears_on_the_inspectors_phone(): void
    {
        $date = now()->addDays(2)->toDateString();
        $res = $this->office()->postJson('/api/inspections/schedule', ['establishment_id' => $this->food->id, 'inspector_id' => $this->me->id, 'scheduled_for' => $date])->assertCreated();

        $res->assertJsonPath('status', 'pending')->assertJsonPath('scheduled_for', $date)->assertJsonPath('personnel_count', 3);

        $mobile = $this->asInspector()->getJson('/api/inspector/inspections?status=pending')->assertOk();
        $this->assertSame($res->json('id'), $mobile->json('data.0.id'));
        $this->assertSame($date, $mobile->json('data.0.scheduled_date'));
    }

    public function test_scheduling_needs_an_inspector_with_an_app_account_and_a_future_date(): void
    {
        $this->office()->postJson('/api/inspections/schedule', ['establishment_id' => $this->food->id, 'inspector_id' => $this->other->id, 'scheduled_for' => now()->addDay()->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors('inspector_id');
        $this->office()->postJson('/api/inspections/schedule', ['establishment_id' => $this->food->id, 'inspector_id' => $this->me->id, 'scheduled_for' => now()->subDay()->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors('scheduled_for');
        $this->office()->postJson('/api/inspections/schedule', ['establishment_id' => $this->food->id, 'inspector_id' => $this->aide1->id, 'scheduled_for' => now()->addDay()->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors('inspector_id');
    }

    public function test_a_pending_inspection_can_be_rescheduled_or_cancelled_but_not_a_done_one(): void
    {
        $i = $this->pending($this->food);
        $newDate = now()->addDays(5)->toDateString();

        $this->office()->putJson("/api/inspections/{$i->id}/schedule", ['inspector_id' => $this->me->id, 'scheduled_for' => $newDate])->assertOk()->assertJsonPath('scheduled_for', $newDate);
        $this->assertSame($newDate, $i->fresh()->inspected_on);

        $this->office()->deleteJson("/api/inspections/{$i->id}/schedule")->assertOk();
        $this->assertNull(Inspection::find($i->id));

        $done = $this->pending($this->nonFood);
        $this->submit($done, $this->body())->assertOk();
        $this->office()->putJson("/api/inspections/{$done->id}/schedule", ['inspector_id' => $this->me->id, 'scheduled_for' => $newDate])->assertStatus(422);
        $this->office()->deleteJson("/api/inspections/{$done->id}/schedule")->assertStatus(422);
        $this->assertNotNull(Inspection::find($done->id));
    }

    public function test_scheduled_inspections_do_not_count_in_the_office_numbers(): void
    {
        $this->pending($this->food);
        $done = $this->pending($this->nonFood);
        $this->submit($done, $this->body())->assertOk();

        $this->office()->getJson('/api/dashboard')->assertOk()->assertJsonPath('totals.inspections', 1);
        $this->office()->getJson('/api/inspections?status=pending')->assertJsonPath('total', 1);
        $this->office()->getJson('/api/inspections?status=completed')->assertJsonPath('total', 1);
    }

    // ---------------- accounts ----------------

    public function test_the_command_creates_an_inspector_login(): void
    {
        $this->artisan('inspector:create', ['email' => 'harfel@cho.ph', 'personnel' => 'Harfel Dolubio', '--password' => 'longenough1'])->assertSuccessful();

        $user = User::where('email', 'harfel@cho.ph')->first();
        $this->assertSame('inspector', $user->role);
        $this->assertSame($this->other->id, $user->personnel_id);
        $this->postJson('/api/mobile/login', ['email' => 'harfel@cho.ph', 'password' => 'longenough1', 'device_name' => 'x'])->assertOk();

        $this->artisan('inspector:create', ['email' => 'x@cho.ph', 'personnel' => 'Nobody Here', '--password' => 'longenough1'])->assertFailed();
        $this->artisan('inspector:create', ['email' => 'x@cho.ph', 'personnel' => (string) $this->aide1->id, '--password' => 'longenough1'])->assertFailed(); // an aide is not an inspector
    }

    public function test_the_personnel_list_shows_who_has_an_app_account(): void
    {
        $rows = $this->office()->getJson('/api/personnel?role=inspector')->assertOk()->json('data');
        $this->assertSame('ray@cho.ph', collect($rows)->firstWhere('id', $this->me->id)['account']['email']);
        $this->assertNull(collect($rows)->firstWhere('id', $this->other->id)['account']);
    }

    // ---------------- choosing an establishment (nothing assigned beforehand) ----------------

    public function test_an_inspector_lists_establishments_and_picks_one_without_being_assigned(): void
    {
        $list = $this->asInspector()->getJson('/api/inspector/establishments')->assertOk();
        $this->assertEqualsCanonicalizing(['Lola Nena Eatery', 'Rizal Hardware'], collect($list->json('data'))->pluck('name')->all());
        $this->asInspector()->getJson('/api/inspector/establishments?q=hardware')->assertOk()->assertJsonCount(1, 'data');

        HealthCard::create(['hc_no' => 'HC-9', 'establishment_id' => $this->food->id, 'entity_no' => 'F1c', 'issued_at' => now(), 'expires_at' => now()->endOfYear(), 'full_name' => 'C']);

        $res = $this->asInspector()->postJson('/api/inspector/inspections', ['establishment_id' => $this->food->id])->assertCreated();
        $res->assertJsonPath('data.status', 'pending')->assertJsonPath('data.establishment.id', $this->food->id)
            ->assertJsonPath('data.personnel_count', 3)->assertJsonPath('data.health_certificates', 1);
        $this->assertSame(1, Inspection::find($res->json('data.id'))->certificate_count);

        $row = Inspection::find($res->json('data.id'));
        $mine = Personnel::entityOf($this->me->id);
        $this->assertSame($mine, $row->inspector_name);
        $this->assertSame($mine, $row->created_by);
        $this->assertNotNull($row->permit_id);

        // it is now on my pending list, and picking the same establishment again gives the same inspection
        $this->asInspector()->getJson('/api/inspector/inspections?status=pending')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $row->id);
        $again = $this->asInspector()->postJson('/api/inspector/inspections', ['establishment_id' => $this->food->id])->assertOk();
        $this->assertSame($row->id, $again->json('data.id'));
        $this->assertSame(1, Inspection::count());

        $food = collect($this->asInspector()->getJson('/api/inspector/establishments')->json('data'))->firstWhere('id', $this->food->id);
        $this->assertSame($row->id, $food['open_inspection_id']);
        $this->assertNull($food['taken_by']);
    }

    public function test_an_establishment_picked_by_one_inspector_cannot_be_picked_by_another(): void
    {
        $this->asInspector()->postJson('/api/inspector/inspections', ['establishment_id' => $this->food->id])->assertCreated();

        $harfel = User::create(['name' => 'Harfel', 'email' => 'harfel@cho.ph', 'password' => 'secret123', 'role' => 'inspector', 'personnel_id' => $this->other->id]);
        Sanctum::actingAs($harfel, ['inspector']);

        $this->postJson('/api/inspector/inspections', ['establishment_id' => $this->food->id])->assertStatus(409);
        $this->postJson('/api/inspector/inspections', ['establishment_id' => $this->nonFood->id])->assertCreated();

        $food = collect($this->getJson('/api/inspector/establishments')->json('data'))->firstWhere('id', $this->food->id);
        $this->assertSame('Ray Marabillo', $food['taken_by']);
        $this->assertNull($food['open_inspection_id']);
        $this->assertSame(2, Inspection::count());
    }

    public function test_picking_an_establishment_needs_a_real_one_and_not_a_past_date(): void
    {
        $this->asInspector()->postJson('/api/inspector/inspections', ['establishment_id' => 9999])->assertStatus(422)->assertJsonValidationErrors('establishment_id');
        $this->asInspector()->postJson('/api/inspector/inspections', ['establishment_id' => $this->food->id, 'scheduled_for' => now()->subDay()->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors('scheduled_for');
        $this->assertSame(0, Inspection::count());
    }

    // ---------------- pinning the establishment on the map ----------------

    public function test_the_inspector_pins_an_establishment_that_is_not_pinned(): void
    {
        $this->food->update(['latitude' => null, 'longitude' => null]);
        $i = $this->pending($this->food);

        $this->asInspector()->getJson("/api/inspector/inspections/{$i->id}")->assertOk()->assertJsonPath('data.establishment.latitude', null);

        $this->asInspector()->postJson("/api/inspector/inspections/{$i->id}/pin", ['latitude' => 10.5123456, 'longitude' => 123.4123456])
            ->assertOk()->assertJsonPath('data.establishment.latitude', 10.5123456)->assertJsonPath('data.establishment.longitude', 123.4123456);

        $this->assertEqualsWithDelta(10.5123456, $this->food->fresh()->latitude, 0.0000001);
        $this->assertEqualsWithDelta(123.4123456, $this->food->fresh()->longitude, 0.0000001);
    }

    public function test_pinning_needs_real_coordinates_my_own_pending_inspection(): void
    {
        $mine = $this->pending($this->food);
        $theirs = $this->pending($this->nonFood, $this->other);

        $this->asInspector()->postJson("/api/inspector/inspections/{$mine->id}/pin", ['latitude' => 120, 'longitude' => 123.4])->assertStatus(422)->assertJsonValidationErrors('latitude');
        $this->asInspector()->postJson("/api/inspector/inspections/{$mine->id}/pin", ['latitude' => 10.5])->assertStatus(422)->assertJsonValidationErrors('longitude');
        $this->asInspector()->postJson("/api/inspector/inspections/{$theirs->id}/pin", ['latitude' => 10.5, 'longitude' => 123.4])->assertNotFound();

        $mine->update(['status' => 'completed']);
        $this->asInspector()->postJson("/api/inspector/inspections/{$mine->id}/pin", ['latitude' => 10.5, 'longitude' => 123.4])->assertStatus(409);
    }

    // ---------------- the photo of the establishment, taken when the inspection starts ----------------

    public function test_the_inspector_takes_the_photo_of_the_establishment(): void
    {
        $i = $this->pending($this->food);
        $this->asInspector()->getJson("/api/inspector/inspections/{$i->id}")->assertOk()->assertJsonPath('data.establishment.photo_url', null);

        $first = $this->asInspector()->post("/api/inspector/inspections/{$i->id}/establishment-photo", ['photo' => UploadedFile::fake()->image('front.jpg')], ['Accept' => 'application/json'])
            ->assertOk();
        $path = $this->food->fresh()->photo_path;
        $this->assertNotNull($path);
        Storage::disk('public')->assertExists($path);
        $this->assertNotNull($first->json('data.establishment.photo_url'));

        // the office list and map read the same photo
        $this->assertNotNull($this->food->fresh()->photo_url);

        // a retake replaces the earlier photo
        $this->asInspector()->post("/api/inspector/inspections/{$i->id}/establishment-photo", ['photo' => UploadedFile::fake()->image('again.jpg')], ['Accept' => 'application/json'])->assertOk();
        Storage::disk('public')->assertMissing($path);
        Storage::disk('public')->assertExists($this->food->fresh()->photo_path);
    }

    public function test_the_establishment_photo_must_be_an_image_of_my_own_pending_inspection(): void
    {
        $mine = $this->pending($this->food);
        $theirs = $this->pending($this->nonFood, $this->other);
        $headers = ['Accept' => 'application/json'];

        $this->asInspector()->post("/api/inspector/inspections/{$mine->id}/establishment-photo", ['photo' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')], $headers)->assertStatus(422)->assertJsonValidationErrors('photo');
        $this->asInspector()->post("/api/inspector/inspections/{$theirs->id}/establishment-photo", ['photo' => UploadedFile::fake()->image('x.jpg')], $headers)->assertNotFound();

        $mine->update(['status' => 'completed']);
        $this->asInspector()->post("/api/inspector/inspections/{$mine->id}/establishment-photo", ['photo' => UploadedFile::fake()->image('x.jpg')], $headers)->assertStatus(409);
    }
}
