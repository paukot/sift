<?php

namespace App\Modules\Ingestion\Application\Data;

use InvalidArgumentException;

/**
 * Hard bounds of one run, independent of what an adapter declares: a runaway
 * discovery cannot fetch more than this.
 *
 * The page budget is a per-source setting. `maxDiscoveryPages` is the default
 * for an adapter that declares none (config sift.ingestion.max_discovery_pages,
 * 5). An adapter that declares `maxDiscoveryPagesPerRun` (for example from its
 * own config under sift.sources.<code>) wins over that default, up to the hard
 * ceiling `maxDiscoveryPagesCeiling` (sift.ingestion.max_discovery_pages_ceiling),
 * which no adapter or setting can exceed.
 */
final readonly class PollLimits
{
    public const DEFAULT_PAGE_CEILING = 50;

    public function __construct(
        public int $maxDiscoveryPages,
        public int $maxListingsPerRun,
        public int $maxDiscoveryPagesCeiling = self::DEFAULT_PAGE_CEILING,
    ) {
        if ($maxDiscoveryPages < 1 || $maxListingsPerRun < 1 || $maxDiscoveryPagesCeiling < 1) {
            throw new InvalidArgumentException('Poll limits must be positive.');
        }
    }

    /**
     * Pages one run of a source may read.
     */
    public function pageBudget(?int $declaredByAdapter): int
    {
        return min($declaredByAdapter ?? $this->maxDiscoveryPages, $this->maxDiscoveryPagesCeiling);
    }
}
