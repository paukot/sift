<?php

namespace App\Modules\Sources\Application\Data;

use DateTimeImmutable;

/**
 * Where a piece of data came from, so every normalized field can be traced
 * (docs/04, section 10).
 */
final readonly class AcquisitionProvenance
{
    public function __construct(
        public string $sourceCode,
        public string $canonicalUrl,
        public DateTimeImmutable $acquiredAt,
        public int $policyVersion,
        public string $adapterVersion,
        public string $contentHash,
    ) {}
}
