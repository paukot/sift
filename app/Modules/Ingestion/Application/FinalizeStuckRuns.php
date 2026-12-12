<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Contracts\FetchTaskRepository;
use App\Modules\Ingestion\Application\Contracts\IngestionRunRepository;
use App\Shared\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Contracts\Config\Repository;
use Psr\Log\LoggerInterface;

/**
 * The safety net behind FinalizeIngestionRun (docs/04, section 4.4). Every
 * run that finished discovery and waits for fetch tasks is tried again:
 *
 * - a run whose tasks are all final (the last job died before it could
 *   finalise) is finalised;
 * - a run with NO activity at all for `run_idle_timeout_hours` (default 72, so
 *   a weekend with a closed polling window is never mistaken for a stall) has
 *   its remaining open tasks skipped and is then finalised, normally as
 *   partial or failed.
 *
 * A run that is merely waiting for a polling window to open is left alone.
 */
final readonly class FinalizeStuckRuns
{
    public function __construct(
        private IngestionRunRepository $runs,
        private FetchTaskRepository $tasks,
        private FinalizeIngestionRun $finalize,
        private Repository $config,
        private Clock $clock,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return int Runs finalised.
     */
    public function __invoke(): int
    {
        $now = $this->clock->now()->toDateTimeImmutable();
        $idleAfter = max(1, $this->config->integer('sift.ingestion.fetch.run_idle_timeout_hours', 72));
        $this->tasks->releaseStaleRunning($now->modify('-'.max(1, $this->config->integer('sift.ingestion.fetch.worker_lost_minutes', 15)).' minutes'), $now);
        $finalised = 0;

        foreach ($this->runs->fetchingRuns() as $run) {
            $lastActivity = $this->tasks->lastActivityAt($run->id) ?? $run->startedAt ?? $run->createdAt;

            if ($lastActivity < $now->modify('-'.$idleAfter.' hours')) {
                $skipped = $this->tasks->skipActiveOfRun($run->id, 'run_idle_timeout', $now);
                $this->logger->warning('ingestion.run.idle_timeout', ['ingestion_run_id' => $run->id, 'skipped_tasks' => $skipped, 'idle_since' => $this->format($lastActivity)]);
            }

            if (($this->finalize)($run->id, true) !== null) {
                $finalised++;
            }
        }

        return $finalised;
    }

    private function format(DateTimeImmutable $at): string
    {
        return $at->format('Y-m-d\TH:i:s\Z');
    }
}
