<?php

namespace App\Modules\Sources\Infrastructure\Adapters\TheProtocol;

use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\ListingCandidate;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Application\Data\SalaryOffer;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use App\Modules\Sources\Infrastructure\Parsing\SkillRequirements;
use DateTimeImmutable;
use Throwable;

/**
 * Maps a parsed the:protocol offer detail payload into a validated ListingCandidate.
 * All salary amounts are converted to integer minor units via string parsing without
 * float arithmetic, and missing `__NEXT_DATA__` degrades gracefully via warnings.
 */
final class TheProtocolCandidateMapper
{
    private const SOURCE_CODE = 'the_protocol';

    private const JSON_LD_UNIT_MAP = [
        'HOUR' => 'hour',
        'DAY' => 'day',
        'WEEK' => 'month',
        'MONTH' => 'month',
        'YEAR' => 'year',
    ];

    /**
     * Currency symbols the site shows in place of an ISO code. Since December
     * 2026 a contract salary carries `currencyCode: "zł"` instead of
     * `currency: "PLN"`.
     */
    private const CURRENCY_SYMBOLS = [
        'ZŁ' => 'PLN',
        'ZL' => 'PLN',
        '€' => 'EUR',
        '$' => 'USD',
        '£' => 'GBP',
    ];

    /**
     * @throws InvalidDomainData
     */
    public function map(AcquiredListing $listing, NormalizationContext $context): ListingCandidate
    {
        $detail = ParsedOfferDetail::fromArray($listing->data);
        $warnings = [];

        if (! $detail->hasNextData) {
            $warnings[] = 'next_data_missing';
        }

        $contractLabels = $this->contractLabels($detail);
        $salaries = $this->mapSalaries($detail, $contractLabels);

        if ($salaries === []) {
            $warnings[] = 'salary_missing';
        }

        $seniorityLabels = $detail->positionLevelIds;

        if ($seniorityLabels === []) {
            $warnings[] = 'seniority_missing';
        }

        $workModeLabels = $detail->workModes;
        $locationTexts = $this->mapLocationTexts($detail, $this->containsRemote($workModeLabels));
        $technologies = array_values(array_unique([...$detail->expectedTechnologies, ...$detail->optionalTechnologies]));

        return new ListingCandidate(
            sourceCode: self::SOURCE_CODE,
            externalId: $listing->reference->externalId,
            canonicalUrl: $listing->provenance->canonicalUrl,
            title: $detail->title,
            companyName: $detail->companyName,
            provenance: $listing->provenance,
            locationTexts: $locationTexts,
            workModeLabels: $workModeLabels,
            seniorityLabels: $seniorityLabels,
            contractLabels: $contractLabels,
            salaries: $salaries,
            technologies: $technologies,
            languageLabels: [],
            publishedAt: $this->parseDate($detail->datePosted),
            expiresAt: $this->parseDate($detail->validThrough),
            description: $context->mayKeepDescription ? $detail->description : null,
            descriptionHash: $detail->descriptionHash,
            warnings: $warnings,
            technologyRequirements: SkillRequirements::forLabels($technologies, $detail->expectedTechnologies, $detail->optionalTechnologies),
        );
    }

    /**
     * @return list<string>
     */
    private function contractLabels(ParsedOfferDetail $detail): array
    {
        $labels = [];

        foreach ($detail->contracts as $contract) {
            $name = is_string($contract['name'] ?? null) ? trim($contract['name']) : '';

            if ($name !== '' && ! in_array($name, $labels, true)) {
                $labels[] = $name;
            }
        }

        if ($labels === [] && in_array('CONTRACTOR', $detail->employmentTypes, true)) {
            $labels[] = 'B2B';
        }

        return $labels;
    }

    /**
     * @param  list<string>  $contractLabels
     * @return list<SalaryOffer>
     *
     * @throws InvalidDomainData
     */
    private function mapSalaries(ParsedOfferDetail $detail, array $contractLabels): array
    {
        $offers = [];

        foreach ($detail->contracts as $contract) {
            $salary = $contract['salary'] ?? null;

            if (! is_array($salary)) {
                continue;
            }

            $contractLabel = is_string($contract['name'] ?? null) ? trim($contract['name']) : null;
            $offers[] = $this->parseContractSalary($salary, $contractLabel !== '' ? $contractLabel : null);
        }

        if ($offers !== []) {
            return $offers;
        }

        $defaultContract = count($contractLabels) === 1 ? $contractLabels[0] : null;

        foreach ($detail->jsonLdSalaries as $entry) {
            $offers[] = $this->parseJsonLdSalary($entry, $defaultContract);
        }

        return $offers;
    }

    /**
     * @param  array<string, mixed>  $salary
     *
     * @throws InvalidDomainData
     */
    private function parseContractSalary(array $salary, ?string $contractLabel): SalaryOffer
    {
        $currency = $this->currencyCodeOf($salary['currency'] ?? ($salary['currencyCode'] ?? null));

        if ($currency === null) {
            throw new InvalidDomainData('The contract salary currency is invalid.', self::SOURCE_CODE, 'salary_currency_invalid');
        }

        $minMinor = $this->scalarNumberToMinor($salary['from'] ?? null);
        $maxMinor = $this->scalarNumberToMinor($salary['to'] ?? null);

        if ($minMinor === null && $maxMinor === null) {
            throw new InvalidDomainData('The contract salary has no numeric amount.', self::SOURCE_CODE, 'salary_amount_missing');
        }

        if ($minMinor !== null && $maxMinor !== null && $minMinor > $maxMinor) {
            throw new InvalidDomainData('The contract minimum salary exceeds the maximum salary.', self::SOURCE_CODE, 'salary_range_invalid');
        }

        $timeUnit = is_array($salary['timeUnit'] ?? null)
            ? ($salary['timeUnit']['shortForm'] ?? ($salary['timeUnit']['id'] ?? ''))
            : ($salary['timeUnit'] ?? '');
        $period = $this->mapPeriodString(is_string($timeUnit) ? $timeUnit : '');
        [$taxBasis, $explicit] = $this->mapTaxKind($salary['kindName'] ?? ($salary['kind'] ?? ($salary['kindCode'] ?? null)));

        return new SalaryOffer(
            minMinor: $minMinor,
            maxMinor: $maxMinor,
            currency: $currency,
            period: $period,
            taxBasis: $taxBasis,
            explicit: $explicit,
            contractLabel: $contractLabel,
        );
    }

    /**
     * An ISO 4217 code, or a known currency symbol mapped to one; null for anything else.
     */
    private function currencyCodeOf(mixed $raw): ?string
    {
        if (! is_string($raw)) {
            return null;
        }

        $value = mb_strtoupper(trim($raw));
        $value = self::CURRENCY_SYMBOLS[$value] ?? $value;

        return preg_match('/^[A-Z]{3}$/', $value) === 1 ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $entry
     *
     * @throws InvalidDomainData
     */
    private function parseJsonLdSalary(array $entry, ?string $contractLabel): SalaryOffer
    {
        if (isset($entry['invalid'])) {
            throw new InvalidDomainData('The JSON-LD baseSalary structure is invalid.', self::SOURCE_CODE, 'salary_range_invalid');
        }

        $currency = strtoupper(trim((string) ($entry['currency'] ?? '')));

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidDomainData('The JSON-LD salary currency is invalid.', self::SOURCE_CODE, 'salary_currency_invalid');
        }

        $value = $entry['value'] ?? null;

        if (! is_array($value)) {
            throw new InvalidDomainData('The JSON-LD baseSalary.value is missing.', self::SOURCE_CODE, 'salary_amount_missing');
        }

        $minMinor = $this->scalarNumberToMinor($value['minValue'] ?? ($value['value'] ?? null));
        $maxMinor = $this->scalarNumberToMinor($value['maxValue'] ?? ($value['value'] ?? null));

        if ($minMinor === null && $maxMinor === null) {
            throw new InvalidDomainData('The JSON-LD salary has no numeric amount.', self::SOURCE_CODE, 'salary_amount_missing');
        }

        if ($minMinor !== null && $maxMinor !== null && $minMinor > $maxMinor) {
            throw new InvalidDomainData('The JSON-LD minimum salary exceeds the maximum salary.', self::SOURCE_CODE, 'salary_range_invalid');
        }

        $unitText = strtoupper(trim((string) ($value['unitText'] ?? '')));
        $period = self::JSON_LD_UNIT_MAP[$unitText] ?? 'unknown';

        return new SalaryOffer(
            minMinor: $minMinor,
            maxMinor: $maxMinor,
            currency: $currency,
            period: $period,
            taxBasis: 'unspecified',
            explicit: false,
            contractLabel: $contractLabel,
        );
    }

    /**
     * @throws InvalidDomainData
     */
    private function scalarNumberToMinor(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }

        if (! is_int($value) && ! is_float($value) && ! is_string($value)) {
            throw new InvalidDomainData('The salary amount is not scalar.', self::SOURCE_CODE, 'salary_range_invalid');
        }

        $formatted = is_int($value) ? (string) $value : trim((string) $value);

        if ($formatted === '' || ! is_numeric($formatted)) {
            throw new InvalidDomainData('The salary amount is not numeric.', self::SOURCE_CODE, 'salary_range_invalid');
        }

        if (str_starts_with($formatted, '-')) {
            throw new InvalidDomainData('The salary amount cannot be negative.', self::SOURCE_CODE, 'salary_range_invalid');
        }

        if (preg_match('/^(\d+)(?:\.(\d+))?$/', $formatted, $matches) !== 1) {
            throw new InvalidDomainData('The salary amount has unsupported precision.', self::SOURCE_CODE, 'salary_range_invalid');
        }

        $whole = (int) $matches[1];
        $fraction = isset($matches[2]) ? (int) str_pad(substr($matches[2], 0, 2), 2, '0', STR_PAD_RIGHT) : 0;

        return ($whole * 100) + $fraction;
    }

    private function mapPeriodString(string $raw): string
    {
        $lower = strtolower(trim($raw));

        return match (true) {
            str_contains($lower, 'hour') || str_contains($lower, 'godz') || $lower === 'h' => 'hour',
            str_contains($lower, 'day') || str_contains($lower, 'dzien') || str_contains($lower, 'dzień') || $lower === 'd' => 'day',
            str_contains($lower, 'month') || str_contains($lower, 'mies') || $lower === 'm' => 'month',
            str_contains($lower, 'year') || str_contains($lower, 'rok') || $lower === 'y' => 'year',
            default => 'unknown',
        };
    }

    /**
     * @return array{0: string, 1: bool}
     */
    private function mapTaxKind(mixed $raw): array
    {
        if (! is_string($raw)) {
            return ['unspecified', false];
        }

        $lower = mb_strtolower($raw);

        if (str_contains($lower, 'vat')) {
            return ['net_plus_vat', true];
        }

        if (str_contains($lower, 'net')) {
            return ['net', true];
        }

        if (str_contains($lower, 'gross') || str_contains($lower, 'brutto')) {
            return ['gross', true];
        }

        return ['unspecified', false];
    }

    /**
     * @param  list<string>  $workModeLabels
     */
    private function containsRemote(array $workModeLabels): bool
    {
        foreach ($workModeLabels as $label) {
            $lower = strtolower($label);

            if (str_contains($lower, 'remote') || str_contains($lower, 'zdal')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function mapLocationTexts(ParsedOfferDetail $detail, bool $isRemote): array
    {
        $raw = $detail->workplaces !== [] ? $detail->workplaces : $detail->jsonLdLocations;
        $locations = [];
        $seen = [];

        foreach ($raw as $entry) {
            $label = $entry['city'] ?? $entry['country'];

            if ($label === null) {
                continue;
            }

            $key = strtolower($label);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $locations[] = $label;
        }

        if ($locations === [] && $isRemote) {
            $locations[] = 'Remote';
        }

        return $locations;
    }

    /**
     * @throws InvalidDomainData
     */
    private function parseDate(?string $value): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Throwable $exception) {
            throw new InvalidDomainData('The offer timestamp is invalid.', self::SOURCE_CODE, 'date_invalid', $exception);
        }
    }
}
