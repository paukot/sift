<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\ListingWorkMode;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * One listing as an adapter and the normalizer saw it, expressed with plain
 * values owned by the Listings module (it never imports Sources or Ingestion;
 * Ingestion maps into this DTO). Facets are canonical term codes, money is
 * integer minor units, and the description is present only when the source
 * policy allows storing it (otherwise just its hash, or nothing).
 *
 * `fieldConfidence` is keyed by facet (role, seniority, work_mode, contract,
 * technology, location) with 0-100 values. `warnings` are normalizer warning
 * codes such as `unknown_city` or `ambiguous_alias_skipped`. `sourceAttributes`
 * is board-specific JSON-safe data that does not take part in the content hash.
 */
final readonly class ObservedListing
{
    /**
     * @param  list<ObservedLocation>  $locations
     * @param  list<string>  $contractCodes
     * @param  list<ObservedTechnology>  $technologies
     * @param  list<string>  $languageCodes
     * @param  list<ObservedSalary>  $salaries
     * @param  array<string, mixed>  $sourceAttributes
     * @param  array<string, int>  $fieldConfidence
     * @param  list<string>  $warnings
     */
    public function __construct(
        public string $sourceId,
        public string $externalId,
        public string $canonicalUrl,
        public string $title,
        public string $normalizedTitle,
        public ContentVersions $versions,
        public ?string $employerName = null,
        public ?string $roleCode = null,
        public ?string $seniorityCode = null,
        public ?ListingWorkMode $workMode = null,
        public array $locations = [],
        public array $contractCodes = [],
        public array $technologies = [],
        public array $languageCodes = [],
        public array $salaries = [],
        public ?DateTimeImmutable $publishedAt = null,
        public ?DateTimeImmutable $expiresAt = null,
        public ?string $description = null,
        public ?string $descriptionHash = null,
        public array $sourceAttributes = [],
        public array $fieldConfidence = [],
        public array $warnings = [],
        public ?ContentProvenance $provenance = null,
        public ?string $rawRecordId = null,
    ) {
        if (trim($sourceId) === '' || trim($externalId) === '' || trim($canonicalUrl) === '') {
            throw new InvalidArgumentException('An observed listing needs a source id, an external id and a canonical url.');
        }

        if (trim($title) === '') {
            throw new InvalidArgumentException('An observed listing needs a title.');
        }

        if ($descriptionHash !== null && preg_match('/^[0-9a-f]{64}$/', $descriptionHash) !== 1) {
            throw new InvalidArgumentException('The description hash must be a lowercase sha256 hex digest.');
        }
    }
}
