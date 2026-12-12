<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Contracts\FetchDispatcher;
use App\Modules\Ingestion\Application\Contracts\FetchTaskRepository;
use App\Modules\Ingestion\Application\Data\FetchRequest;
use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PolicyGate;
use App\Shared\Clock\Clock;
use App\Shared\Observability\CorrelationId;
use Illuminate\Contracts\Config\Repository;
use Psr\Log\LoggerInterface;

/**
 * Queues fetch jobs again for activated tasks that lost theirs (docs/04,
 * section 4.3): a worker restart, a flushed queue, a unique lock that expired,
 * or a discovery that threw after activating tasks. It never decides WHAT to
 * fetch, only re-delivers what a run already activated.
 *
 * - Tasks stuck in `running` for longer than `worker_lost_minutes` belong to a
 *   lost worker and go back to pending (or fail when their attempts are used).
 * - Per source whose polling window is OPEN, pending tasks that are due and
 *   have not been queued for `redispatch_minutes` get a new job, spaced
 *   60 / requests-per-minute seconds apart, at most `redispatch_batch` per
 *   call. A source whose window is closed (or that is disabled or unapproved)
 *   is skipped: nothing is queued, so nothing is requested outside the window.
 * - A job that is still queued or waiting holds the task's unique lock, so a
 *   second job for it is dropped by the queue; the claim is atomic anyway.
 */
final readonly class DispatchPendingFetches
{
    public function __construct(
        private FetchTaskRepository $tasks,
        private FetchDispatcher $dispatcher,
        private SourceRepository $sources,
        private GetEffectivePolicy $effectivePolicy,
        private PolicyGate $gate,
        private Repository $config,
        private Clock $clock,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return int Jobs queued.
     */
    public function __invoke(CorrelationId $correlationId): int
    {
        $now = $this->clock->now()->toDateTimeImmutable();
        $lost = $this->tasks->releaseStaleRunning(
            $now->modify('-'.max(1, $this->config->integer('sift.ingestion.fetch.worker_lost_minutes', 15)).' minutes'),
            $now,
        );
        $redispatchBefore = $now->modify('-'.max(1, $this->config->integer('sift.ingestion.fetch.redispatch_minutes', 15)).' minutes');
        $batch = max(1, $this->config->integer('sift.ingestion.fetch.redispatch_batch', 50));
        $queued = 0;

        foreach ($this->tasks->sourceIdsWithActiveTasks() as $sourceId) {
            $identity = $this->sources->identityById($sourceId);
            $policy = $identity === null ? null : ($this->effectivePolicy)($identity->code);

            if ($identity === null || $policy === null || $this->gate->evaluateSource($policy)->isDenied()) {
                continue;
            }

            $spacing = (int) ceil(60 / max(1, $policy->terms->requestsPerMinute));
            $due = $this->tasks->dispatchable($sourceId, $now, $redispatchBefore, $batch);

            foreach ($due as $position => $task) {
                $this->dispatcher->dispatch(new FetchRequest($task->id, $task->runId, $correlationId->value), $position * $spacing);
            }

            $this->tasks->markDispatched(array_map(static fn ($task): string => $task->id, $due), $now);
            $queued += count($due);
        }

        $this->logger->info('ingestion.fetch.redispatched', ['queued' => $queued, 'released_lost' => $lost]);

        return $queued;
    }
}
