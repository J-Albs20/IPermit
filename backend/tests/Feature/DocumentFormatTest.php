<?php

namespace Tests\Feature;

use App\Models\DocumentFormat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentFormatTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): static
    {
        return $this->actingAs(User::firstOrCreate(['email' => 'a@x.ph'], ['name' => 'A', 'password' => 'secret123', 'role' => 'admin']));
    }

    private function save(string $key, array $settings)
    {
        return $this->putJson("/api/admin/document-formats/{$key}", ['settings' => json_encode($settings)]);
    }

    public function test_only_the_administrator_can_change_a_format(): void
    {
        $staff = User::create(['name' => 'S', 'email' => 's@x.ph', 'password' => 'secret123', 'role' => 'staff']);
        $this->actingAs($staff)->putJson('/api/admin/document-formats/permit', ['settings' => '{}'])->assertForbidden();
        $this->actingAs($staff)->deleteJson('/api/admin/document-formats/permit')->assertForbidden();
    }

    public function test_the_changes_reach_everyone_through_meta(): void
    {
        $this->admin()->getJson('/api/meta')->assertOk()->assertJsonPath('document_formats', [])->assertJsonPath('office.name', 'City Health Office');

        $this->save('permit', ['title' => 'SANITARY PERMIT (2027)', 'show_payment' => false, 'banner' => ''])->assertOk()
            ->assertJsonPath('settings.title', 'SANITARY PERMIT (2027)');
        $this->save('office', ['name' => 'City Health Office of San Carlos'])->assertOk();

        $staff = User::create(['name' => 'S', 'email' => 's@x.ph', 'password' => 'secret123', 'role' => 'staff']);
        $this->actingAs($staff)->getJson('/api/meta')->assertOk()
            ->assertJsonPath('document_formats.permit.title', 'SANITARY PERMIT (2027)')
            ->assertJsonPath('document_formats.permit.show_payment', false)
            ->assertJsonPath('document_formats.permit.banner', '')          // cleared on purpose, not "back to default"
            ->assertJsonPath('office.name', 'City Health Office of San Carlos')
            ->assertJsonPath('office_defaults.name', 'City Health Office');
    }

    public function test_unknown_documents_and_fields_are_refused_or_ignored(): void
    {
        $this->admin()->putJson('/api/admin/document-formats/nonsense', ['settings' => '{}'])->assertNotFound();
        $this->putJson('/api/admin/document-formats/permit', ['settings' => 'not json'])->assertUnprocessable();

        $this->save('health_card_back', ['title' => 'NOTICE', 'script' => '<script>alert(1)</script>'])->assertOk()->assertJsonMissingPath('settings.script');
        $this->assertSame(['title' => 'NOTICE'], DocumentFormat::where('key', 'health_card_back')->first()->settings);
    }

    public function test_values_are_checked(): void
    {
        $this->admin();
        $this->save('health_card_back', ['rows' => 9])->assertUnprocessable()->assertJsonValidationErrors('rows');
        $this->save('permit', ['title' => str_repeat('x', 300)])->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->save('permit', ['show_payment' => 'maybe'])->assertUnprocessable()->assertJsonValidationErrors('show_payment');
    }

    public function test_a_format_can_be_reset_to_the_built_in_one(): void
    {
        $this->admin();
        $this->save('permit', ['title' => 'CHANGED'])->assertOk();
        $this->deleteJson('/api/admin/document-formats/permit')->assertOk();
        $this->getJson('/api/meta')->assertJsonPath('document_formats', []);
    }
}
