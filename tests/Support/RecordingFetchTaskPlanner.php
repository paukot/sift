<?php

namespace Tests\Support;

use App\Modules\Ingestion\Application\Contracts\DispatchesFetchTasks;
use App\Modules\Ingestion\Application\Data\DiscoveredReferences;
use App\Modules\Ingestion\Application\Data\FetchBudget;

/**
 * Stands in for the fetch task planner and remembers what discovery handed
 * over and in which order, so tests can prove the seam without a planner.
 */
final class RecordingFetchTaskPlanner implements DispatchesFetchTasks
{
    /** @var list<DiscoveredReferences> */
    public array $planned = [];

    /** @var list<string> */
    public array $dispatchedRuns = [];

    /** @var list<string> Calls in order: "plan" or "dispatch". */
    public array $calls = [];

    public function plan(DiscoveredReferences $page): void
    {
        $this->calls[] = 'plan';
        $this->planned[] = $page;
    }

    public function dispatchPlanned(string $runId, string $sourceId, FetchBudget $budget): void
    {
        $this->calls[] = 'dispatch';
        $this->dispatchedRuns[] = $runId;
    }
}
