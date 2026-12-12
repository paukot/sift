<?php

namespace App\Modules\Ingestion\Infrastructure;

use App\Modules\Ingestion\Application\Contracts\DispatchesFetchTasks;
use App\Modules\Ingestion\Application\Data\DiscoveredReferences;
use App\Modules\Ingestion\Application\Data\FetchBudget;

/**
 * DispatchesFetchTasks that plans nothing and dispatches nothing.
 */
final class NoFetchTasks implements DispatchesFetchTasks
{
    public function plan(DiscoveredReferences $page): void {}

    public function dispatchPlanned(string $runId, string $sourceId, FetchBudget $budget): void {}
}
