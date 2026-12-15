<?php

namespace App\Modules\Matching\Infrastructure\Jobs;

use App\Modules\Matching\Application\RecalculatePresetVersion;
use App\Shared\Observability\CorrelatedJob;
use App\Shared\Observability\CorrelationId;
use App\Shared\Observability\RestoreCorrelationContext;
use App\Shared\Queue\QueueName;
use DateTimeImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Fans the recalculation of one preset version out into chunked
 * EvaluateSnapshotsJob jobs on the `match` queue. Unique per version and
 * evaluation time, so a duplicate request does not fan out twice; even if it
 * did, the chunk jobs would find every evaluation already stored.
 */
#[Timeout(60)]
#[Tries(3)]
#[UniqueFor(3600)]
final class RecalculatePresetVersionJob implements CorrelatedJob, ShouldBeUnique, ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(
        public readonly string $presetVersionId,
        public readonly string $evaluatedAt,
        public readonly string $correlationId,
    ) {
        $this->onQueue(QueueName::Match->value);
    }

    public function correlationId(): CorrelationId
    {
        return CorrelationId::fromString($this->correlationId);
    }

    public function uniqueId(): string
    {
        return $this->presetVersionId.'@'.$this->evaluatedAt;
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
        return ['match', 'recalculate', 'preset-version:'.$this->presetVersionId];
    }

    public function handle(RecalculatePresetVersion $recalculate): void
    {
        $recalculate($this->presetVersionId, new DateTimeImmutable($this->evaluatedAt));
    }
}
