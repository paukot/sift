<?php

namespace App\Modules\Sources\Application\Data;

use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use DateTimeImmutable;

/**
 * Validated listing produced by an adapter. Construction fails with a
 * machine-readable InvalidDomainData reason, so an invalid candidate can be
 * quarantined; no missing value is ever invented. Money is held as integer
 * minor units (docs/11, section 3).
 *
 * The facet fields hold the board's raw labels exactly as published; the
 * canonical reading (role, seniority, work mode, contracts, technologies,
 * locations) is made by the Taxonomy module when Ingestion commits the
 * candidate, so an adapter never maps labels itself.
 *
 * - `locationTexts`, `workModeLabels`, `seniorityLabels`, `contractLabels`,
 *   `technologies` and `languageLabels` are lists of raw labels; a source that
 *   has only a flag (for example "remote") passes a representative label.
 * - `categoryLabel` is the board's own category or specialisation.
 * - `salaries` holds one SalaryOffer per advertised range (a board can list a
 *   different range for each contract type).
 * - `expiresAt` is a real expiry the board published, never a value that moves
 *   with every poll (it takes part in the content hash).
 * - `technologyRequirements` maps a raw label from `technologies` to the
 *   level the board states for it (`REQUIREMENTS`): required vs nice-to-have
 *   from a structured skills section. A label the board does not classify is
 *   left out and counts as `mentioned`; an adapter never guesses a level.
 * - `officeDaysPerWeek` (0-5) is a structured fact the board publishes, such
 *   as a number of remote days; it is never inferred from free prose.
 * - `warnings` are adapter-level data warnings (machine codes, no text from
 *   the page).
 * - `description` is plain text and only present when the policy allows storing
 *   it; `descriptionHash` is the lowercase sha256 hex digest of the normalized
 *   description when the adapter can supply it without keeping the text.
 *
 * Reason codes: external_id_missing, title_missing, company_missing,
 * url_invalid, a blank label in a facet list (work_mode_invalid,
 * seniority_invalid, contract_invalid, location_invalid, technology_invalid,
 * language_invalid, category_invalid), salary_amount_missing, salary_currency_invalid, salary_period_invalid,
 * salary_tax_basis_invalid, salary_range_invalid, dates_inverted,
 * description_hash_invalid, warning_invalid, technology_requirement_invalid
 * (a requirement for a label that is not in `technologies`, or an unknown
 * level), office_days_invalid.
 */
final readonly class ListingCandidate
{
    public const REQUIREMENTS = ['required', 'preferred', 'optional', 'mentioned'];

    /**
     * @param  list<string>  $locationTexts
     * @param  list<string>  $workModeLabels
     * @param  list<string>  $seniorityLabels
     * @param  list<string>  $contractLabels
     * @param  list<SalaryOffer>  $salaries
     * @param  list<string>  $technologies  Labels as published by the source.
     * @param  list<string>  $languageLabels
     * @param  list<string>  $warnings
     * @param  array<string, string>  $technologyRequirements  Raw technology label => one of REQUIREMENTS.
     *
     * @throws InvalidDomainData
     */
    public function __construct(
        public string $sourceCode,
        public string $externalId,
        public string $canonicalUrl,
        public string $title,
        public string $companyName,
        public AcquisitionProvenance $provenance,
        public array $locationTexts = [],
        public array $workModeLabels = [],
        public array $seniorityLabels = [],
        public array $contractLabels = [],
        public ?string $categoryLabel = null,
        public array $salaries = [],
        public array $technologies = [],
        public array $languageLabels = [],
        public ?DateTimeImmutable $publishedAt = null,
        public ?DateTimeImmutable $expiresAt = null,
        public ?string $description = null,
        public ?string $descriptionHash = null,
        public array $warnings = [],
        public array $technologyRequirements = [],
        public ?int $officeDaysPerWeek = null,
    ) {
        $this->ensure(trim($externalId) !== '', 'external_id_missing', 'The listing has no external id.');
        $this->ensure(trim($title) !== '', 'title_missing', 'The listing has no title.');
        $this->ensure(trim($companyName) !== '', 'company_missing', 'The listing has no company name.');
        $this->ensure($this->isHttpUrl($canonicalUrl), 'url_invalid', 'The canonical URL is not a valid http(s) URL.');
        $this->ensure($categoryLabel === null || trim($categoryLabel) !== '', 'category_invalid', 'The category label is empty.');

        $this->ensureLabels($locationTexts, 'location_invalid', 'A location text is empty.');
        $this->ensureLabels($workModeLabels, 'work_mode_invalid', 'A work mode label is empty.');
        $this->ensureLabels($seniorityLabels, 'seniority_invalid', 'A seniority label is empty.');
        $this->ensureLabels($contractLabels, 'contract_invalid', 'A contract label is empty.');
        $this->ensureLabels($technologies, 'technology_invalid', 'A technology label is empty.');
        $this->ensureLabels($languageLabels, 'language_invalid', 'A language label is empty.');
        $this->ensureLabels($warnings, 'warning_invalid', 'A warning code is empty.');

        $this->ensure(
            $officeDaysPerWeek === null || ($officeDaysPerWeek >= 0 && $officeDaysPerWeek <= 5),
            'office_days_invalid',
            'Office days a week must be between 0 and 5.',
        );

        foreach ($technologyRequirements as $label => $requirement) {
            $this->ensure(
                in_array((string) $label, $technologies, true) && in_array($requirement, self::REQUIREMENTS, true),
                'technology_requirement_invalid',
                'A technology requirement names an unlisted label or an unknown level.',
            );
        }

        foreach ($salaries as $salary) {
            $this->validateSalary($salary);
        }

        $this->ensure(
            $publishedAt === null || $expiresAt === null || $expiresAt >= $publishedAt,
            'dates_inverted',
            'The listing expires before it was published.',
        );
        $this->ensure(
            $descriptionHash === null || preg_match('/^[0-9a-f]{64}$/', $descriptionHash) === 1,
            'description_hash_invalid',
            'The description hash is not a lowercase sha256 digest.',
        );
    }

    private function validateSalary(SalaryOffer $salary): void
    {
        $this->ensure(
            $salary->minMinor !== null || $salary->maxMinor !== null,
            'salary_amount_missing',
            'A salary was given without an amount.',
        );
        $this->ensure(
            preg_match('/^[A-Z]{3}$/', $salary->currency) === 1,
            'salary_currency_invalid',
            'A salary needs an ISO 4217 currency code.',
        );
        $this->ensure(
            in_array($salary->period, SalaryOffer::PERIODS, true),
            'salary_period_invalid',
            'A salary needs a recognised period.',
        );
        $this->ensure(
            in_array($salary->taxBasis, SalaryOffer::TAX_BASES, true),
            'salary_tax_basis_invalid',
            'A salary needs a recognised tax basis.',
        );
        $this->ensure(
            ($salary->minMinor === null || $salary->minMinor >= 0)
            && ($salary->maxMinor === null || $salary->maxMinor >= 0)
            && ($salary->minMinor === null || $salary->maxMinor === null || $salary->minMinor <= $salary->maxMinor),
            'salary_range_invalid',
            'The salary range is negative or inverted.',
        );
        $this->ensure(
            $salary->contractLabel === null || trim($salary->contractLabel) !== '',
            'contract_invalid',
            'A salary contract label is empty.',
        );
    }

    /**
     * @param  list<string>  $labels
     */
    private function ensureLabels(array $labels, string $reasonCode, string $message): void
    {
        foreach ($labels as $label) {
            $this->ensure(trim($label) !== '', $reasonCode, $message);
        }
    }

    private function isHttpUrl(string $url): bool
    {
        $parts = parse_url($url);

        return $parts !== false
            && isset($parts['scheme'], $parts['host'])
            && in_array(strtolower($parts['scheme']), ['http', 'https'], true);
    }

    private function ensure(bool $condition, string $reasonCode, string $message): void
    {
        if (! $condition) {
            throw new InvalidDomainData($message, $this->sourceCode, $reasonCode);
        }
    }
}
