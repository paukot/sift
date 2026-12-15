<?php

namespace App\Modules\Sources\Application\Data;

/**
 * Data an adapter read from a source, with its provenance. It is not a
 * database model and holds only what the effective policy allows to keep. The
 * data is untrusted until normalize() validates it.
 *
 * `rawBody` is the response body for the raw artifact policy. It lives in
 * memory only: it is hidden from stack traces, and it is never logged, queued,
 * stored in a run or put in an error context. Nothing keeps it unless the
 * effective policy permits raw bodies. `httpStatus` is null when no request
 * was made (an inline reference read from its hints).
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
        #[\SensitiveParameter]
        public ?string $rawBody = null,
        public ?int $httpStatus = null,
        public ?string $contentType = null,
    ) {}
}
