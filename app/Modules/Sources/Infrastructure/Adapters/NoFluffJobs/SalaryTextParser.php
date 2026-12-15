<?php

namespace App\Modules\Sources\Infrastructure\Adapters\NoFluffJobs;

use App\Modules\Sources\Domain\Failure\InvalidDomainData;

/**
 * Decimal-safe parser for No Fluff Jobs salary strings (no floats). Handles
 * NBSP/narrow-NBSP thousands separators, en/em dashes, single amounts, open
 * ranges, `M` multipliers, `/ mies.`, `/ godz.`, `/ dzień`, `/ rok`, and hidden
 * salary labels (which always return null rather than 0).
 */
final class SalaryTextParser
{
    private const SOURCE_CODE = 'no_fluff_jobs';

    /**
     * @throws InvalidDomainData
     */
    public function parse(?string $raw): ?ParsedSalaryText
    {
        if ($raw === null) {
            return null;
        }

        $normalized = trim((string) preg_replace('/[\p{Z}\s]+/u', ' ', $raw));

        if ($normalized === '' || preg_match('/\d/u', $normalized) !== 1) {
            return null;
        }

        $period = 'unknown';
        $amountAndCurrency = $normalized;

        if (preg_match('/^(.*?)\s*\/\s*(.+)$/u', $normalized, $unitMatch) === 1) {
            $amountAndCurrency = trim($unitMatch[1]);
            $period = $this->parsePeriod($unitMatch[2]);
        }

        if (preg_match('/^(.*?)\s+([A-Za-z]{2,10})$/u', $amountAndCurrency, $currencyMatch) !== 1) {
            throw new InvalidDomainData('The salary text has no recognizable currency.', self::SOURCE_CODE, 'salary_currency_invalid');
        }

        $rangeText = trim($currencyMatch[1]);
        $currency = $currencyMatch[2];

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidDomainData('The salary currency is not a valid ISO 4217 code.', self::SOURCE_CODE, 'salary_currency_invalid');
        }

        [$minMinor, $maxMinor] = $this->parseRange($rangeText);

        return new ParsedSalaryText($minMinor, $maxMinor, $currency, $period);
    }

    private function parsePeriod(string $rawUnit): string
    {
        $unit = mb_strtolower(trim($rawUnit));

        return match (true) {
            str_starts_with($unit, 'mies'),
            str_starts_with($unit, 'mo') => 'month',
            str_starts_with($unit, 'godz'),
            str_starts_with($unit, 'hour'),
            $unit === 'h',
            str_starts_with($unit, 'hr') => 'hour',
            str_starts_with($unit, 'dzie'),
            str_starts_with($unit, 'day') => 'day',
            str_starts_with($unit, 'rok'),
            str_starts_with($unit, 'year'),
            str_starts_with($unit, 'yr') => 'year',
            default => 'unknown',
        };
    }

    /**
     * @return array{0: ?int, 1: ?int}
     *
     * @throws InvalidDomainData
     */
    private function parseRange(string $rangeText): array
    {
        if (preg_match('/^(.+?)\s*[-–—]\s*(.+)$/u', $rangeText, $parts) === 1) {
            $min = $this->parseAmountToMinor($parts[1]);
            $max = $this->parseAmountToMinor($parts[2]);

            if ($min > $max) {
                throw new InvalidDomainData('The minimum salary exceeds the maximum salary.', self::SOURCE_CODE, 'salary_range_invalid');
            }

            return [$min, $max];
        }

        if (preg_match('/^(?:from|od)\s+(.+)$/iu', $rangeText, $fromMatches) === 1) {
            return [$this->parseAmountToMinor($fromMatches[1]), null];
        }

        if (preg_match('/^(?:up\s+to|to|do)\s+(.+)$/iu', $rangeText, $toMatches) === 1) {
            return [null, $this->parseAmountToMinor($toMatches[1])];
        }

        $single = $this->parseAmountToMinor($rangeText);

        return [$single, $single];
    }

    /**
     * @throws InvalidDomainData
     */
    private function parseAmountToMinor(string $raw): int
    {
        $compact = (string) preg_replace('/[\p{Z}\s]+/u', '', trim($raw));

        if ($compact === '') {
            throw new InvalidDomainData('The salary amount is empty.', self::SOURCE_CODE, 'salary_amount_missing');
        }

        if (str_starts_with($compact, '-')) {
            throw new InvalidDomainData('The salary amount cannot be negative.', self::SOURCE_CODE, 'salary_range_invalid');
        }

        if (preg_match('/^(\d+)(?:[.,](\d{1,6}))?m$/i', $compact, $millionMatches) === 1) {
            $whole = (int) $millionMatches[1];
            $fraction = str_pad($millionMatches[2] ?? '', 8, '0', STR_PAD_RIGHT);

            return ($whole * 100_000_000) + (int) substr($fraction, 0, 8);
        }

        if (preg_match('/^(\d+)(?:[.,](\d{1,2}))?$/', $compact, $matches) !== 1) {
            throw new InvalidDomainData('The salary amount cannot be parsed as money.', self::SOURCE_CODE, 'salary_range_invalid');
        }

        $whole = (int) $matches[1];
        $fraction = isset($matches[2]) ? (int) str_pad($matches[2], 2, '0', STR_PAD_RIGHT) : 0;

        return ($whole * 100) + $fraction;
    }
}
