<?php

namespace App\Modules\Deduplication\Application;

use App\Modules\Deduplication\Application\Contracts\BlockingKeyRepository;
use App\Modules\Deduplication\Application\Contracts\DedupOverrideRepository;
use App\Modules\Deduplication\Application\Data\CandidateLookupResult;
use App\Modules\Deduplication\Domain\DeduplicationVersions;
use App\Modules\Deduplication\Domain\OverrideKind;
use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * Finds cross-source deduplication candidates for a single listing via
 * blocking keys, enforcing the configured block cap and excluding already
 * separated pairs (`DIFFERENT` overrides).
 */
final readonly class CandidateFinder
{
    public function __construct(
        private SnapshotFactsReader $snapshots,
        private BlockingKeyRepository $keys,
        private DedupOverrideRepository $overrides,
        private Config $config,
    ) {}

    public function forListing(string $listingId, bool $excludeDifferentOverrides = true): CandidateLookupResult
    {
        $facts = $this->snapshots->currentForListings([$listingId])[$listingId] ?? null;

        if ($facts === null) {
            return new CandidateLookupResult([], []);
        }

        $blockCap = max(1, (int) $this->config->integer('sift.deduplication.block_cap', 50));

        $lookup = $this->keys->findCandidates(
            listingId: $listingId,
            sourceId: $facts->sourceId,
            version: DeduplicationVersions::BLOCKING,
            blockCap: $blockCap,
        );

        if (! $excludeDifferentOverrides || $lookup->candidateListingIds === []) {
            return $lookup;
        }

        $excluded = [];

        foreach ($this->overrides->activeForListing($listingId) as $override) {
            if ($override->kind !== OverrideKind::Different) {
                continue;
            }

            $other = $override->pair->other($listingId);

            if ($other !== null) {
                $excluded[$other] = true;
            }
        }

        if ($excluded === []) {
            return $lookup;
        }

        $filtered = array_values(array_filter(
            $lookup->candidateListingIds,
            static fn (string $candidateId): bool => ! isset($excluded[$candidateId]),
        ));

        return new CandidateLookupResult($filtered, $lookup->skippedBlocks);
    }
}
