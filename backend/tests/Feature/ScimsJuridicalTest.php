<?php

namespace Tests\Feature;

use App\Models\Establishment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ScimsJuridicalTest extends TestCase
{
    use RefreshDatabase;

    private function fakeScims(): void
    {
        config([
            'scims.enabled' => true, 'scims.base_url' => 'https://scims.test/api', 'scims.auth_type' => 'bearer',
            'scims.api_key' => 'k', 'scims.paths.juridicals' => '/juridical', 'scims.list_key' => 'data', 'scims.search_param' => 'filter[search]',
        ]);
        Http::fake(['scims.test/*' => Http::response(['data' => [[
            'id' => 'XGYNOP5693',
            'business_name' => 'Gaisano Capital',
            'etracs_id' => 'B1422024100312',
            'status' => 'Verified',
            'nature_of_business' => 'Grocery',
            'owner' => ['first_name' => 'Maria', 'last_name' => 'Gaisano'],
            'address' => ['street' => 'Rizal St.', 'barangay' => 'Barangay II', 'city' => 'San Carlos City', 'province' => 'Negros Occidental'],
            'employees' => [
                ['individual' => ['entity_no' => 'AAAHDF1203', 'first_name' => 'Josephine', 'middle_name' => 'Lopez', 'last_name' => 'Bubuli'], 'occupation' => 'Cashier', 'employment_status' => 'Fulltime', 'employment_type' => 'Current Work'],
                ['entity_no' => 'AAARDF2210', 'first_name' => 'Mariano', 'last_name' => 'Tuquero', 'position' => 'Stockman'],
            ],
        ]]])]);
    }

    public function test_juridical_search_returns_the_option_fields_and_employees(): void
    {
        $this->fakeScims();

        $res = $this->actingAs(User::create(['name' => 'S', 'email' => 's@x.ph', 'password' => 'secret123', 'role' => 'staff']))
            ->getJson('/api/scims/juridicals?q=gaisano')->assertOk()->assertJsonPath('enabled', true);

        $row = $res->json('results.0');
        $this->assertSame('Gaisano Capital', $row['business_name']);
        $this->assertSame('XGYNOP5693', $row['entity_no']);
        $this->assertSame('B1422024100312', $row['etracs_id']);
        $this->assertSame('Verified', $row['status']);
        $this->assertSame('Grocery', $row['nature_of_business']);
        $this->assertSame('Rizal St.', $row['street']);
        $this->assertSame('Barangay II', $row['barangay']);
        $this->assertSame('San Carlos City', $row['city']);
        $this->assertSame('Maria Gaisano', $row['owner_name']);

        $this->assertCount(2, $row['employees']);
        $this->assertSame(['entity_no' => 'AAAHDF1203', 'full_name' => 'Josephine L. Bubuli', 'occupation' => 'Cashier', 'employment_status' => 'Fulltime', 'employment_type' => 'Current Work'], $row['employees'][0]);
        $this->assertSame('Stockman', $row['employees'][1]['occupation']);
    }

    public function test_sync_pulls_employees_into_the_establishment(): void
    {
        $this->fakeScims();
        $est = Establishment::create(['entity_no' => 'XGYNOP5693', 'business_name' => 'Gaisano Capital', 'classification' => 'food']);

        $this->actingAs(User::create(['name' => 'S', 'email' => 's@x.ph', 'password' => 'secret123', 'role' => 'staff']))
            ->postJson("/api/establishments/{$est->id}/employees-sync")->assertOk()->assertJsonPath('count', 2);

        $this->assertSame(2, $est->employees()->count());
    }
}
