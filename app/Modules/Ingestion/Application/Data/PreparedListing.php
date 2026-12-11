<?php

namespace App\Modules\Ingestion\Application\Data;

use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\ListingCandidate;
use App\Modules\Sources\Domain\Failure\SourceFailure;

/**
 * The outcome of reading one in-scope reference of an inline source before the
 * page is committed: either a validated candidate with its acquisition data, or
 * the per-listing failure (invalid data, a rejected response) to record. Reading
 * happens outside the database transaction so that no network call or
 * adapter work holds it open.
 */
final readonly class PreparedListing
{
    private function __construct(
        public ?AcquiredListing $acquired,
        public ?ListingCandidate $candidate,
        public ?SourceFailure $failure,
    ) {}

    public static function ready(AcquiredListing $acquired, ListingCandidate $candidate): self
    {
        return new self($acquired, $candidate, null);
    }

    public static function rejected(SourceFailure $failure): self
    {
        return new self(null, null, $failure);
    }
}
