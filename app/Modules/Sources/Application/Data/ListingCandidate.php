<?php

namespace App\Modules\Sources\Application\Data;

use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use DateTimeImmutable;

/**
 * Validated canonical listing produced by an adapter. Construction fails with a
 * machine-readable InvalidDomainData reason, so an invalid candidate can be
 * quarantined; no missing value is ever invented. Money is held as integer
 * minor units (docs/11, section 3).
 */
final readonly class ListingCandidate
{
    private const WORK_MODES = ['remote', 'hybrid', 'onsite'];

    private const SALARY_PERIODS = ['hour', 'day', 'month', 'year'];

    /**
     * @param  list<string>  $technologies  Lowercase labels as published by the source.
     * @param  string|null  $description  Plain text; only when the policy allows storing it.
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
        public ?string $locationText = null,
        public ?string $workMode = null,
        public ?string $seniority = null,
        public ?string $contractType = null,
        public ?int $salaryMinMinorUnits = null,
        public ?int $salaryMaxMinorUnits = null,
        public ?string $salaryCurrency = null,
        public ?string $salaryPeriod = null,
        public array $technologies = [],
        public ?DateTimeImmutable $publishedAt = null,
        public ?string $description = null,
    ) {
        $this->ensure(trim($externalId) !== '', 'external_id_missing', 'The listing has no external id.');
        $this->ensure(trim($title) !== '', 'title_missing', 'The listing has no title.');
        $this->ensure(trim($companyName) !== '', 'company_missing', 'The listing has no company name.');
        $this->ensure($this->isHttpUrl($canonicalUrl), 'url_invalid', 'The canonical URL is not a valid http(s) URL.');
        $this->ensure($workMode === null || in_array($workMode, self::WORK_MODES, true), 'work_mode_invalid', 'The work mode is not recognised.');
        $this->validateSalary();

        foreach ($technologies as $technology) {
            $this->ensure(trim($technology) !== '', 'technology_invalid', 'A technology label is empty.');
        }
    }

    private function validateSalary(): void
    {
        $hasSalary = $this->salaryMinMinorUnits !== null || $this->salaryMaxMinorUnits !== null;

        if (! $hasSalary) {
            $this->ensure($this->salaryCurrency === null && $this->salaryPeriod === null, 'salary_incomplete', 'A salary currency or period was given without an amount.');

            return;
        }

        $this->ensure(
            $this->salaryCurrency !== null && preg_match('/^[A-Z]{3}$/', $this->salaryCurrency) === 1,
            'salary_currency_invalid',
            'A salary needs an ISO 4217 currency code.',
        );
        $this->ensure(
            $this->salaryPeriod !== null && in_array($this->salaryPeriod, self::SALARY_PERIODS, true),
            'salary_period_invalid',
            'A salary needs a recognised period.',
        );
        $this->ensure(
            ($this->salaryMinMinorUnits === null || $this->salaryMinMinorUnits >= 0)
            && ($this->salaryMaxMinorUnits === null || $this->salaryMaxMinorUnits >= 0)
            && ($this->salaryMinMinorUnits === null || $this->salaryMaxMinorUnits === null || $this->salaryMinMinorUnits <= $this->salaryMaxMinorUnits),
            'salary_range_invalid',
            'The salary range is negative or inverted.',
        );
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
