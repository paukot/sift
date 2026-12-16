<?php

namespace App\Modules\Ingestion\Infrastructure\Jobs;

use App\Modules\Ingestion\Application\Data\FetchRequest;
use App\Modules\Ingestion\Application\FetchListingDetail;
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
 * Reads the detail page of one listing on the `fetch` queue (docs/04, section
 * 4.3). It is a thin shell around FetchListingDetail:
 *
 * - the payload holds three strings, the task id, the run id and the
 *   correlation ID, never a URL, a body or a secret; the task and the policy
 *   are read from PostgreSQL when the job runs, so a kill switch or a new
 *   policy version applies to jobs already queued;
 * - it is unique per task and never overlaps itself; the task claim is an
 *   atomic conditional update, so a duplicate delivery does nothing;
 * - it is dispatched after the surrounding transaction commits, with a delay
 *   that spaces the source's jobs apart.
 *
 * HOW WAITING WORKS. Business failures are counted on the TASK (attempts),
 * not on the queue. A deferral (closed polling window, rate limit, a busy
 * concurrency slot) and a retry both RELEASE the job with a delay. Releases
 * raise the queue's attempt counter, so the job has no attempt cap at all and
 * is bounded by `retryUntil()` instead: three days, enough to sit out a
 * weekend with a closed window, after which the queue fails the job and
 * `failed()` fails the task. Waiting therefore never burns a business attempt
 * and never fails a run.
 *
 * An exception that escapes FetchListingDetail (a database outage, a bug
 * before the claim) is not a business failure. The worker retries it after a
 * jittered `backoff()`, never at once, and `MaxExceptions` fails the job after
 * a few of them, so a lasting fault cannot spin the fetch worker for days.
 */
#[MaxExceptions(self::MAX_EXCEPTIONS)]
#[Timeout(60)]
#[UniqueFor(259200)]
final class FetchListing implements CorrelatedJob, ShouldBeUnique, ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** How long a job may keep waiting, in seconds. */
    public const MAX_WAIT_SECONDS = 259200;

    /** Escaped exceptions a job may raise before it fails. */
    public const MAX_EXCEPTIONS = 5;

    /** @var list<int> Base delays in seconds after an escaped exception; each gets up to 25 percent jitter added. */
    private const BACKOFF_SECONDS = [30, 120, 300];

    public function __construct(
        public readonly string $taskId,
        public readonly string $runId,
        public readonly string $correlationId,
    ) {
        $this->onQueue(QueueName::Fetch->value);
    }

    public function correlationId(): CorrelationId
    {
        return CorrelationId::fromString($this->correlationId);
    }

    public function uniqueId(): string
    {
        return $this->taskId;
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addSeconds(self::MAX_WAIT_SECONDS);
    }

    /**
     * Delays after an exception that escaped the job; the last one repeats.
     * Releases for deferrals and retries pass their own delay.
     *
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
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            app(RestoreCorrelationContext::class),
            (new WithoutOverlapping('fetch:'.$this->taskId))->dontRelease()->expireAfter(120),
        ];
    }

    /**
     * @return list<string>
     */
    public function tags(): array
    {
        return ['fetch', 'run:'.$this->runId, 'task:'.$this->taskId];
    }

    public function handle(FetchListingDetail $fetch): void
    {
        $result = $fetch($this->request());

        if ($result->release) {
            $this->release($result->releaseAfterSeconds);
        }
    }

    public function failed(Throwable $exception): void
    {
        $context = app(LogContext::class);
        $previous = $context->snapshot();

        try {
            $context->useCorrelationId($this->correlationId());
            $context->add([LogContext::FETCH_TASK_ID => $this->taskId, LogContext::INGESTION_RUN_ID => $this->runId, LogContext::QUEUE => QueueName::Fetch->value]);

            app(FetchListingDetail::class)->failed($this->request(), $exception);
        } finally {
            $context->restore($previous);
        }
    }

    private function request(): FetchRequest
    {
        return new FetchRequest($this->taskId, $this->runId, $this->correlationId);
    }
}
