<?php

namespace App\Modules\Sources\Infrastructure\Adapters\Fake;

use App\Modules\Sources\Application\Contracts\SourceAdapter;
use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\AcquisitionProvenance;
use App\Modules\Sources\Application\Data\DiscoveryCursor;
use App\Modules\Sources\Application\Data\DiscoveryPage;
use App\Modules\Sources\Application\Data\ListingCandidate;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Application\Data\SourceCapabilities;
use App\Modules\Sources\Domain\AcquisitionMethod;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Shared\Clock\Clock;
use DateTimeImmutable;

/**
 * Deterministic adapter for tests and local development. It serves the
 * in-memory FakeListingFixtures, makes no HTTP request at all and needs no
 * HTTP client; `fake-source.test` only appears in URLs and provenance.
 */
final readonly class FakeSourceAdapter implements SourceAdapter
{
    public const SOURCE_CODE = 'fake_source';

    public const ADAPTER_VERSION = 'fake-1';

    public function __construct(private Clock $clock) {}

    public function capabilities(): SourceCapabilities
    {
        return new SourceCapabilities(
            adapterVersion: self::ADAPTER_VERSION,
            acquisitionMethods: [AcquisitionMethod::Manual],
            supportsIncrementalCursor: false,
            requiresDetailFetch: true,
            providesPublicationDate: true,
            providesExpiration: false,
            supportsRawRetention: false,
            supportsDescriptionRetention: false,
            allowsAiProcessing: false,
            safeRequestsPerMinute: 60,
            safeConcurrency: 1,
            maxDiscoveryPagesPerRun: 1,
        );
    }

    public function discover(DiscoveryCursor $cursor, SourcePolicy $policy): DiscoveryPage
    {
        if (! $cursor->isInitial()) {
            return new DiscoveryPage([], null);
        }

        $references = array_map(
            fn (string $id): ListingReference => new ListingReference(self::SOURCE_CODE, $id, FakeListingFixtures::urlFor($id)),
            FakeListingFixtures::discoverableIds(),
        );

        return new DiscoveryPage($references, null);
    }

    public function fetch(ListingReference $reference, SourcePolicy $policy): AcquiredListing
    {
        $data = FakeListingFixtures::find($reference->externalId);

        if ($reference->sourceCode !== self::SOURCE_CODE || $data === null) {
            throw new InvalidDomainData('The fake source has no such listing.', self::SOURCE_CODE, 'unknown_listing');
        }

        return new AcquiredListing(
            $reference,
            new AcquisitionProvenance(
                sourceCode: self::SOURCE_CODE,
                canonicalUrl: FakeListingFixtures::urlFor($reference->externalId),
                acquiredAt: $this->clock->now()->toDateTimeImmutable(),
                policyVersion: $policy->version,
                adapterVersion: self::ADAPTER_VERSION,
                contentHash: hash('sha256', json_encode($data, JSON_THROW_ON_ERROR)),
            ),
            $data,
        );
    }

    public function normalize(AcquiredListing $listing, NormalizationContext $context): ListingCandidate
    {
        $data = $listing->data;

        return new ListingCandidate(
            sourceCode: self::SOURCE_CODE,
            externalId: $listing->reference->externalId,
            canonicalUrl: $listing->provenance->canonicalUrl,
            title: trim($this->stringOrEmpty($data['title'] ?? null)),
            companyName: trim($this->stringOrEmpty($data['company'] ?? null)),
            provenance: $listing->provenance,
            locationText: $this->stringOrNull($data['city'] ?? null),
            workMode: $this->stringOrNull($data['work_mode'] ?? null),
            seniority: $this->stringOrNull($data['seniority'] ?? null),
            contractType: $this->stringOrNull($data['contract'] ?? null),
            salaryMinMinorUnits: $this->intOrNull($data['salary_from'] ?? null),
            salaryMaxMinorUnits: $this->intOrNull($data['salary_to'] ?? null),
            salaryCurrency: $this->stringOrNull($data['currency'] ?? null),
            salaryPeriod: $this->stringOrNull($data['period'] ?? null),
            technologies: $this->stringList($data['technologies'] ?? null),
            publishedAt: $this->dateOrNull($data['published_at'] ?? null),
        );
    }

    private function stringOrEmpty(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function intOrNull(mixed $value): ?int
    {
        return is_int($value) ? $value : null;
    }

    private function dateOrNull(mixed $value): ?DateTimeImmutable
    {
        return is_string($value) ? new DateTimeImmutable($value) : null;
    }

    /**
     * @return list<string>
     */
    private function stringList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, is_string(...)));
    }
}
