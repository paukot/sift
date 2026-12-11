<?php

namespace App\Modules\Ingestion\Application\Contracts;

/**
 * The external ids one run's discovery saw: the working set listing lifecycle
 * needs to find what is missing. It lives in the database, never in a queue
 * payload, and is cleared when the run is finalised.
 */
interface SeenListingRegistry
{
    /**
     * Add ids to the run's set. Adding an id again is a no-op.
     *
     * @param  list<string>  $externalIds
     */
    public function remember(string $runId, array $externalIds): void;

    /**
     * @return iterable<string>
     */
    public function externalIds(string $runId): iterable;

    public function count(string $runId): int;

    public function clear(string $runId): void;
}
