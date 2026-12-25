<?php

namespace App\Modules\Matching\Infrastructure\Jobs;

use App\Modules\Matching\Application\EvaluateSnapshots;
use App\Shared\Observability\CorrelatedJob;
use App\Shared\Observability\CorrelationId;
use App\Shared\Observability\RestoreCorrelationContext;
use App\Shared\Queue\QueueName;
use DateTimeImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Evaluates a list of snapshots on the `match` queue. It is a thin shell around
 * EvaluateSnapshots: the payload holds ids, an optional preset version id, the
 * evaluation time and the correlation ID, never content.
 *
 * It is idempotent by construction rather than by a queue lock: the evaluation
 * time is fixed when the work is requested, so a duplicate delivery or a retry
 * after a partial run computes the same input hashes and writes only what is
 * still missing. It is dispatched after the surrounding transaction commits.
 */
#[Timeout(60)]
#[Tries(3)]
#[Backoff(10, 60, 180)]
final class EvaluateSnapshotsJob implements CorrelatedJob, ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /**
     * Whether a resulting match may alert the user. Declared with a default, so
     * a job queued before this property existed still runs.
     */
    public bool $notify = true;

    /**
     * @param  list<string>  $snapshotIds
     */
    public function __construct(
        public readonly array $snapshotIds,
        public readonly ?string $presetVersionId,
        public readonly string $evaluatedAt,
        public readonly string $correlationId,
        bool $notify = true,
    ) {
        $this->notify = $notify;
        $this->onQueue(QueueName::Match->value);
    }

    public function correlationId(): CorrelationId
    {
        return CorrelationId::fromString($this->correlationId);
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [app(RestoreCorrelationContext::class)];
    }

    /**
     * @return list<string>
     */
    public function tags(): array
    {
        return ['match', 'snapshots:'.count($this->snapshotIds), ...($this->presetVersionId === null ? [] : ['preset-version:'.$this->presetVersionId])];
    }

    public function handle(EvaluateSnapshots $evaluate): void
    {
        $evaluate($this->snapshotIds, $this->presetVersionId, new DateTimeImmutable($this->evaluatedAt), $this->notify);
    }
}
