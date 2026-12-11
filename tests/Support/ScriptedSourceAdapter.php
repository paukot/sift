<?php

namespace Tests\Support;

use App\Modules\Sources\Application\Contracts\SourceAdapter;
use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\DiscoveryCursor;
use App\Modules\Sources\Application\Data\DiscoveryPage;
use App\Modules\Sources\Application\Data\ListingCandidate;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Application\Data\SourceCapabilities;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Modules\Sources\Infrastructure\Adapters\Fake\FakeSourceAdapter;
use Closure;

/**
 * Test adapter built on the fake adapter, with hooks that let a test make
 * discovery, fetching or normalizing fail. It counts every call, so a test can
 * prove that a refused or duplicate poll never reached the adapter.
 */
final class ScriptedSourceAdapter implements SourceAdapter
{
    public int $discoverCalls = 0;

    public int $fetchCalls = 0;

    public int $normalizeCalls = 0;

    /**
     * @param  Closure(DiscoveryCursor, int): DiscoveryPage|null  $onDiscover
     * @param  Closure(ListingReference, int): void|null  $beforeFetch  Throw to fail the fetch.
     * @param  Closure(ListingCandidate, AcquiredListing): ListingCandidate|null  $onNormalize  Rewrites the normalized candidate, for example to change its content.
     * @param  SourceCapabilities|null  $capabilities  Replaces the fake adapter's capabilities, for example to
     *                                                 make the scripted source a detail-fetching one.
     */
    public function __construct(
        private readonly FakeSourceAdapter $inner,
        private readonly ?Closure $onDiscover = null,
        private readonly ?Closure $beforeFetch = null,
        private readonly ?int $maxPages = null,
        private readonly ?SourceCapabilities $capabilities = null,
        private readonly ?Closure $onNormalize = null,
    ) {}

    public function capabilities(): SourceCapabilities
    {
        $capabilities = $this->capabilities ?? $this->inner->capabilities();

        return new SourceCapabilities(
            adapterVersion: $capabilities->adapterVersion,
            acquisitionMethods: $capabilities->acquisitionMethods,
            supportsIncrementalCursor: $capabilities->supportsIncrementalCursor,
            requiresDetailFetch: $capabilities->requiresDetailFetch,
            providesPublicationDate: $capabilities->providesPublicationDate,
            providesExpiration: $capabilities->providesExpiration,
            supportsRawRetention: $capabilities->supportsRawRetention,
            supportsDescriptionRetention: $capabilities->supportsDescriptionRetention,
            allowsAiProcessing: $capabilities->allowsAiProcessing,
            safeRequestsPerMinute: $capabilities->safeRequestsPerMinute,
            safeConcurrency: $capabilities->safeConcurrency,
            maxDiscoveryPagesPerRun: $this->maxPages ?? $capabilities->maxDiscoveryPagesPerRun,
            maxFetchesPerRun: $capabilities->maxFetchesPerRun,
            recheckAfterDays: $capabilities->recheckAfterDays,
        );
    }

    public function discover(DiscoveryCursor $cursor, SourcePolicy $policy): DiscoveryPage
    {
        $this->discoverCalls++;

        if ($this->onDiscover !== null) {
            return ($this->onDiscover)($cursor, $this->discoverCalls);
        }

        return $this->inner->discover($cursor, $policy);
    }

    public function fetch(ListingReference $reference, SourcePolicy $policy): AcquiredListing
    {
        $this->fetchCalls++;

        if ($this->beforeFetch !== null) {
            ($this->beforeFetch)($reference, $this->fetchCalls);
        }

        return $this->inner->fetch($reference, $policy);
    }

    public function normalize(AcquiredListing $listing, NormalizationContext $context): ListingCandidate
    {
        $this->normalizeCalls++;

        $candidate = $this->inner->normalize($listing, $context);

        return $this->onNormalize === null ? $candidate : ($this->onNormalize)($candidate, $listing);
    }
}
