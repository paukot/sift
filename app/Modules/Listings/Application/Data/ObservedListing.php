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
 * `seniorityCodes` and `workModes` hold every level and mode the listing
 * names; `seniorityCode` (the lowest level) and `workMode` (the most remote
 * mode) are the primary values, and are members of those lists.
 *
 * `officeDaysPerWeek` (0-5) is the office attendance the board states, null
 * when it does not say.
 *
 * `fieldConfidence` is keyed by facet (role, seniority, work_mode, contract,
 * technology, location) with 0-100 values. `warnings` are the data gaps as
 * {code, field, detail}, such as `unknown_city` with the place that was not
 * recognised; adapter warnings carry no field or detail. `sourceAttributes`
 * is board-specific JSON-safe data that does not take part in the content hash.
 */
final readonly class ObservedListing
{
    /**
     * @param  list<string>  $seniorityCodes
     * @param  list<ListingWorkMode>  $workModes
     * @param  list<ObservedLocation>  $locations
     * @param  list<string>  $contractCodes
     * @param  list<ObservedTechnology>  $technologies
     * @param  list<string>  $languageCodes
     * @param  list<ObservedSalary>  $salaries
     * @param  array<string, mixed>  $sourceAttributes
     * @param  array<string, int>  $fieldConfidence
     * @param  list<array{code: string, field: ?string, detail: ?string}>  $warnings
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
        public array $seniorityCodes = [],
        public array $workModes = [],
        public ?int $officeDaysPerWeek = null,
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

    /**
     * Every seniority level, the primary one included even when the list was not given.
     *
     * @return list<string>
     */
    public function allSeniorityCodes(): array
    {
        $codes = $this->seniorityCodes;

        if ($this->seniorityCode !== null && ! in_array($this->seniorityCode, $codes, true)) {
            array_unshift($codes, $this->seniorityCode);
        }

        return array_values(array_unique($codes));
    }

    /**
     * Every work mode, the primary one included even when the list was not given.
     *
     * @return list<ListingWorkMode>
     */
    public function allWorkModes(): array
    {
        $modes = $this->workModes;

        if ($this->workMode !== null && ! in_array($this->workMode, $modes, true)) {
            array_unshift($modes, $this->workMode);
        }

        return $modes;
    }
}
