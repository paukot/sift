<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Contracts\FetchTaskRepository;
use App\Modules\Ingestion\Application\Contracts\IngestionRunRepository;
use App\Shared\Clock\Clock;
use Psr\Log\LoggerInterface;

/**
 * Stops every active fetch task of a disabled source at once so its open
 * fetching runs finish as cancelled instead of lingering until the idle timeout.
 */
final readonly class CancelSourcePendingWork
{
    public function __construct(
        private FetchTaskRepository $tasks,
        private IngestionRunRepository $runs,
        private FinalizeIngestionRun $finalize,
        private Clock $clock,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return int Number of runs finalised as a result.
     */
    public function __invoke(string $sourceId): int
    {
        $now = $this->clock->now()->toDateTimeImmutable();
        $runIds = $this->tasks->skipActiveOfSource($sourceId, FinalizeIngestionRun::STOP_CANCELLED, $now);
        $finalised = 0;

        foreach (array_unique($runIds) as $runId) {
            $this->runs->mergeMetrics($runId, ['stop_reason' => FinalizeIngestionRun::STOP_CANCELLED]);

            if (($this->finalize)($runId, true) !== null) {
                $finalised++;
            }
        }

        if ($runIds !== []) {
            $this->logger->info('ingestion.source.pending_work_cancelled', [
                'source_id' => $sourceId,
                'runs' => count(array_unique($runIds)),
                'finalised' => $finalised,
            ]);
        }

        return $finalised;
    }
}
