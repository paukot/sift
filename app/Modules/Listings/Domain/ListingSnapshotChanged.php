<?php

namespace App\Modules\Listings\Domain;

/**
 * Dispatched after commit when the normalized content of a known listing
 * changed and a new snapshot replaced the previous one. `materialChange` is
 * true when at least one material field changed (docs/05, section 5).
 */
final readonly class ListingSnapshotChanged
{
    public function __construct(
        public string $listingId,
        public string $sourceId,
        public string $oldSnapshotId,
        public string $newSnapshotId,
        public int $snapshotNumber,
        public string $ingestionRunId,
        public string $contentHash,
        public string $hashVersion,
        public string $dictionaryVersion,
        public string $normalizerVersion,
        public bool $materialChange,
    ) {}
}
