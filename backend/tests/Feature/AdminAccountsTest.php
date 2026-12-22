<?php

namespace Tests\Feature;

use App\Models\Personnel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccountsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['name' => 'A', 'email' => 'a@x.ph', 'password' => 'secret123', 'role' => 'admin']);
    }

    private function asAdmin(): static
    {
        return $this->actingAs($this->admin);
    }

    public function test_only_an_administrator_can_manage_accounts(): void
    {
        $staff = User::create(['name' => 'S', 'email' => 's@x.ph', 'password' => 'secret123', 'role' => 'staff']);

        $this->actingAs($staff)->getJson('/api/admin/accounts')->assertForbidden();
        $this->actingAs($staff)->getJson('/api/admin/overview')->assertForbidden();
        $this->asAdmin()->getJson('/api/admin/accounts')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_an_account_can_be_created_changed_and_deleted(): void
    {
        $res = $this->asAdmin()->postJson('/api/admin/accounts', ['name' => 'Maria', 'email' => 'maria@x.ph', 'role' => 'staff', 'password' => 'newsecret1'])->assertCreated();
        $id = $res->json('id');
        $this->assertTrue(\Hash::check('newsecret1', User::find($id)->password));

        // a blank password keeps the old one
        $this->putJson("/api/admin/accounts/{$id}", ['name' => 'Maria L.', 'email' => 'maria@x.ph', 'role' => 'staff'])->assertOk()->assertJsonPath('name', 'Maria L.');
        $this->assertTrue(\Hash::check('newsecret1', User::find($id)->password));

        $this->postJson('/api/admin/accounts', ['name' => 'Dup', 'email' => 'maria@x.ph', 'role' => 'staff', 'password' => 'newsecret1'])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/admin/accounts', ['name' => 'Short', 'email' => 'short@x.ph', 'role' => 'staff', 'password' => 'abc'])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->deleteJson("/api/admin/accounts/{$id}")->assertOk();
        $this->assertNull(User::find($id));
    }

    public function test_an_inspector_account_must_be_linked_to_an_inspector(): void
    {
        $p = Personnel::create(['full_name' => 'Ray', 'position' => 'SI', 'role' => 'inspector']);

        $this->asAdmin()->postJson('/api/admin/accounts', ['name' => 'Ray', 'email' => 'ray@x.ph', 'role' => 'inspector', 'password' => 'secret123'])
            ->assertUnprocessable()->assertJsonValidationErrors('personnel_id');
        $this->postJson('/api/admin/accounts', ['name' => 'Ray', 'email' => 'ray@x.ph', 'role' => 'inspector', 'password' => 'secret123', 'personnel_id' => $p->id])
            ->assertCreated()->assertJsonPath('personnel.full_name', 'Ray');
    }

    public function test_the_last_administrator_and_your_own_account_are_protected(): void
    {
        $this->asAdmin()->putJson("/api/admin/accounts/{$this->admin->id}", ['name' => 'A', 'email' => 'a@x.ph', 'role' => 'staff'])->assertUnprocessable();
        $this->putJson("/api/admin/accounts/{$this->admin->id}", ['name' => 'A', 'email' => 'a@x.ph', 'role' => 'admin', 'is_active' => false])->assertUnprocessable();
        $this->deleteJson("/api/admin/accounts/{$this->admin->id}")->assertUnprocessable();
        $this->assertTrue($this->admin->fresh()->is_active);

        // with a second administrator the first can be disabled by that one
        $second = User::create(['name' => 'B', 'email' => 'b@x.ph', 'password' => 'secret123', 'role' => 'admin']);
        $this->actingAs($second)->putJson("/api/admin/accounts/{$this->admin->id}", ['name' => 'A', 'email' => 'a@x.ph', 'role' => 'admin', 'is_active' => false])->assertOk();
        $this->assertFalse($this->admin->fresh()->is_active);
    }

    public function test_a_disabled_account_cannot_sign_in_or_use_the_app(): void
    {
        $staff = User::create(['name' => 'S', 'email' => 's@x.ph', 'password' => 'secret123', 'role' => 'staff', 'is_active' => false]);

        $this->postJson('/api/login', ['email' => 's@x.ph', 'password' => 'secret123'])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->actingAs($staff)->getJson('/api/me')->assertForbidden();

        $p = Personnel::create(['full_name' => 'Ray', 'position' => 'SI', 'role' => 'inspector']);
        User::create(['name' => 'Ray', 'email' => 'ray@x.ph', 'password' => 'secret123', 'role' => 'inspector', 'personnel_id' => $p->id, 'is_active' => false]);
        $this->postJson('/api/mobile/login', ['email' => 'ray@x.ph', 'password' => 'secret123', 'device_name' => 'phone'])->assertForbidden();
    }

    public function test_the_overview_counts_accounts_personnel_and_documents(): void
    {
        Personnel::create(['full_name' => 'Ray', 'position' => 'SI', 'role' => 'inspector']);
        $this->asAdmin()->getJson('/api/admin/overview')->assertOk()
            ->assertJsonPath('accounts.total', 1)
            ->assertJsonPath('accounts.by_role.admin', 1)
            ->assertJsonPath('personnel.inspectors', 1)
            ->assertJsonPath('personnel.inspectors_without_account', 1)
            ->assertJsonPath('documents.permits.total', 0);
    }
}
