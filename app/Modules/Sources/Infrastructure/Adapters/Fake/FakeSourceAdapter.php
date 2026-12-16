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
use App\Modules\Sources\Application\Data\SalaryOffer;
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
 *
 * It behaves like an inline source (requiresDetailFetch is false): discovery
 * already holds everything, so fetch() performs no request and Ingestion
 * commits each listing straight from the discovery page.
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
            requiresDetailFetch: false,
            providesPublicationDate: true,
            providesExpiration: false,
            supportsRawRetention: false,
            supportsDescriptionRetention: true,
            allowsAiProcessing: true,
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
            fn (string $id): ListingReference => new ListingReference(
                self::SOURCE_CODE,
                $id,
                FakeListingFixtures::urlFor($id),
                ['lastmod' => FakeListingFixtures::find($id)['published_at'] ?? null],
            ),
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
            locationTexts: $this->labelList($data['city'] ?? null),
            workModeLabels: $this->labelList($data['work_mode'] ?? null),
            seniorityLabels: $this->labelList($data['seniority'] ?? null),
            contractLabels: $this->labelList($data['contract'] ?? null),
            salaries: $this->salariesOf($data),
            technologies: $this->stringList($data['technologies'] ?? null),
            publishedAt: $this->dateOrNull($data['published_at'] ?? null),
            description: $this->stringOrNull($data['description'] ?? null),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<SalaryOffer>
     */
    private function salariesOf(array $data): array
    {
        $minimum = $this->intOrNull($data['salary_from'] ?? null);
        $maximum = $this->intOrNull($data['salary_to'] ?? null);

        if ($minimum === null && $maximum === null) {
            return [];
        }

        return [new SalaryOffer(
            minMinor: $minimum,
            maxMinor: $maximum,
            currency: $this->stringOrEmpty($data['currency'] ?? null),
            period: $this->stringOrEmpty($data['period'] ?? null),
            taxBasis: 'gross',
            contractLabel: $this->stringOrNull($data['contract'] ?? null),
        )];
    }

    /**
     * @return list<string>
     */
    private function labelList(mixed $value): array
    {
        $label = $this->stringOrNull($value);

        return $label === null ? [] : [$label];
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
