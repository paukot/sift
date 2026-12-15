<?php

namespace App\Modules\Matching\Application;

use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use App\Modules\Matching\Application\Contracts\EvaluationScheduler;
use DateTimeImmutable;

/**
 * Schedules the evaluation of every current snapshot against one preset
 * version, in chunks, when that version becomes active. New rows are added;
 * the evaluations of earlier versions stay as they were.
 */
final readonly class RecalculatePresetVersion
{
    public const CHUNK_SIZE = 100;

    public function __construct(
        private SnapshotFactsReader $snapshots,
        private EvaluationScheduler $scheduler,
    ) {}

    /**
     * @return int the number of snapshots scheduled
     */
    public function __invoke(string $presetVersionId, DateTimeImmutable $evaluatedAt): int
    {
        $scheduled = 0;

        foreach ($this->snapshots->currentSnapshotIdChunks(self::CHUNK_SIZE) as $chunk) {
            $this->scheduler->evaluateSnapshots($chunk, $presetVersionId, $evaluatedAt);
            $scheduled += count($chunk);
        }

        return $scheduled;
    }
}
