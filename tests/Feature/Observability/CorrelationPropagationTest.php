<?php

namespace Tests\Feature\Observability;

use App\Shared\Observability\AssignCorrelationId;
use App\Shared\Observability\CorrelatedJob;
use App\Shared\Observability\CorrelationId;
use App\Shared\Observability\LogContext;
use App\Shared\Observability\RestoreCorrelationContext;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Support\Facades\Route;
use Tests\Support\StubQueueJob;
use Tests\TestCase;

class CorrelationPropagationTest extends TestCase
{
    private const INCOMING = '3f2504e0-4f89-41d3-9a0c-0305e82c3301';

    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_probe/correlation', fn (LogContext $context): string => (string) $context->correlationId()?->value);
    }

    public function test_a_valid_incoming_header_is_used_and_echoed(): void
    {
        $response = $this->withHeader(AssignCorrelationId::HEADER, strtoupper(self::INCOMING))->get('/_probe/correlation');

        $response->assertOk()->assertHeader(AssignCorrelationId::HEADER, self::INCOMING);
        $this->assertSame(self::INCOMING, $response->getContent());
    }

    public function test_a_missing_header_starts_a_new_id(): void
    {
        $response = $this->get('/_probe/correlation');

        $generated = $response->headers->get(AssignCorrelationId::HEADER);

        $this->assertNotNull(CorrelationId::tryFromString($generated));
        $this->assertSame($generated, $response->getContent());
    }

    public function test_an_invalid_header_is_replaced_and_never_reflected(): void
    {
        $response = $this->withHeader(AssignCorrelationId::HEADER, 'evil"}{"level":"critical')->get('/_probe/correlation');

        $generated = $response->headers->get(AssignCorrelationId::HEADER);

        $this->assertNotNull(CorrelationId::tryFromString($generated));
        $this->assertStringNotContainsString('evil', (string) $response->getContent());
    }

    public function test_the_context_does_not_outlive_the_request(): void
    {
        $this->withHeader(AssignCorrelationId::HEADER, self::INCOMING)->get('/_probe/correlation');

        $this->assertSame([], $this->app->make(LogContext::class)->all());
    }

    public function test_the_job_middleware_restores_the_dispatching_id_and_queue_fields(): void
    {
        $context = $this->app->make(LogContext::class);
        $context->add(['source_code' => 'outer']);
        $seen = [];

        $queueJob = new StubQueueJob($this->app, 'job-42', 'poll', 2);

        $job = new class(self::INCOMING, $queueJob) implements CorrelatedJob
        {
            public function __construct(private readonly string $id, public Job $job) {}

            public function correlationId(): CorrelationId
            {
                return CorrelationId::fromString($this->id);
            }
        };

        $this->app->make(RestoreCorrelationContext::class)->handle($job, function () use ($context, &$seen): string {
            $seen = $context->all();

            return 'done';
        });

        $this->assertSame(
            ['source_code' => 'outer', 'correlation_id' => self::INCOMING, 'job_id' => 'job-42', 'queue' => 'poll', 'attempt' => 2],
            $seen,
        );
        $this->assertSame(['source_code' => 'outer'], $context->all(), 'The outer context must be restored.');
    }

    public function test_the_job_middleware_restores_the_context_even_when_the_job_throws(): void
    {
        $context = $this->app->make(LogContext::class);

        try {
            $this->app->make(RestoreCorrelationContext::class)->handle(new \stdClass, function (): never {
                throw new \RuntimeException('boom');
            });
            $this->fail('The exception must propagate.');
        } catch (\RuntimeException) {
            $this->assertSame([], $context->all());
        }
    }
}
