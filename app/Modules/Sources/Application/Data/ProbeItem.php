<?php

namespace App\Modules\Sources\Application\Data;

/**
 * One listing probed by `sources:probe` (normalized candidate or per-item error).
 */
final readonly class ProbeItem
{
    public function __construct(
        public ListingReference $reference,
        public ?ListingCandidate $candidate = null,
        public ?string $errorCode = null,
        public ?string $errorMessage = null,
        public ?string $dumpedTo = null,
    ) {}
}
