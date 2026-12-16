<?php

namespace Tests\Feature\Observability;

use App\Shared\Observability\LogContext;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\StreamHandler;
use Tests\TestCase;

class StructuredLoggingTest extends TestCase
{
    private string $logFile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->logFile = tempnam(sys_get_temp_dir(), 'sift-log-');

        config([
            // The channel rotates by date; a fixed stream keeps the file name these assertions read.
            'logging.channels.structured.handler' => StreamHandler::class,
            'logging.channels.structured.handler_with' => ['stream' => $this->logFile],
            'logging.channels.single.path' => $this->logFile,
            'logging.channels.testing_stack' => ['driver' => 'stack', 'channels' => ['structured']],
        ]);
    }

    protected function tearDown(): void
    {
        if (is_file($this->logFile)) {
            unlink($this->logFile);
        }

        parent::tearDown();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loggedRecords(): array
    {
        $lines = file($this->logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

        return array_map(fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR), $lines);
    }

    public function test_every_record_is_one_line_of_json_with_the_run_context(): void
    {
        $this->app->make(LogContext::class)->add([
            'correlation_id' => '3f2504e0-4f89-41d3-9a0c-0305e82c3301',
            'source_code' => 'fake_source',
            'source_policy_version' => 1,
            'adapter_version' => 'fake-1',
            'ingestion_run_id' => 'run-1',
            'job_id' => 'job-1',
            'queue' => 'poll',
            'attempt' => 1,
        ]);

        Log::channel('structured')->info("first\nsecond", ['status' => 200]);
        Log::channel('structured')->warning('another');

        $this->assertSame(2, substr_count((string) file_get_contents($this->logFile), "\n"), 'Each record must occupy exactly one line.');

        $records = $this->loggedRecords();

        $this->assertSame("first\nsecond", $records[0]['message']);
        $this->assertSame('3f2504e0-4f89-41d3-9a0c-0305e82c3301', $records[0]['context']['correlation_id']);
        $this->assertSame('fake_source', $records[0]['context']['source_code']);
        $this->assertSame(1, $records[0]['context']['source_policy_version']);
        $this->assertSame('fake-1', $records[0]['context']['adapter_version']);
        $this->assertSame('run-1', $records[0]['context']['ingestion_run_id']);
        $this->assertSame('job-1', $records[0]['context']['job_id']);
        $this->assertSame('poll', $records[0]['context']['queue']);
        $this->assertSame(1, $records[0]['context']['attempt']);
        $this->assertSame(200, $records[0]['context']['status']);
        $this->assertSame('WARNING', $records[1]['level_name']);
    }

    public function test_secrets_and_content_never_reach_the_structured_log(): void
    {
        Log::channel('structured')->error('Delivery failed for https://discord.com/api/webhooks/1/SECRETPART', [
            'authorization' => 'Bearer SECRETBEARER',
            'cookie' => 'session=SECRETCOOKIE',
            'api_key' => 'SECRETKEY',
            'description' => 'Full job description text that must not be logged',
            'body' => '<html>raw page</html>',
            'headers' => ['Authorization' => 'SECRETHEADER', 'Accept' => 'text/html'],
        ]);

        $raw = (string) file_get_contents($this->logFile);

        foreach (['SECRETPART', 'SECRETBEARER', 'SECRETCOOKIE', 'SECRETKEY', 'SECRETHEADER', 'Full job description', 'raw page'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $raw);
        }

        $this->assertStringContainsString('text/html', $raw);
    }

    public function test_the_stack_applies_the_same_hygiene_through_the_structured_channel(): void
    {
        $this->app->make(LogContext::class)->add(['correlation_id' => '3f2504e0-4f89-41d3-9a0c-0305e82c3301']);

        Log::channel('testing_stack')->info('via stack', ['token' => 'SECRETTOKEN']);

        $records = $this->loggedRecords();

        $this->assertSame('3f2504e0-4f89-41d3-9a0c-0305e82c3301', $records[0]['context']['correlation_id']);
        $this->assertSame('[redacted]', $records[0]['context']['token']);
    }

    public function test_the_single_file_channel_is_redacted_too(): void
    {
        Log::channel('single')->info('plain file', ['password' => 'SECRETPASSWORD']);

        $this->assertStringNotContainsString('SECRETPASSWORD', (string) file_get_contents($this->logFile));
    }
}
