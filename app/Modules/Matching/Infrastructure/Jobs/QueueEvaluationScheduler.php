<?php

namespace App\Modules\Matching\Infrastructure\Jobs;

use App\Modules\Matching\Application\Contracts\EvaluationScheduler;
use App\Shared\Observability\LogContext;
use DateTimeImmutable;

final readonly class QueueEvaluationScheduler implements EvaluationScheduler
{
    public function __construct(private LogContext $context) {}

    public function evaluateSnapshots(array $snapshotIds, ?string $presetVersionId, DateTimeImmutable $evaluatedAt, bool $notify = true): void
    {
        if ($snapshotIds === []) {
            return;
        }

        EvaluateSnapshotsJob::dispatch(
            $snapshotIds,
            $presetVersionId,
            $evaluatedAt->format(DATE_ATOM),
            $this->context->ensureCorrelationId()->value,
            $notify,
        );
    }

    public function recalculatePresetVersion(string $presetVersionId, DateTimeImmutable $evaluatedAt): void
    {
        RecalculatePresetVersionJob::dispatch(
            $presetVersionId,
            $evaluatedAt->format(DATE_ATOM),
            $this->context->ensureCorrelationId()->value,
        );
    }
}
