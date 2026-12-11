<?php

namespace App\Modules\Sources\Application\Contracts;

use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\DiscoveryCursor;
use App\Modules\Sources\Application\Data\DiscoveryPage;
use App\Modules\Sources\Application\Data\ListingCandidate;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Application\Data\SourceCapabilities;
use App\Modules\Sources\Domain\Failure\SourceFailure;
use App\Modules\Sources\Domain\SourcePolicy;

/**
 * Acquisition contract of docs/04, section 3. An adapter declares what it can
 * do and reaches the network only through the policy-bound SourceHttpClient it
 * was built with (see SourceAdapterFactory). It never receives an unrestricted
 * HTTP client, and it validates hosts and paths against the policy it is given.
 */
interface SourceAdapter
{
    public function capabilities(): SourceCapabilities;

    /**
     * Read one page of the permitted discovery channel.
     *
     * @throws SourceFailure
     */
    public function discover(DiscoveryCursor $cursor, SourcePolicy $policy): DiscoveryPage;

    /**
     * Read one listing and return the data with its provenance.
     *
     * @throws SourceFailure
     */
    public function fetch(ListingReference $reference, SourcePolicy $policy): AcquiredListing;

    /**
     * Convert acquired data into a validated canonical candidate.
     *
     * @throws SourceFailure InvalidDomainData when the data cannot be made valid.
     */
    public function normalize(AcquiredListing $listing, NormalizationContext $context): ListingCandidate;
}
