<?php

namespace App\Modules\Sources\Infrastructure\Adapters\Bulldogjob;

use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\ListingCandidate;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Application\Data\SalaryOffer;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use App\Modules\Sources\Infrastructure\Parsing\DescriptionText;
use DateTimeImmutable;
use Throwable;

/**
 * Converts the Bulldogjob list hints, with the offer page's fields under
 * `detail` (JobDetailParser), into a validated `ListingCandidate`. Every facet
 * comes from the offer page when it has it (every work mode and city, one
 * salary per contract) and from the list entry otherwise; the list-only
 * warnings (`list_page_truncated`, `work_mode_from_remote_possible`) are
 * raised only for what the offer page did not supply. Amounts are integer
 * minor units; a salary's tax basis is unspecified.
 */
final class BulldogjobCandidateMapper
{
    private const SOURCE_CODE = 'bulldogjob';

    private const BASE_URL = 'https://bulldogjob.pl';

    private const TIMEFRAMES = ['hour' => 'hour', 'day' => 'day', 'month' => 'month', 'year' => 'year'];

    /**
     * @throws InvalidDomainData
     */
    public function map(AcquiredListing $listing, NormalizationContext $context): ListingCandidate
    {
        $row = ParsedJobRow::fromHints($listing->reference->externalId, $listing->data);
        $detail = is_array($listing->data['detail'] ?? null) ? $listing->data['detail'] : [];

        if ($row->fullId === '' || preg_match('/^(\d+)(?:-|$)/', $row->fullId, $idMatch) !== 1) {
            throw new InvalidDomainData('The Bulldogjob entry has no valid numeric id prefix.', self::SOURCE_CODE, 'external_id_missing');
        }

        $warnings = [];

        if ($row->listTruncated && $detail === []) {
            $warnings[] = 'list_page_truncated';
        }

        $contractLabels = $this->detailContracts($detail) ?? $this->contractsOf($row);
        $salaries = $this->detailSalaries($detail);

        if ($salaries === []) {
            $salaries = $this->salariesOf($row, $contractLabels, $warnings);
        }

        $workModeLabels = $this->strings($detail['work_modes'] ?? null) ?: $this->workModesOf($row, $warnings);
        $experienceLevel = is_string($detail['experience_level'] ?? null) ? $detail['experience_level'] : $row->experienceLevel;
        $seniorityLabels = $experienceLevel === null ? [] : [$experienceLevel];

        if ($seniorityLabels === []) {
            $warnings[] = 'seniority_missing';
        }

        $locationTexts = $this->strings($detail['cities'] ?? null) ?: ($row->city === '' ? [] : [$row->city]);
        $description = is_string($detail['description'] ?? null) ? $detail['description'] : null;
        $publishedAt = $this->date($detail['published_at'] ?? null);
        $expiresAt = $this->date($detail['expires_at'] ?? null);

        return new ListingCandidate(
            sourceCode: $context->sourceCode,
            externalId: $idMatch[1],
            canonicalUrl: self::BASE_URL.'/companies/jobs/'.$row->fullId,
            title: is_string($detail['position'] ?? null) ? $detail['position'] : $row->position,
            companyName: $row->companyName,
            provenance: $listing->provenance,
            locationTexts: $locationTexts,
            workModeLabels: $workModeLabels,
            seniorityLabels: $seniorityLabels,
            contractLabels: $contractLabels,
            categoryLabel: null,
            salaries: $salaries,
            technologies: $this->strings($detail['technology_tags'] ?? null) ?: $row->technologyTags,
            languageLabels: [],
            publishedAt: $publishedAt,
            expiresAt: $publishedAt !== null && $expiresAt !== null && $expiresAt < $publishedAt ? null : $expiresAt,
            description: $context->mayKeepDescription ? $description : null,
            descriptionHash: DescriptionText::hash($description),
            warnings: $warnings,
        );
    }

    /**
     * The contract types the offer page flags; null when it says nothing.
     *
     * @param  array<string, mixed>  $detail
     * @return list<string>|null
     */
    private function detailContracts(array $detail): ?array
    {
        $flags = ['contract_b2b' => 'B2B', 'contract_employment' => 'Employment', 'contract_other' => 'Other'];

        if (array_intersect_key($detail, $flags) === []) {
            return null;
        }

        $contracts = [];

        foreach ($flags as $key => $label) {
            if (($detail[$key] ?? false) === true) {
                $contracts[] = $label;
            }
        }

        return $contracts === [] ? null : $contracts;
    }

    /**
     * @param  array<string, mixed>  $detail
     * @return list<SalaryOffer>
     *
     * @throws InvalidDomainData
     */
    private function detailSalaries(array $detail): array
    {
        $salaries = [];

        foreach (is_array($detail['salaries'] ?? null) ? $detail['salaries'] : [] as $entry) {
            if (! is_array($entry) || ! is_string($entry['money'] ?? null) || ! is_string($entry['currency'] ?? null)) {
                continue;
            }

            $currency = strtoupper(trim($entry['currency']));

            if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
                throw new InvalidDomainData('The Bulldogjob salary currency is invalid.', self::SOURCE_CODE, 'salary_currency_invalid');
            }

            [$minMinor, $maxMinor] = $this->parseSalaryMoney($entry['money']);
            $timeframe = is_string($entry['timeframe'] ?? null) ? strtolower($entry['timeframe']) : 'month';

            $salaries[] = new SalaryOffer(
                minMinor: $minMinor,
                maxMinor: $maxMinor,
                currency: $currency,
                period: self::TIMEFRAMES[$timeframe] ?? 'unknown',
                taxBasis: 'unspecified',
                explicit: true,
                contractLabel: is_string($entry['contract'] ?? null) ? $entry['contract'] : null,
            );
        }

        return $salaries;
    }

    private function date(mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return list<string>
     */
    private function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, static fn (mixed $item): bool => is_string($item) && trim($item) !== '')) : [];
    }

    /**
     * @return list<string>
     */
    private function contractsOf(ParsedJobRow $row): array
    {
        $contracts = [];

        if ($row->contractB2b) {
            $contracts[] = 'B2B';
        }

        if ($row->contractEmployment) {
            $contracts[] = 'Employment';
        }

        if ($row->contractOther) {
            $contracts[] = 'Other';
        }

        if ($contracts === [] && $row->employmentType === 'contractor') {
            $contracts[] = 'B2B';
        }

        return $contracts;
    }

    /**
     * @param  list<string>  $warnings
     * @return list<string>
     */
    private function workModesOf(ParsedJobRow $row, array &$warnings): array
    {
        if ($row->remote) {
            return ['Remote'];
        }

        if ($row->remotePossible === true || (is_int($row->remotePossible) && $row->remotePossible > 0)) {
            $warnings[] = 'work_mode_from_remote_possible';

            return ['Hybrid'];
        }

        if ($row->city !== '') {
            return ['On-site'];
        }

        $warnings[] = 'work_mode_unspecified';

        return [];
    }

    /**
     * @param  list<string>  $contractLabels
     * @param  list<string>  $warnings
     * @return list<SalaryOffer>
     *
     * @throws InvalidDomainData
     */
    private function salariesOf(ParsedJobRow $row, array $contractLabels, array &$warnings): array
    {
        if (! $row->showSalary || $row->hiddenBrackets || $row->salaryHidden || $row->salaryMoney === null) {
            $warnings[] = 'salary_missing';

            return [];
        }

        $currency = strtoupper(trim((string) $row->salaryCurrency));

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidDomainData('The Bulldogjob salary currency is invalid.', self::SOURCE_CODE, 'salary_currency_invalid');
        }

        [$minMinor, $maxMinor] = $this->parseSalaryMoney($row->salaryMoney);
        $contractLabel = count($contractLabels) === 1 ? $contractLabels[0] : null;

        return [new SalaryOffer(
            minMinor: $minMinor,
            maxMinor: $maxMinor,
            currency: $currency,
            period: 'month',
            taxBasis: 'unspecified',
            explicit: false,
            contractLabel: $contractLabel,
        )];
    }

    /**
     * @return array{0: ?int, 1: ?int}
     *
     * @throws InvalidDomainData
     */
    private function parseSalaryMoney(string $raw): array
    {
        $normalized = trim((string) preg_replace('/[\p{Z}\s]+/u', ' ', $raw));

        if (preg_match('/^(.+?)\s*[-–—]\s*(.+)$/u', $normalized, $parts) === 1) {
            $min = $this->parseDecimalToMinor($parts[1]);
            $max = $this->parseDecimalToMinor($parts[2]);

            if ($min > $max) {
                throw new InvalidDomainData('The Bulldogjob minimum salary exceeds the maximum salary.', self::SOURCE_CODE, 'salary_range_invalid');
            }

            return [$min, $max];
        }

        if (preg_match('/^(?:from|od)\s+(.+)$/iu', $normalized, $fromMatches) === 1) {
            return [$this->parseDecimalToMinor($fromMatches[1]), null];
        }

        if (preg_match('/^(?:up\s+to|to|do)\s+(.+)$/iu', $normalized, $toMatches) === 1) {
            return [null, $this->parseDecimalToMinor($toMatches[1])];
        }

        $single = $this->parseDecimalToMinor($normalized);

        return [$single, $single];
    }

    /**
     * @throws InvalidDomainData
     */
    private function parseDecimalToMinor(string $value): int
    {
        $compact = (string) preg_replace('/[\p{Z}\s]+/u', '', trim($value));

        if ($compact === '') {
            throw new InvalidDomainData('The Bulldogjob salary amount is empty.', self::SOURCE_CODE, 'salary_amount_missing');
        }

        if (str_starts_with($compact, '-')) {
            throw new InvalidDomainData('The Bulldogjob salary amount cannot be negative.', self::SOURCE_CODE, 'salary_range_invalid');
        }

        if (preg_match('/^(\d+)(?:[.,](\d{1,2}))?$/', $compact, $matches) !== 1) {
            throw new InvalidDomainData('The Bulldogjob salary amount cannot be parsed.', self::SOURCE_CODE, 'salary_range_invalid');
        }

        $whole = (int) $matches[1];
        $fraction = isset($matches[2]) ? (int) str_pad($matches[2], 2, '0', STR_PAD_RIGHT) : 0;

        return ($whole * 100) + $fraction;
    }
}
