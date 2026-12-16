<?php

namespace App\Modules\Deduplication\Application;

use App\Modules\Deduplication\Application\Contracts\BlockingKeyRepository;
use App\Modules\Deduplication\Domain\BlockingConfig;
use App\Modules\Deduplication\Domain\BlockingKey;
use App\Modules\Deduplication\Domain\BlockingKeyBuilder;
use App\Modules\Deduplication\Domain\DeduplicationVersions;
use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use App\Modules\Listings\Application\Data\SnapshotFacts;
use App\Shared\Clock\Clock;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * Rebuilds and persists the blocking keys for a listing's current snapshot.
 */
final readonly class IndexListingBlockingKeys
{
    public function __construct(
        private SnapshotFactsReader $snapshots,
        private BuildBlockingInput $buildInput,
        private BlockingKeyBuilder $builder,
        private BlockingKeyRepository $keys,
        private Config $config,
        private Clock $clock,
    ) {}

    /**
     * @return list<BlockingKey>
     */
    public function forListing(string $listingId): array
    {
        $facts = $this->snapshots->currentForListings([$listingId])[$listingId] ?? null;

        if ($facts === null) {
            return [];
        }

        return $this->forSnapshot($facts);
    }

    /**
     * @return list<BlockingKey>
     */
    public function forSnapshot(SnapshotFacts $facts): array
    {
        $config = new BlockingConfig(
            publicationWindowDays: max(1, (int) $this->config->integer('sift.deduplication.publication_window_days', 14)),
            salaryBandWidthMinor: max(1, (int) $this->config->integer('sift.deduplication.salary_band_width_minor', 200_000)),
        );

        $keys = $this->builder->build(($this->buildInput)($facts), $config);

        $this->keys->replaceForListing(
            listingId: $facts->listingId,
            snapshotId: $facts->snapshotId,
            sourceId: $facts->sourceId,
            version: DeduplicationVersions::BLOCKING,
            keys: $keys,
            at: $this->clock->now()->toDateTimeImmutable(),
        );

        return $keys;
    }
}
