<?php

namespace App\Modules\Listings\Application\Contracts;

use App\Modules\Listings\Application\Data\SnapshotFacts;

/**
 * Read-side contract for consumers that evaluate stored snapshots (matching).
 * It returns plain values and term ids, never Eloquent models.
 */
interface SnapshotFactsReader
{
    public function find(string $snapshotId): ?SnapshotFacts;

    /**
     * The facts of the current snapshot of each given listing, keyed by listing
     * id. A listing without a current snapshot is left out.
     *
     * @param  list<string>  $listingIds
     * @return array<string, SnapshotFacts>
     */
    public function currentForListings(array $listingIds): array;

    /**
     * The current snapshot ids of every listing that is not removed, in a
     * stable order, in chunks of at most `$size` ids, read lazily.
     *
     * @return iterable<list<string>>
     */
    public function currentSnapshotIdChunks(int $size): iterable;

    /**
     * The facts of the current snapshot of every listing that is not removed,
     * in a stable order, in chunks of at most `$size`, read lazily with a fixed
     * number of queries per chunk. For readers that look at the whole stock
     * inside one request, such as a preset preview.
     *
     * @return iterable<list<SnapshotFacts>>
     */
    public function currentFactsChunks(int $size): iterable;
}
