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
    ) {
        if ($adapterVersion === '' || $acquisitionMethods === []) {
            throw new InvalidArgumentException('An adapter needs a version and at least one acquisition method.');
        }

        if ($safeRequestsPerMinute < 1 || $safeConcurrency < 1 || ($maxDiscoveryPagesPerRun !== null && $maxDiscoveryPagesPerRun < 1)) {
            throw new InvalidArgumentException('Adapter rate, concurrency and page limits must be positive.');
        }
    }
}
