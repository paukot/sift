<?php

namespace Tests\Feature\Operations;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Uses the real PostgreSQL client tools against the test database.
 */
final class BackupTest extends TestCase
{
    use RefreshDatabase;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/sift-backup-test-'.bin2hex(random_bytes(4));
        config(['sift.backup.path' => $this->directory, 'sift.backup.key' => base64_encode(random_bytes(32))]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    public function test_a_backup_is_encrypted_restorable_and_old_ones_expire(): void
    {
        File::ensureDirectoryExists($this->directory);
        $old = $this->directory.'/sift-20200101-000000-aaaa.dump.enc';
        File::put($old, 'old');
        touch($old, strtotime('2020-01-01'));

        $this->assertSame(0, Artisan::call('backup:create'), Artisan::output());

        $files = File::glob($this->directory.'/sift-*.dump.enc');
        $this->assertCount(1, $files);
        $this->assertStringStartsNotWith('PGDMP', File::get($files[0]));
        $status = Artisan::call('backup:verify');
        $output = Artisan::output();
        $this->assertSame(0, $status, $output);
        $this->assertStringContainsString('Restored', $output);
        $this->assertSame(['backup', 'restore'], DB::table('retention_runs')->orderBy('id')->pluck('kind')->all());
    }

    public function test_a_wrong_key_or_a_truncated_file_is_refused(): void
    {
        Artisan::call('backup:create');
        $file = File::glob($this->directory.'/sift-*.dump.enc')[0];

        config(['sift.backup.key' => base64_encode(random_bytes(32))]);
        $this->assertSame(1, Artisan::call('backup:verify'));
        $this->assertStringContainsString('wrong key or damaged', Artisan::output());

        File::put($file, substr(File::get($file), 0, 40));
        $this->assertSame(1, Artisan::call('backup:verify'));
    }

    public function test_nothing_is_written_without_a_key(): void
    {
        config(['sift.backup.key' => '']);

        $this->assertSame(1, Artisan::call('backup:create'));
        $this->assertDirectoryDoesNotExist($this->directory);
    }

    public function test_preflight_refuses_a_backup_key_that_cannot_encrypt(): void
    {
        config(['sift.backup.key' => 'password']);

        Artisan::call('ops:preflight');

        $this->assertStringContainsString('SIFT_BACKUP_KEY to 32 bytes of base64', Artisan::output());
    }

    public function test_preflight_refuses_a_development_configuration(): void
    {
        $this->assertSame(1, Artisan::call('ops:preflight'));
        $this->assertStringContainsString('APP_ENV=production', Artisan::output());

        config([
            'app.env' => 'production', 'app.debug' => false, 'app.url' => 'https://laptop.example.ts.net',
            'sift.admin.password' => 'a-long-passphrase', 'session.secure' => true, 'session.http_only' => true,
            'session.same_site' => 'lax', 'queue.default' => 'redis',
        ]);

        $this->assertSame(0, Artisan::call('ops:preflight'), Artisan::output());
    }
}
