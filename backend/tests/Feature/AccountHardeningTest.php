<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create(['name' => 'A', 'email' => 'a@x.ph', 'password' => 'secret123', 'role' => 'admin']);
    }

    public function test_an_account_made_by_the_administrator_must_choose_its_own_password(): void
    {
        $this->actingAs($this->admin())->postJson('/api/admin/accounts', ['name' => 'New', 'email' => 'n@x.ph', 'role' => 'staff', 'password' => 'temporary1'])
            ->assertCreated();
        $this->assertTrue(User::where('email', 'n@x.ph')->first()->must_change_password);

        // inspectors use the mobile app, which has no such screen
        $this->postJson('/api/admin/accounts', ['name' => 'Ins', 'email' => 'i@x.ph', 'role' => 'inspector', 'password' => 'temporary1', 'personnel_id' => \App\Models\Personnel::create(['full_name' => 'Ray', 'position' => 'SI', 'role' => 'inspector'])->id])
            ->assertCreated();
        $this->assertFalse(User::where('email', 'i@x.ph')->first()->must_change_password);
    }

    public function test_until_the_password_is_changed_only_three_requests_work(): void
    {
        $u = User::create(['name' => 'N', 'email' => 'n@x.ph', 'password' => 'temporary1', 'role' => 'staff', 'must_change_password' => true]);

        $this->actingAs($u)->getJson('/api/me')->assertOk()->assertJsonPath('user.must_change_password', true);
        $this->getJson('/api/meta')->assertForbidden()->assertJsonPath('code', 'password_change_required');
        $this->getJson('/api/health-cards')->assertForbidden();

        $this->putJson('/api/account/password', ['current_password' => 'temporary1', 'password' => 'temporary1', 'password_confirmation' => 'temporary1'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');   // must differ
        $this->putJson('/api/account/password', ['current_password' => 'temporary1', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertUnprocessable();
        $this->putJson('/api/account/password', ['current_password' => 'wrong-one', 'password' => 'a-new-pass-123', 'password_confirmation' => 'a-new-pass-123'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->putJson('/api/account/password', ['current_password' => 'temporary1', 'password' => 'a-new-pass-123', 'password_confirmation' => 'a-new-pass-123'])
            ->assertOk()->assertJsonPath('user.must_change_password', false);
        $this->getJson('/api/meta')->assertOk();
        $this->assertTrue(\Hash::check('a-new-pass-123', $u->fresh()->password));
    }

    public function test_a_password_reset_by_the_administrator_is_temporary_again(): void
    {
        $admin = $this->admin();
        $staff = User::create(['name' => 'S', 'email' => 's@x.ph', 'password' => 'secret123', 'role' => 'staff']);

        $this->actingAs($admin)->putJson("/api/admin/accounts/{$staff->id}", ['name' => 'S', 'email' => 's@x.ph', 'role' => 'staff', 'password' => 'reset-pass-1'])->assertOk();
        $this->assertTrue($staff->fresh()->must_change_password);

        // the administrator changing their own password here is not forced to change it again
        $this->putJson("/api/admin/accounts/{$admin->id}", ['name' => 'A', 'email' => 'a@x.ph', 'role' => 'admin', 'password' => 'my-own-pass-1'])->assertOk();
        $this->assertFalse($admin->fresh()->must_change_password);
    }

    public function test_the_first_administrator_is_created_from_the_settings_once(): void
    {
        config(['sanitary.bootstrap_admin' => ['name' => 'CHO Admin', 'email' => 'admin@cho.gov.ph', 'password' => 'start-pass-123']]);

        $this->artisan('admin:ensure')->assertSuccessful();
        $u = User::where('email', 'admin@cho.gov.ph')->firstOrFail();
        $this->assertSame('admin', $u->role);
        $this->assertTrue($u->must_change_password);

        // a second start does not touch an account that changed its password
        $u->forceFill(['password' => 'chosen-by-owner-1', 'must_change_password' => false])->save();
        $this->artisan('admin:ensure')->assertSuccessful();
        $this->assertTrue(\Hash::check('chosen-by-owner-1', $u->fresh()->password));
        $this->assertFalse($u->fresh()->must_change_password);

        config(['sanitary.bootstrap_admin' => ['name' => 'x', 'email' => null, 'password' => null]]);
        $this->artisan('admin:ensure')->assertSuccessful();
    }
}
