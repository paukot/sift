<?php

namespace App\Modules\Ingestion\Infrastructure\Jobs;

use App\Modules\Ingestion\Application\Data\PollRequest;
use App\Modules\Ingestion\Application\FailIngestionRun;
use App\Modules\Ingestion\Application\RunSourcePoll;
use App\Modules\Ingestion\Domain\RunSlot;
use App\Shared\Observability\CorrelatedJob;
use App\Shared\Observability\CorrelationId;
use App\Shared\Observability\LogContext;
use App\Shared\Observability\RestoreCorrelationContext;
use App\Shared\Queue\QueueName;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\MaxExceptions;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

/**
 * Polls one source on the `poll` queue (docs/04, section 4.1). It is a thin
 * shell around RunSourcePoll:
 *
 * - the payload holds three strings, the source code, the run slot and the
 *   correlation ID, never a body or a secret;
 * - it is unique per source while queued or running and never overlaps itself
 *   (a duplicate delivery is dropped), and the run idempotency key makes a
 *   redelivery after completion a no-op;
 * - the source and its policy are read from PostgreSQL when it runs, so a
 *   kill switch or a new policy version applies to jobs already queued;
 * - it is dispatched after the surrounding transaction commits, retries
 *   retryable failures with jittered backoff and fails the run afterwards;
 * - a retry of the same run resumes at the stored discovery cursor (see
 *   DiscoverSource), so the job's 60 second timeout only has to cover one
 *   page of work, not the whole discovery.
 *
 * HOW WAITING WORKS. Every real board allows only a few requests a minute,
 * fewer than a full discovery needs. When our own policy gate has no budget
 * left, RunSourcePoll defers the run and the job releases itself until the
 * budget frees. Releases raise the queue's attempt counter, so the job has no
 * queue attempt cap: RunSourcePoll counts business attempts itself (TRIES,
 * leaving out the throttle deferrals), `retryUntil()` bounds the whole wait
 * below the unique lock, and `MaxExceptions` ends a job that keeps throwing.
 */
#[MaxExceptions(self::TRIES)]
#[Timeout(60)]
#[UniqueFor(1800)]
final class PollSource implements CorrelatedJob, ShouldBeUnique, ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Business attempts of one run; throttle deferrals are not counted. */
    public const TRIES = 3;

    /** How long one run may keep waiting in the queue, in seconds; below the unique lock of 1800. */
    public const MAX_WAIT_SECONDS = 1500;

    /** @var list<int> Base delays in seconds; each gets up to 25 percent jitter added. */
    private const BACKOFF_SECONDS = [30, 120, 300];

    public function __construct(
        public readonly string $sourceCode,
        public readonly string $slot,
        public readonly string $correlationId,
    ) {
        $this->onQueue(QueueName::Poll->value);
    }

    public function correlationId(): CorrelationId
    {
        return CorrelationId::fromString($this->correlationId);
    }

    public function uniqueId(): string
    {
        return $this->sourceCode;
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addSeconds(self::MAX_WAIT_SECONDS);
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            app(RestoreCorrelationContext::class),
            (new WithoutOverlapping('poll:'.$this->sourceCode))->dontRelease()->expireAfter(120),
        ];
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return array_map(
            static fn (int $base): int => $base + random_int(0, intdiv($base, 4)),
            self::BACKOFF_SECONDS,
        );
    }

    /**
     * @return list<string>
     */
    public function tags(): array
    {
        return ['poll', 'source:'.$this->sourceCode];
    }

    public function handle(RunSourcePoll $poll): void
    {
        $outcome = $poll($this->request(), $this->attempts(), self::TRIES);

        if ($outcome->retry) {
            $this->release($outcome->retryAfterSeconds ?? $this->backoff()[min(max($outcome->attempt, 1), self::TRIES) - 1]);
        }
    }

    public function failed(Throwable $exception): void
    {
        $context = app(LogContext::class);
        $previous = $context->snapshot();

        try {
            $context->useCorrelationId($this->correlationId());
            $context->add([LogContext::SOURCE_CODE => $this->sourceCode, LogContext::QUEUE => QueueName::Poll->value]);

            app(FailIngestionRun::class)($this->request(), $exception);
        } finally {
            $context->restore($previous);
        }
    }

    private function request(): PollRequest
    {
        return new PollRequest($this->sourceCode, RunSlot::fromValue($this->slot), $this->correlationId());
    }
}
