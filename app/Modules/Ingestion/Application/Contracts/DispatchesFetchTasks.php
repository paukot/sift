<?php

namespace App\Modules\Ingestion\Application\Contracts;

use App\Modules\Ingestion\Application\Data\DiscoveredReferences;

/**
 * Where discovery hands over the references of a detail-fetching source. The
 * default binding does nothing, so such a source only records presence until
 * a planner is bound.
 *
 * Planning runs INSIDE the transaction that commits the discovery page and
 * its cursor, so tasks and cursor stand or fall together; it must only write
 * to the database. Dispatching jobs happens in dispatchPlanned(), which
 * DiscoverSource calls after the discovery transactions have committed.
 */
interface DispatchesFetchTasks
{
    public function plan(DiscoveredReferences $page): void;

    public function dispatchPlanned(string $runId): void;
}
