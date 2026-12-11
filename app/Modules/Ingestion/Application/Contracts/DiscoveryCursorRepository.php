<?php

namespace App\Modules\Ingestion\Application\Contracts;

use App\Modules\Ingestion\Application\Data\DiscoveryState;
use App\Modules\Ingestion\Domain\DiscoveryCursorConflict;

interface DiscoveryCursorRepository
{
    /**
     * The stored state of the source's discovery cursor, or a fresh state at
     * version 0 when none has been written yet.
     */
    public function find(string $sourceId): DiscoveryState;

    /**
     * Store the next state with compare-and-swap on the version it was read
     * at: the write succeeds only when the stored version still equals
     * `$state->version` (0 meaning the row must not exist yet). The returned
     * state carries the new version.
     *
     * @throws DiscoveryCursorConflict When another writer got there first.
     */
    public function save(DiscoveryState $state): DiscoveryState;
}
