<?php

namespace Tests\Unit\Observability;

use App\Shared\Observability\AddLogContext;
use App\Shared\Observability\LogContext;
use App\Shared\Observability\RedactSensitiveData;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class LogRedactionTest extends TestCase
{
    private TestHandler $handler;

    private Logger $logger;

    private LogContext $context;

    protected function setUp(): void
    {
        parent::setUp();

        $this->handler = new TestHandler;
        $this->context = new LogContext;
        $this->logger = new Logger('test', [$this->handler], [new AddLogContext($this->context), new RedactSensitiveData]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function sensitiveKeys(): array
    {
        return [
            'authorization' => ['authorization'],
            'Authorization header' => ['Authorization'],
            'cookie' => ['cookie'],
            'set-cookie' => ['Set-Cookie'],
            'token' => ['token'],
            'bot token' => ['bot_token'],
            'camel case token' => ['accessToken'],
            'webhook' => ['discord_webhook_url'],
            'api key' => ['api_key'],
            'x api key' => ['X-Api-Key'],
            'camel api key' => ['apiKey'],
            'password' => ['password'],
            'description' => ['description'],
            'body' => ['body'],
            'raw body' => ['raw_body'],
            'response body' => ['responseBody'],
            'prompt' => ['ai_prompt'],
        ];
    }

    #[DataProvider('sensitiveKeys')]
    public function test_values_under_sensitive_keys_are_redacted(string $key): void
    {
        $this->logger->info('event', [$key => 'super-secret-value', 'nested' => [$key => 'another-secret']]);

        $context = $this->handler->getRecords()[0]->context;

        $this->assertSame(RedactSensitiveData::REDACTED, $context[$key]);
        $this->assertSame(RedactSensitiveData::REDACTED, $context['nested'][$key]);
    }

    public function test_harmless_keys_survive(): void
    {
        $this->logger->info('event', ['source_code' => 'fake_source', 'tokens_used' => 120, 'status' => 200, 'host' => 'fake-source.test']);

        $this->assertSame(
            ['source_code' => 'fake_source', 'tokens_used' => 120, 'status' => 200, 'host' => 'fake-source.test'],
            $this->handler->getRecords()[0]->context,
        );
    }

    public function test_secrets_inside_strings_are_scrubbed(): void
    {
        $webhook = 'https://discord.com/api/webhooks/123456789/abcDEF_ghi-JKL';
        $this->logger->warning("Posting to {$webhook} failed", [
            'error' => "Bearer abc.def-123 rejected for {$webhook}",
            'url' => 'https://example.test/path?token=hunter2&page=2',
        ]);

        $record = $this->handler->getRecords()[0];
        $encoded = json_encode([$record->message, $record->context], JSON_THROW_ON_ERROR);

        $this->assertStringNotContainsString('abcDEF_ghi-JKL', $encoded);
        $this->assertStringNotContainsString('abc.def-123', $encoded);
        $this->assertStringNotContainsString('hunter2', $encoded);
        $this->assertStringContainsString('page=2', $record->context['url']);
    }

    public function test_exceptions_are_reduced_to_class_message_and_code(): void
    {
        $this->logger->error('failed', ['exception' => new RuntimeException('Bad call with password=hunter2', 7)]);

        $exception = $this->handler->getRecords()[0]->context['exception'];

        $this->assertSame(RuntimeException::class, $exception['class']);
        $this->assertSame('Bad call with password='.RedactSensitiveData::REDACTED, $exception['message']);
        $this->assertSame(7, $exception['code']);
    }

    public function test_the_log_context_is_added_and_call_site_fields_win(): void
    {
        $this->context->add([
            'correlation_id' => '3f2504e0-4f89-41d3-9a0c-0305e82c3301',
            'source_code' => 'fake_source',
            'source_policy_version' => 4,
            'adapter_version' => 'fake-1',
            'ingestion_run_id' => 'run-1',
            'job_id' => 'job-1',
            'queue' => 'poll',
            'attempt' => 1,
        ]);

        $this->logger->log(Level::Info, 'event', ['source_code' => 'overridden']);

        $context = $this->handler->getRecords()[0]->context;

        $this->assertSame('overridden', $context['source_code']);
        $this->assertSame('3f2504e0-4f89-41d3-9a0c-0305e82c3301', $context['correlation_id']);
        $this->assertSame(['adapter_version', 'attempt', 'correlation_id', 'ingestion_run_id', 'job_id', 'queue', 'source_code', 'source_policy_version'], $this->sorted(array_keys($context)));
    }

    /**
     * @param  list<int|string>  $values
     * @return list<int|string>
     */
    private function sorted(array $values): array
    {
        sort($values);

        return $values;
    }
}
