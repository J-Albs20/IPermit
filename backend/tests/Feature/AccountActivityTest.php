<?php

namespace Tests\Feature;

use App\Models\Personnel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountActivityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $staff;
    private Personnel $inspector;
    private Personnel $physician;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['name' => 'A', 'email' => 'a@x.ph', 'password' => 'secret123', 'role' => 'admin']);
        $this->staff = User::create(['name' => 'Maria Staff', 'email' => 's@x.ph', 'password' => 'secret123', 'role' => 'staff']);
        $this->inspector = Personnel::create(['full_name' => 'Ray Marabillo', 'position' => 'Sanitation Inspector IV/OIC', 'role' => 'inspector', 'is_head' => true]);
        $this->physician = Personnel::create(['full_name' => 'Jabbel Jayawon, M.D.', 'position' => 'CGDH-1, City Health Office', 'role' => 'physician', 'is_head' => true]);
    }

    private function addCertificate(User $by, string $name = 'Linda P. Tubada'): void
    {
        $this->actingAs($by)->postJson('/api/health-cards', [
            'entity_no' => 'IND'.random_int(1000, 9999), 'full_name' => $name, 'occupation' => 'Fish vendor', 'age' => 41, 'sex' => 'Female', 'nationality' => 'Filipino',
            'street' => 'Rizal St.', 'barangay' => 'Barangay IV', 'city' => 'San Carlos City', 'province' => 'Negros Occidental',
            'inspector_id' => $this->inspector->id, 'physician_id' => $this->physician->id,
        ])->assertCreated();
    }

    public function test_only_the_administrator_can_see_the_activity(): void
    {
        $this->actingAs($this->staff)->getJson('/api/admin/activity')->assertForbidden();
        $this->actingAs($this->staff)->getJson("/api/admin/activity/{$this->admin->id}")->assertForbidden();
    }

    public function test_each_account_is_credited_with_the_documents_it_added(): void
    {
        $this->addCertificate($this->staff);
        $this->addCertificate($this->staff, 'Pedro Cruz');
        $this->addCertificate($this->admin);

        $res = $this->actingAs($this->admin)->getJson('/api/admin/activity')->assertOk()
            ->assertJsonPath('totals.health_cards', 3)
            ->assertJsonPath('totals.all', 3);

        $mine = collect($res->json('accounts'))->keyBy('id');
        $this->assertSame(2, $mine[$this->staff->id]['counts']['health_cards']);
        $this->assertSame(2, $mine[$this->staff->id]['total']);
        $this->assertSame(1, $mine[$this->admin->id]['total']);
        $this->assertNotNull($mine[$this->staff->id]['last_at']);
        $this->assertSame(0, $res->json('unlinked.total'));
        $this->assertSame(3, collect($res->json('series.points'))->sum('health_cards'));
    }

    public function test_one_account_in_detail_shows_when_it_added_each_document(): void
    {
        $this->addCertificate($this->staff, 'Linda P. Tubada');

        $res = $this->actingAs($this->admin)->getJson("/api/admin/activity/{$this->staff->id}")->assertOk()
            ->assertJsonPath('account.name', 'Maria Staff')
            ->assertJsonPath('counts.health_cards', 1)
            ->assertJsonPath('counts.all', 1)
            ->assertJsonPath('recent.0.type', 'health_cards')
            ->assertJsonPath('recent.0.subject', 'Linda P. Tubada');

        $this->assertCount(24, $res->json('by_hour'));
        $this->assertSame(1, array_sum($res->json('by_hour')));
        $this->assertSame(1, array_sum($res->json('by_weekday')));
        $this->assertSame(now()->toDateString(), substr($res->json('recent.0.at'), 0, 10));
    }

    public function test_the_period_limits_what_is_counted(): void
    {
        $this->addCertificate($this->staff);

        $this->actingAs($this->admin)->getJson('/api/admin/activity?from=2020-01-01&to=2020-01-31')->assertOk()
            ->assertJsonPath('totals.all', 0)->assertJsonPath('range.from', '2020-01-01');
        $this->getJson('/api/admin/activity?from=2026-02-01&to=2026-01-01')->assertUnprocessable();
    }
}
