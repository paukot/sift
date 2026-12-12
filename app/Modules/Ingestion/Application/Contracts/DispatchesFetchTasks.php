<?php

namespace App\Modules\Ingestion\Application\Contracts;

use App\Modules\Ingestion\Application\Data\DiscoveredReferences;
use App\Modules\Ingestion\Application\Data\FetchBudget;

/**
 * Where discovery hands over the references of a detail-fetching source.
 * PlanFetchTasks is the real implementation; NoFetchTasks stays available for
 * tests that only care about discovery.
 *
 * Planning runs INSIDE the transaction that commits the discovery page and
 * its cursor, so tasks and cursor stand or fall together; it must only write
 * to the database. Dispatching jobs happens in dispatchPlanned(), which
 * DiscoverSource calls after the discovery transactions have committed.
 */
interface DispatchesFetchTasks
{
    public function plan(DiscoveredReferences $page): void;

    /**
     * Activate the most important backlog entries of the source for the run,
     * within the budget, and queue one fetch job for each.
     */
    public function dispatchPlanned(string $runId, string $sourceId, FetchBudget $budget): void;
}
