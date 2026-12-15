<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Contracts\IngestionRunRepository;
use App\Modules\Ingestion\Application\Contracts\SeenListingRegistry;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Domain\RunCounts;
use App\Shared\Clock\Clock;
use InvalidArgumentException;

/**
 * Gives a run its final status and counters. A run that is already final is
 * left alone, so a late or repeated completion cannot rewrite history.
 */
final readonly class CompleteIngestionRun
{
    public function __construct(
        private IngestionRunRepository $runs,
        private SeenListingRegistry $seen,
        private Clock $clock,
    ) {}

    /**
     * @param  array<string, scalar|null>  $metrics
     * @return bool Whether this call finished the run.
     *
     * @throws InvalidArgumentException When the status is not final.
     */
    public function __invoke(string $runId, IngestionRunStatus $status, RunCounts $counts, array $metrics = []): bool
    {
        if (! $status->isTerminal()) {
            throw new InvalidArgumentException('A run can only be completed with a final status.');
        }

        $finished = $this->runs->finish($runId, $status, $counts, $metrics, $this->clock->now()->toDateTimeImmutable());

        if ($finished) {
            $this->seen->clear($runId);
        }

        return $finished;
    }
}
