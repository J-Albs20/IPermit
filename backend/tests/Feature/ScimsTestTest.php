<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ScimsTestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'scims.enabled' => true, 'scims.base_url' => 'https://scims.test/api', 'scims.auth_type' => 'bearer', 'scims.api_key' => 'SECRETKEY123',
            'scims.paths.juridicals' => '/juridical', 'scims.search_param' => 'search', 'scims.list_key' => 'data',
        ]);
        $this->actingAs(User::create(['name' => 'A', 'email' => 'a@x.ph', 'password' => 'secret123', 'role' => 'admin']));
    }

    public function test_only_the_administrator_can_run_the_test(): void
    {
        $this->actingAs(User::create(['name' => 'S', 'email' => 's@x.ph', 'password' => 'secret123', 'role' => 'staff']))
            ->getJson('/api/admin/scims/test?q=store')->assertForbidden();
    }

    public function test_a_working_connection_shows_what_was_found(): void
    {
        Http::fake(['scims.test/*' => Http::response(['data' => [['id' => 7, 'business_name' => 'Sample Store', 'owner_name' => 'Juan']]], 200)]);

        $this->getJson('/api/admin/scims/test?q=store')->assertOk()
            ->assertJsonPath('ok', true)->assertJsonPath('count', 1)->assertJsonPath('status', 200)
            ->assertJsonPath('config.key_set', true)->assertJsonPath('raw_keys.1', 'business_name');
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer SECRETKEY123') && str_contains($r->url(), 'scims.test/api/juridical'));
    }

    public function test_an_answer_with_no_records_explains_where_it_looked(): void
    {
        Http::fake(['scims.test/*' => Http::response(['result' => ['items' => [['id' => 1]]]], 200)]);

        $this->getJson('/api/admin/scims/test?q=store')->assertOk()
            ->assertJsonPath('ok', true)->assertJsonPath('count', 0)->assertJsonPath('answer_keys.0', 'result');
    }

    public function test_a_refused_request_shows_the_status_and_never_the_key(): void
    {
        Http::fake(['scims.test/*' => Http::response('Invalid token SECRETKEY123', 401)]);

        $res = $this->getJson('/api/admin/scims/test?q=store')->assertOk()
            ->assertJsonPath('ok', false)->assertJsonPath('stage', 'response')->assertJsonPath('status', 401);
        $this->assertStringNotContainsString('SECRETKEY123', $res->getContent());
    }

    public function test_a_connection_that_fails_is_reported(): void
    {
        Http::fake(['*' => fn () => throw new ConnectionException('cURL error 6: Could not resolve host: scims.test')]);

        $this->getJson('/api/admin/scims/test?q=store')->assertOk()
            ->assertJsonPath('ok', false)->assertJsonPath('stage', 'connection')
            ->assertJsonPath('error', fn ($e) => str_contains($e, 'Could not resolve host'));
    }

    public function test_switched_off_and_missing_search_are_reported(): void
    {
        config(['scims.enabled' => false]);
        $this->getJson('/api/admin/scims/test?q=store')->assertOk()->assertJsonPath('stage', 'settings');
        $this->getJson('/api/admin/scims/test')->assertUnprocessable();
    }
}
