<?php

namespace App\Modules\Deduplication\Application\Contracts;

use App\Modules\Deduplication\Application\Data\CandidateLookupResult;
use App\Modules\Deduplication\Domain\BlockingKey;
use DateTimeImmutable;

interface BlockingKeyRepository
{
    /**
     * Replaces the listing's blocking keys for `$version` when its current
     * snapshot or key set changed. Idempotent on duplicate calls.
     *
     * @param  list<BlockingKey>  $keys
     */
    public function replaceForListing(
        string $listingId,
        string $snapshotId,
        string $sourceId,
        string $version,
        array $keys,
        DateTimeImmutable $at,
    ): void;

    /**
     * Finds cross-source candidate listing ids sharing at least one blocking
     * key with `$listingId` under `$version`, skipping blocks larger than
     * `$blockCap`. Never returns same-source listings.
     */
    public function findCandidates(
        string $listingId,
        string $sourceId,
        string $version,
        int $blockCap,
    ): CandidateLookupResult;

    public function countForVersion(string $version): int;
}
