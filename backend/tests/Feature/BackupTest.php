<?php

namespace Tests\Feature;

use App\Models\Personnel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BackupTest extends TestCase
{
    use RefreshDatabase;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = sys_get_temp_dir().'/ipermit-test-'.uniqid().'.jsonl.gz';
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    public function test_a_backup_can_be_restored_into_an_empty_database(): void
    {
        $p = Personnel::create(['full_name' => 'Ray Ñandú', 'position' => 'SI', 'role' => 'inspector']);
        $u = User::create(['name' => 'Admin', 'email' => 'a@x.ph', 'password' => 'secret123', 'role' => 'admin']);
        $hash = $u->password;

        $this->artisan('backup:export', ['path' => $this->file])->assertSuccessful();
        $this->assertFileExists($this->file);

        // an empty database: the audit log also holds rows by now, because creating the records above was logged
        foreach (['users', 'personnel', 'audit_logs'] as $table) {
            DB::table($table)->delete();
        }
        $this->assertSame(0, User::count());

        $this->artisan('backup:restore', ['file' => $this->file])->assertSuccessful();

        $this->assertSame(1, User::count());
        $this->assertSame($hash, User::first()->password);                  // the login still works
        $this->assertSame('Ray Ñandú', Personnel::find($p->id)->full_name);  // accents survive
    }

    public function test_restoring_never_overwrites_by_accident(): void
    {
        User::create(['name' => 'Admin', 'email' => 'a@x.ph', 'password' => 'secret123', 'role' => 'admin']);
        $this->artisan('backup:export', ['path' => $this->file])->assertSuccessful();

        User::create(['name' => 'Later', 'email' => 'l@x.ph', 'password' => 'secret123', 'role' => 'staff']);

        $this->artisan('backup:restore', ['file' => $this->file])->assertFailed();   // tables have rows
        $this->assertSame(2, User::count());

        $this->artisan('backup:restore', ['file' => $this->file, '--force' => true])->assertSuccessful();
        $this->assertSame(1, User::count());                                         // back to the backup
    }

    public function test_the_backup_leaves_out_sessions_and_tokens(): void
    {
        $this->artisan('backup:export', ['path' => $this->file])->assertSuccessful();
        $text = gzdecode(file_get_contents($this->file));
        $this->assertStringNotContainsString('"t":"sessions"', $text);
        $this->assertStringNotContainsString('"t":"personal_access_tokens"', $text);
    }

    public function test_a_missing_file_is_reported(): void
    {
        $this->artisan('backup:restore', ['file' => '/nonexistent/file.gz'])->assertFailed();
    }
}
