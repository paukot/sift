<?php

namespace Tests\Unit\Observability;

use App\Shared\Observability\CorrelationId;
use App\Shared\Observability\LogContext;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CorrelationIdTest extends TestCase
{
    public function test_a_generated_id_is_a_unique_uuid(): void
    {
        $first = CorrelationId::generate();
        $second = CorrelationId::generate();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $first->value);
        $this->assertFalse($first->equals($second));
    }

    public function test_a_valid_uuid_is_normalized_to_lowercase(): void
    {
        $id = CorrelationId::fromString(' 3F2504E0-4F89-41D3-9A0C-0305E82C3301 ');

        $this->assertSame('3f2504e0-4f89-41d3-9a0c-0305e82c3301', $id->value);
    }

    /**
     * @return array<string, array{0: string|null}>
     */
    public static function invalidValues(): array
    {
        return [
            'null' => [null],
            'empty' => [''],
            'free text' => ['hello world'],
            'log injection' => ["3f2504e0-4f89-41d3-9a0c-0305e82c3301\n{\"level\":\"critical\"}"],
            'too short' => ['3f2504e0-4f89-41d3-9a0c'],
        ];
    }

    #[DataProvider('invalidValues')]
    public function test_an_invalid_value_is_rejected(?string $value): void
    {
        $this->assertNull(CorrelationId::tryFromString($value));

        if ($value !== null) {
            $this->expectException(InvalidArgumentException::class);
            CorrelationId::fromString($value);
        }
    }

    public function test_the_log_context_starts_one_id_and_keeps_it(): void
    {
        $context = new LogContext;

        $this->assertNull($context->correlationId());

        $started = $context->ensureCorrelationId();

        $this->assertTrue($started->equals($context->ensureCorrelationId()));
        $this->assertSame(['correlation_id' => $started->value], $context->all());
    }

    public function test_the_log_context_only_accepts_known_keys_and_drops_nulls(): void
    {
        $context = new LogContext;
        $context->add(['source_code' => 'fake_source', 'attempt' => 2]);
        $context->add(['source_code' => null]);

        $this->assertSame(['attempt' => 2], $context->all());

        $this->expectException(InvalidArgumentException::class);
        $context->add(['description' => 'free text']);
    }

    public function test_a_snapshot_restores_the_previous_context(): void
    {
        $context = new LogContext;
        $context->add(['source_code' => 'fake_source']);
        $snapshot = $context->snapshot();

        $context->add(['source_code' => 'other', 'attempt' => 3]);
        $context->restore($snapshot);

        $this->assertSame(['source_code' => 'fake_source'], $context->all());
    }
}
