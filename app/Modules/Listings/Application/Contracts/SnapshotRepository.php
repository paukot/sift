<?php

namespace App\Modules\Listings\Application\Contracts;

use App\Modules\Listings\Application\Data\NewSnapshot;
use App\Modules\Listings\Application\Data\StoredSnapshot;
use App\Modules\Listings\Domain\FieldChange;
use DateTimeImmutable;

interface SnapshotRepository
{
    public function find(string $snapshotId): ?StoredSnapshot;

    /**
     * Ends the validity of a snapshot. Only an open snapshot is closed; a
     * closed one is left as it is.
     */
    public function close(string $snapshotId, DateTimeImmutable $validTo): void;

    /**
     * Writes the snapshot with its salary ranges and term links and returns
     * its id. The previous snapshot of the listing must be closed first: one
     * listing has at most one open snapshot.
     */
    public function create(NewSnapshot $snapshot): string;

    /**
     * Appends one change event per changed field.
     *
     * @param  list<FieldChange>  $changes
     */
    public function recordChanges(string $listingId, string $oldSnapshotId, string $newSnapshotId, array $changes, DateTimeImmutable $detectedAt): void;

    /**
     * Clears stored description text on snapshots of a source (for example
     * when a policy retracts description storage), preserving description_hash.
     */
    public function clearDescriptionsForSource(string $sourceId): int;
}
