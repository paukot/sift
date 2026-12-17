<?php

namespace Tests\Support;

use App\Modules\Ingestion\Application\Data\FetchRequest;
use App\Modules\Ingestion\Application\FetchListingDetail;
use App\Modules\Ingestion\Domain\FetchTaskState;
use App\Modules\Ingestion\Infrastructure\Models\FetchTaskRecord;

/**
 * Runs a run's offer-page fetch tasks in the test process, as the queue
 * workers would, until none is left pending. A task that may not run yet
 * moves the frozen clock to its start time; a released task (rate limit)
 * moves it past the release delay.
 *
 * Needs a `$clock` FrozenClock property on the test case.
 */
trait DrainsFetchTasks
{
    protected function drainFetchTasks(string $runId, string $correlationId): void
    {
        $fetch = $this->app->make(FetchListingDetail::class);

        while (true) {
            $openTasks = FetchTaskRecord::query()
                ->where('ingestion_run_id', $runId)
                ->where('state', FetchTaskState::Pending)
                ->whereNotNull('activated_at')
                ->orderBy('created_at')
                ->get();

            if ($openTasks->isEmpty()) {
                return;
            }

            foreach ($openTasks as $task) {
                $notBefore = $task->not_before;

                if ($notBefore !== null && $notBefore->getTimestamp() > $this->clock->now()->getTimestamp()) {
                    $this->clock->travelTo($notBefore->toImmutable());
                }

                $result = $fetch(new FetchRequest($task->id, $runId, $correlationId));

                if ($result->release) {
                    $this->clock->travelTo($this->clock->now()->addSeconds($result->releaseAfterSeconds));
                }
            }
        }
    }
}
