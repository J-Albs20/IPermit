<?php

namespace Tests\Feature;

use App\Models\Establishment;
use App\Models\HealthCard;
use App\Models\Permit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LogbookTest extends TestCase
{
    use RefreshDatabase;

    public function test_logbook_filters_by_day_month_and_barangay_and_names_the_creator(): void
    {
        $this->travelTo('2026-12-11 10:00');
        $user = User::create(['name' => 'Maria Staff', 'email' => 'm@x.ph', 'password' => 'secret123', 'role' => 'staff']);
        $this->actingAs($user);

        Establishment::create(['entity_no' => 'BUS1', 'business_name' => 'Eatery', 'classification' => 'food', 'barangay' => 'Barangay I']);
        Permit::create(['created_by' => $user->entity_no, 'permit_id' => 'SP-2026-00001', 'establishment' => 'BUS1', 'application_type' => 'NEW', 'issued_at' => '2026-12-11', 'expires_at' => '2026-12-31']);
        HealthCard::create(['hc_no' => 'HC-2026-000001', 'full_name' => 'Ana', 'work_address' => ['barangay' => 'Barangay II'], 'issued_at' => '2026-12-01', 'expires_at' => '2026-12-31']);

        $this->getJson('/api/reports/logbook')->assertOk()
            ->assertJsonPath('totals.entries', 1)
            ->assertJsonPath('rows.0.created_by_name', 'Maria Staff');
        $this->getJson('/api/reports/logbook?period=month&month=2026-12')->assertJsonPath('totals.entries', 2);
        $this->getJson('/api/reports/logbook?period=month&month=2026-12&barangay=Barangay%20II')
            ->assertJsonPath('totals.health_cards', 1)->assertJsonPath('totals.permits', 0)->assertJsonCount(2, 'barangays');
        $this->getJson('/api/reports/logbook?period=month&month=2026-11')->assertJsonPath('totals.entries', 0);
    }
}
