<?php

namespace App\Modules\Sources\Infrastructure\Adapters\JustJoinIt;

use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\ListingCandidate;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Application\Data\SalaryOffer;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use App\Modules\Sources\Infrastructure\Parsing\MoneyText;
use App\Modules\Sources\Infrastructure\Parsing\SkillRequirements;
use DateTimeImmutable;
use Throwable;

/**
 * Converts parsed Just Join IT offer data into a validated ListingCandidate.
 * All salary amounts are converted to integer minor units via string parsing;
 * no currency or missing value is ever invented.
 */
final class JustJoinItCandidateMapper
{
    private const SOURCE_CODE = 'just_join_it';

    private const JSON_LD_UNIT_MAP = [
        'HOUR' => 'hour',
        'DAY' => 'day',
        'MONTH' => 'month',
        'YEAR' => 'year',
    ];

    /**
     * @throws InvalidDomainData
     */
    public function map(AcquiredListing $listing, NormalizationContext $context): ListingCandidate
    {
        $page = ParsedOfferPage::fromArray($listing->data);

        $contractLabels = array_values(array_filter(
            $page->contractLabels,
            static fn (string $label): bool => mb_strtolower(trim($label)) !== 'any',
        ));
        $warnings = [];

        $jsonLdUnitPeriod = $this->validateJsonLdSalaries($page->jsonLdSalaries);
        $salaries = $this->mapSalaries($page, $jsonLdUnitPeriod);

        foreach ($salaries as $salary) {
            if ($salary->contractLabel !== null && mb_strtolower($salary->contractLabel) !== 'any' && ! in_array($salary->contractLabel, $contractLabels, true)) {
                $contractLabels[] = $salary->contractLabel;
            }
        }

        if ($contractLabels === [] && in_array('CONTRACTOR', $page->employmentTypes, true)) {
            $contractLabels[] = 'B2B';
        }

        $workModeLabels = [];

        if ($page->workModeLabel !== null) {
            $workModeLabels[] = $page->workModeLabel;
        } elseif ($page->jobLocationType === 'TELECOMMUTE') {
            $workModeLabels[] = 'Remote';
        }

        $seniorityLabels = $page->seniorityLabel === null ? [] : [$page->seniorityLabel];

        if ($seniorityLabels === []) {
            $warnings[] = 'seniority_missing';
        }

        if ($salaries === []) {
            $warnings[] = 'salary_missing';
        }

        $requiredSkills = $this->skillNames($page->requiredSkills);
        $optionalSkills = $this->skillNames($page->optionalSkills);
        $technologies = array_values(array_unique([...$requiredSkills, ...$optionalSkills]));

        $languageLabels = [];

        foreach ($page->languages as $language) {
            $label = trim($language['name'].($language['level'] !== null ? ' '.$language['level'] : ''));

            if ($label !== '' && ! in_array($label, $languageLabels, true)) {
                $languageLabels[] = $label;
            }
        }

        $hintCategory = is_string($listing->reference->hints['category'] ?? null)
            ? trim($listing->reference->hints['category'])
            : null;
        $categoryLabel = $page->categoryLabel ?? ($hintCategory !== '' ? $hintCategory : null);

        return new ListingCandidate(
            sourceCode: $context->sourceCode,
            externalId: $listing->reference->externalId,
            canonicalUrl: $listing->provenance->canonicalUrl,
            title: $page->title,
            companyName: $page->companyName,
            provenance: $listing->provenance,
            locationTexts: $page->locationTexts,
            workModeLabels: $workModeLabels,
            seniorityLabels: $seniorityLabels,
            contractLabels: $contractLabels,
            categoryLabel: $categoryLabel,
            salaries: $salaries,
            technologies: $technologies,
            languageLabels: $languageLabels,
            publishedAt: $this->parseDate($page->datePosted),
            expiresAt: $this->parseDate($page->validThrough),
            description: $context->mayKeepDescription ? $page->description : null,
            descriptionHash: $page->descriptionHash,
            warnings: $warnings,
            technologyRequirements: SkillRequirements::forLabels($technologies, $requiredSkills, $optionalSkills),
        );
    }

    /**
     * Skill names of one section. The per-skill `level` ("Senior", "Regular")
     * is a proficiency, not a requirement, so it is not read here.
     *
     * @param  list<array{name: string, level: ?string}>  $skills
     * @return list<string>
     */
    private function skillNames(array $skills): array
    {
        $names = [];

        foreach ($skills as $skill) {
            $name = trim($skill['name']);

            if ($name !== '' && ! in_array($name, $names, true)) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * Validate JSON-LD salary structures whenever present so malformed values
     * (bad currency, inverted range) fail normalization even if visible cards exist.
     * Returns the first recognized QuantitativeValue `unitText` period if present.
     *
     * @param  list<array<string, mixed>>  $jsonLdSalaries
     *
     * @throws InvalidDomainData
     */
    private function validateJsonLdSalaries(array $jsonLdSalaries): string
    {
        $period = 'unknown';

        foreach ($jsonLdSalaries as $entry) {
            $offer = $this->parseJsonLdSalary($entry);

            if ($period === 'unknown' && $offer->period !== 'unknown') {
                $period = $offer->period;
            }
        }

        return $period;
    }

    /**
     * @return list<SalaryOffer>
     *
     * @throws InvalidDomainData
     */
    private function mapSalaries(ParsedOfferPage $page, string $jsonLdPeriod): array
    {
        if ($page->visibleSalaries !== []) {
            $offers = [];
            $defaultContract = count($page->contractLabels) === 1 ? $page->contractLabels[0] : null;

            foreach ($page->visibleSalaries as $card) {
                $offers[] = $this->parseVisibleSalaryCard($card['amount'], $card['subtitle'], $jsonLdPeriod, $defaultContract);
            }

            return $offers;
        }

        if ($page->jsonLdSalaries === []) {
            return [];
        }

        $defaultContract = count($page->contractLabels) === 1 ? $page->contractLabels[0] : null;
        $offers = [];

        foreach ($page->jsonLdSalaries as $entry) {
            $parsed = $this->parseJsonLdSalary($entry);
            $offers[] = new SalaryOffer(
                minMinor: $parsed->minMinor,
                maxMinor: $parsed->maxMinor,
                currency: $parsed->currency,
                period: $parsed->period,
                taxBasis: $parsed->taxBasis,
                explicit: $parsed->explicit,
                contractLabel: $defaultContract,
            );
        }

        return $offers;
    }

    /**
     * @throws InvalidDomainData
     */
    private function parseVisibleSalaryCard(string $amountText, string $subtitle, string $fallbackPeriod, ?string $defaultContract): SalaryOffer
    {
        $normalizedAmount = MoneyText::squash($amountText);

        if (preg_match('/^(.*?)\s+([A-Za-z]{2,10})$/u', $normalizedAmount, $currencyMatches) !== 1) {
            throw new InvalidDomainData('The salary text has no recognizable currency.', self::SOURCE_CODE, 'salary_currency_invalid');
        }

        $rangeText = trim($currencyMatches[1]);
        $currency = $currencyMatches[2];

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidDomainData('The salary currency is not a valid 3-letter code.', self::SOURCE_CODE, 'salary_currency_invalid');
        }

        [$minMinor, $maxMinor] = $this->parseRangeToMinor($rangeText);
        [$taxBasis, $explicit] = $this->parseTaxBasis($subtitle);
        $period = $this->parsePeriod($subtitle, $fallbackPeriod);
        $contractLabel = $this->parseSalaryContract($subtitle, $defaultContract);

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
     * @return array{0: ?int, 1: ?int}
     *
     * @throws InvalidDomainData
     */
    private function parseRangeToMinor(string $rangeText): array
    {
        [$minText, $maxText] = MoneyText::rangeBounds($rangeText);
        $min = $minText === null ? null : $this->parseDecimalToMinor($minText);
        $max = $maxText === null ? null : $this->parseDecimalToMinor($maxText);

        if ($min !== null && $max !== null && $min > $max) {
            throw new InvalidDomainData('The minimum salary exceeds the maximum salary.', self::SOURCE_CODE, 'salary_range_invalid');
        }

        return [$min, $max];
    }

    /**
     * @throws InvalidDomainData
     */
    private function parseDecimalToMinor(string $value): int
    {
        $compact = MoneyText::compact($value);

        if ($compact === '') {
            throw new InvalidDomainData('The salary amount is empty.', self::SOURCE_CODE, 'salary_amount_missing');
        }

        if (str_starts_with($compact, '-')) {
            throw new InvalidDomainData('The salary amount cannot be negative.', self::SOURCE_CODE, 'salary_range_invalid');
        }

        return MoneyText::decimalToMinor($compact)
            ?? throw new InvalidDomainData('The salary amount cannot be parsed as money.', self::SOURCE_CODE, 'salary_range_invalid');
    }

    /**
     * Just Join IT salary cards name the basis in a subtitle such as "Net per
     * month - B2B", where a bare "VAT" means net plus VAT, so this reader stays
     * board-specific rather than using `MoneyText::taxBasisOf()`.
     *
     * @return array{0: string, 1: bool}
     */
    private function parseTaxBasis(string $subtitle): array
    {
        $lower = mb_strtolower($subtitle);

        if (preg_match('/\bvat\b/u', $lower) === 1) {
            return ['net_plus_vat', true];
        }

        if (preg_match('/\b(?:net|netto)\b/u', $lower) === 1) {
            return ['net', true];
        }

        if (preg_match('/\b(?:gross|brutto)\b/u', $lower) === 1) {
            return ['gross', true];
        }

        return ['unspecified', false];
    }

    private function parsePeriod(string $subtitle, string $fallbackPeriod): string
    {
        $lower = mb_strtolower($subtitle);

        return match (true) {
            preg_match('/\b(?:hour|hours|hr|godz\.?)\b/u', $lower) === 1 => 'hour',
            preg_match('/\b(?:day|days|dzień|dzien)\b/u', $lower) === 1 => 'day',
            preg_match('/\b(?:month|months|mo|mies\.?|miesiąc|miesiac)\b/u', $lower) === 1 => 'month',
            preg_match('/\b(?:year|years|yr|rok|annual)\b/u', $lower) === 1 => 'year',
            default => $fallbackPeriod,
        };
    }

    private function parseSalaryContract(string $subtitle, ?string $defaultContract): ?string
    {
        if (preg_match('/^.+?\s+[-–—]\s+(.+)$/u', $subtitle, $matches) === 1) {
            $label = trim($matches[1]);

            return $label === '' ? $defaultContract : $label;
        }

        return $defaultContract;
    }

    /**
     * @param  array<string, mixed>  $entry
     *
     * @throws InvalidDomainData
     */
    private function parseJsonLdSalary(array $entry): SalaryOffer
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

        $minRaw = $value['minValue'] ?? ($value['value'] ?? null);
        $maxRaw = $value['maxValue'] ?? ($value['value'] ?? null);

        $minMinor = $this->jsonLdNumberToMinor($minRaw);
        $maxMinor = $this->jsonLdNumberToMinor($maxRaw);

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
        );
    }

    /**
     * @throws InvalidDomainData
     */
    private function jsonLdNumberToMinor(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }

        if (is_int($value) || is_string($value)) {
            return $this->parseDecimalToMinor((string) $value);
        }

        if (is_float($value)) {
            if (! is_finite($value)) {
                throw new InvalidDomainData('The JSON-LD salary amount is not finite.', self::SOURCE_CODE, 'salary_range_invalid');
            }

            return $this->parseDecimalToMinor(number_format($value, 2, '.', ''));
        }

        throw new InvalidDomainData('The JSON-LD salary amount has an unsupported type.', self::SOURCE_CODE, 'salary_range_invalid');
    }

    /**
     * @throws InvalidDomainData
     */
    private function parseDate(?string $value): ?DateTimeImmutable
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Throwable $exception) {
            throw new InvalidDomainData('The date value could not be parsed.', self::SOURCE_CODE, 'date_invalid', $exception);
        }
    }
}
