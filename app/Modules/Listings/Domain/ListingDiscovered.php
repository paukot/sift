<?php

namespace App\Modules\Listings\Domain;

/**
 * Dispatched after commit when a listing is recorded for the first time. It
 * carries ids and versions only, never content.
 */
final readonly class ListingDiscovered
{
    public function __construct(
        public string $listingId,
        public string $sourceId,
        public string $snapshotId,
        public string $ingestionRunId,
        public string $contentHash,
        public string $hashVersion,
        public string $dictionaryVersion,
        public string $normalizerVersion,
    ) {}
}
