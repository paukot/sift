<?php

namespace App\Modules\Sources\Infrastructure\Adapters\Bulldogjob;

use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\ListingCandidate;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Application\Data\SalaryOffer;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;

/**
 * Converts one inline Bulldogjob `ParsedJobRow` into a validated
 * `ListingCandidate` (integer minor units, inferred monthly period, unspecified
 * tax basis, no publishedAt or description).
 */
final class BulldogjobCandidateMapper
{
    private const SOURCE_CODE = 'bulldogjob';

    private const BASE_URL = 'https://bulldogjob.pl';

    /**
     * @throws InvalidDomainData
     */
    public function map(AcquiredListing $listing, NormalizationContext $context): ListingCandidate
    {
        $row = ParsedJobRow::fromHints($listing->reference->externalId, $listing->data);

        if ($row->fullId === '' || preg_match('/^(\d+)(?:-|$)/', $row->fullId, $idMatch) !== 1) {
            throw new InvalidDomainData('The Bulldogjob entry has no valid numeric id prefix.', self::SOURCE_CODE, 'external_id_missing');
        }

        $warnings = [];

        if ($row->listTruncated) {
            $warnings[] = 'list_page_truncated';
        }

        $contractLabels = $this->contractsOf($row);
        $salaries = $this->salariesOf($row, $contractLabels, $warnings);
        $workModeLabels = $this->workModesOf($row, $warnings);
        $seniorityLabels = $row->experienceLevel === null ? [] : [$row->experienceLevel];

        if ($seniorityLabels === []) {
            $warnings[] = 'seniority_missing';
        }

        $locationTexts = $row->city === '' ? [] : [$row->city];

        return new ListingCandidate(
            sourceCode: $context->sourceCode,
            externalId: $idMatch[1],
            canonicalUrl: self::BASE_URL.'/companies/jobs/'.$row->fullId,
            title: $row->position,
            companyName: $row->companyName,
            provenance: $listing->provenance,
            locationTexts: $locationTexts,
            workModeLabels: $workModeLabels,
            seniorityLabels: $seniorityLabels,
            contractLabels: $contractLabels,
            categoryLabel: null,
            salaries: $salaries,
            technologies: $row->technologyTags,
            languageLabels: [],
            publishedAt: null,
            expiresAt: null,
            description: null,
            descriptionHash: null,
            warnings: $warnings,
        );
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
