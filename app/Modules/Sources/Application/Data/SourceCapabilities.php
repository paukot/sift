<?php

namespace App\Modules\Sources\Application\Data;

use App\Modules\Sources\Domain\AcquisitionMethod;
use InvalidArgumentException;

/**
 * What an adapter can do, declared instead of assumed (docs/04, section 3).
 * The effective policy still decides what it may do.
 */
final readonly class SourceCapabilities
{
    /**
     * @param  list<AcquisitionMethod>  $acquisitionMethods
     * @param  int|null  $maxDiscoveryPagesPerRun  Null when discovery is not page-bounded.
     * @param  int  $maxFetchesPerRun  Detail pages a run may request for a source that needs them
     *                                 (requiresDetailFetch); 0 means the source needs no detail fetch
     *                                 or declares no budget. Config can lower it per source.
     * @param  int  $recheckAfterDays  Days after which a tracked listing's detail page is fetched again
     *                                 even when nothing suggests a change. Defaults to a week; a hint
     *                                 such as lastmod alone is never a sufficient trigger.
     * @param  int|null  $maxResponseBytes  Per-source response size cap in bytes (clamped to sift.http.hard_max_response_bytes);
     *                                      null uses the default sift.http.max_response_bytes.
     */
    public function __construct(
        public string $adapterVersion,
        public array $acquisitionMethods,
        public bool $supportsIncrementalCursor,
        public bool $requiresDetailFetch,
        public bool $providesPublicationDate,
        public bool $providesExpiration,
        public bool $supportsRawRetention,
        public bool $supportsDescriptionRetention,
        public bool $allowsAiProcessing,
        public int $safeRequestsPerMinute,
        public int $safeConcurrency,
        public ?int $maxDiscoveryPagesPerRun = null,
        public int $maxFetchesPerRun = 0,
        public int $recheckAfterDays = 7,
        public ?int $maxResponseBytes = null,
    ) {
        if ($adapterVersion === '' || $acquisitionMethods === []) {
            throw new InvalidArgumentException('An adapter needs a version and at least one acquisition method.');
        }

        if ($safeRequestsPerMinute < 1 || $safeConcurrency < 1 || ($maxDiscoveryPagesPerRun !== null && $maxDiscoveryPagesPerRun < 1)) {
            throw new InvalidArgumentException('Adapter rate, concurrency and page limits must be positive.');
        }

        if ($maxFetchesPerRun < 0 || $recheckAfterDays < 1) {
            throw new InvalidArgumentException('The fetch budget cannot be negative and the recheck interval must be at least one day.');
        }

        if ($maxResponseBytes !== null && $maxResponseBytes < 1) {
            throw new InvalidArgumentException('The maximum response size must be positive.');
        }
    }
}
