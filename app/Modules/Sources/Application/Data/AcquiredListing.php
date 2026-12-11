<?php

namespace App\Modules\Sources\Application\Data;

/**
 * Data an adapter read from a source, with its provenance. It is not a
 * database model and holds only what the effective policy allows to keep. The
 * data is untrusted until normalize() validates it.
 */
final readonly class AcquiredListing
{
    /**
     * @param  array<string, mixed>  $data  Source-specific fields.
     */
    public function __construct(
        public ListingReference $reference,
        public AcquisitionProvenance $provenance,
        public array $data,
    ) {}
}
