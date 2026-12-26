<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Personnel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['name' => 'Admin A', 'email' => 'a@x.ph', 'password' => 'secret123', 'role' => 'admin']);
        $this->staff = User::create(['name' => 'Maria Staff', 'email' => 's@x.ph', 'password' => 'secret123', 'role' => 'staff']);
        AuditLog::query()->delete();   // the setup itself is not the subject of these tests
    }

    private function personnel(): array
    {
        return [
            Personnel::create(['full_name' => 'Ray', 'position' => 'SI', 'role' => 'inspector', 'is_head' => true]),
            Personnel::create(['full_name' => 'Jabbel, M.D.', 'position' => 'CHO', 'role' => 'physician', 'is_head' => true]),
        ];
    }

    private function certificate(User $by): string
    {
        [$i, $p] = $this->personnel();
        $res = $this->actingAs($by)->postJson('/api/health-cards', [
            'entity_no' => 'IND1234', 'full_name' => 'Linda P. Tubada', 'occupation' => 'Vendor', 'age' => 41, 'sex' => 'Female', 'nationality' => 'Filipino',
            'street' => 'Rizal St.', 'barangay' => 'Barangay IV', 'city' => 'San Carlos City', 'province' => 'Negros Occidental',
            'inspector_id' => $i->id, 'physician_id' => $p->id,
        ])->assertCreated();

        return $res->json('card.id');
    }

    public function test_a_new_record_is_logged_with_who_made_it(): void
    {
        $id = $this->certificate($this->staff);

        $log = AuditLog::where('action', 'created')->where('subject_type', 'health_card')->firstOrFail();
        $this->assertSame($this->staff->id, $log->user_id);
        $this->assertSame('Maria Staff', $log->actor);
        $this->assertSame($id, $log->subject_id);
        $this->assertStringContainsStringIgnoringCase('Linda P. Tubada', $log->summary);
        $this->assertArrayNotHasKey('photo', $log->changes);   // big files are never copied into the log
    }

    public function test_a_change_is_logged_with_the_old_and_the_new_value(): void
    {
        $id = $this->certificate($this->staff);
        $card = $this->actingAs($this->staff)->getJson("/api/health-cards/{$id}")->json();
        $this->putJson("/api/health-cards/{$id}", [
            'entity_no' => 'IND1234', 'full_name' => 'Linda P. Tubada', 'occupation' => 'Fish vendor', 'age' => 41, 'sex' => 'Female', 'nationality' => 'Filipino',
            'street' => 'Rizal St.', 'barangay' => 'Barangay IV', 'city' => 'San Carlos City', 'province' => 'Negros Occidental',
            'inspector_id' => Personnel::where('role', 'inspector')->value('id'), 'physician_id' => Personnel::where('role', 'physician')->value('id'),
        ])->assertOk();

        $log = AuditLog::where('action', 'updated')->where('subject_type', 'health_card')->latest('id')->firstOrFail();
        // the app keeps names and occupations in capitals
        $this->assertSame(['from' => 'VENDOR', 'to' => 'FISH VENDOR'], $log->changes['occupation']);
    }

    public function test_a_deleted_record_keeps_its_data_in_the_log(): void
    {
        $id = $this->certificate($this->admin);
        $this->deleteJson("/api/health-cards/{$id}")->assertOk();

        $log = AuditLog::where('action', 'deleted')->where('subject_type', 'health_card')->firstOrFail();
        $this->assertSame($this->admin->id, $log->user_id);
        $this->assertSame('Linda P. Tubada', $log->changes['full_name']);
        $this->assertSame('VENDOR', $log->changes['occupation']);
    }

    public function test_passwords_are_never_written_to_the_log(): void
    {
        $this->actingAs($this->admin)->postJson('/api/admin/accounts', ['name' => 'New', 'email' => 'n@x.ph', 'role' => 'staff', 'password' => 'topsecret99'])->assertCreated();

        $log = AuditLog::where('action', 'created')->where('subject_type', 'account')->firstOrFail();
        $this->assertArrayNotHasKey('password', $log->changes);
        $this->assertStringNotContainsString('topsecret99', json_encode(AuditLog::all()->toArray()));
    }

    public function test_sign_ins_and_failed_sign_ins_are_logged(): void
    {
        $browser = $this->withHeader('Referer', 'http://localhost:5173');   // the website's own address, so the session is started
        $browser->postJson('/api/login', ['email' => 's@x.ph', 'password' => 'wrong-password'])->assertUnprocessable();
        $browser->postJson('/api/login', ['email' => 's@x.ph', 'password' => 'secret123'])->assertOk();

        $this->assertTrue(AuditLog::where('action', 'login_failed')->where('actor', 's@x.ph')->exists());
        $this->assertTrue(AuditLog::where('action', 'login')->where('user_id', $this->staff->id)->exists());
    }

    public function test_only_the_administrator_reads_the_log_and_can_filter_it(): void
    {
        $this->certificate($this->staff);

        $this->actingAs($this->staff)->getJson('/api/admin/audit')->assertForbidden();

        $this->actingAs($this->admin)->getJson('/api/admin/audit?type=health_card&action=created')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.actor', 'Maria Staff');
        $this->getJson('/api/admin/audit?q=tubada')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/admin/audit?action=nonsense')->assertUnprocessable();
    }
}
