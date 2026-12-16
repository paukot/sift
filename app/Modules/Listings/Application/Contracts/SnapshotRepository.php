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

    /**
     * Removes the free text kept beside a source's snapshots: the source's own
     * labels and provenance, and the quoted evidence of each term. The title,
     * the structured facts and canonical_content (codes and a description hash,
     * never prose) stay, so workflow, analytics and change detection keep
     * working. Returns the number of snapshots that held any.
     */
    public function redactForSource(string $sourceId): int;

    /**
     * The snapshots of a source that are past retention: superseded before the
     * cutoff, or belonging to a removed listing not seen since it, and still
     * holding free text.
     *
     * @return list<string>
     */
    public function expiredWithText(string $sourceId, DateTimeImmutable $cutoff, int $limit): array;

    /**
     * Removes the description and the other free text of these snapshots.
     *
     * @param  list<string>  $snapshotIds
     */
    public function redact(array $snapshotIds): void;
}
