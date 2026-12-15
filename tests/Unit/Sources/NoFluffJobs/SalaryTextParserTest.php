<?php

namespace Tests\Unit\Sources\NoFluffJobs;

use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use App\Modules\Sources\Infrastructure\Adapters\NoFluffJobs\SalaryTextParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SalaryTextParserTest extends TestCase
{
    /**
     * @return array<string, array{string, int, int, string, string}>
     */
    public static function validSalaries(): array
    {
        return [
            'monthly PLN with NBSP and en-dash' => ["23\u{00A0}000 – 32\u{00A0}000 PLN / mies.", 2300000, 3200000, 'PLN', 'month'],
            'single monthly PLN amount' => ["20\u{00A0}000 PLN / mies.", 2000000, 2000000, 'PLN', 'month'],
            'single PLN without period unit' => ['25 000 PLN', 2500000, 2500000, 'PLN', 'unknown'],
            'hourly PLN range' => ['120 – 160 PLN / godz.', 12000, 16000, 'PLN', 'hour'],
            'daily PLN range' => ["1\u{00A0}200 – 1\u{00A0}500 PLN / dzień", 120000, 150000, 'PLN', 'day'],
            'monthly EUR range' => ["5\u{00A0}500 – 6\u{00A0}800 EUR / mies.", 550000, 680000, 'EUR', 'month'],
            'annual USD range' => ['90 000 – 110 000 USD / rok', 9000000, 11000000, 'USD', 'year'],
            'monthly GBP range' => ['4 500 – 5 500 GBP / mies.', 450000, 550000, 'GBP', 'month'],
            'monthly CHF range' => ['8 000 – 9 500 CHF / mies.', 800000, 950000, 'CHF', 'month'],
            'HUF with M multiplier' => ['1M – 1.2M HUF / mies.', 100000000, 120000000, 'HUF', 'month'],
        ];
    }

    #[DataProvider('validSalaries')]
    public function test_it_parses_salary_ranges_into_integer_minor_units(
        string $raw,
        int $expectedMin,
        int $expectedMax,
        string $expectedCurrency,
        string $expectedPeriod,
    ): void {
        $parsed = (new SalaryTextParser)->parse($raw);

        $this->assertNotNull($parsed);
        $this->assertSame($expectedMin, $parsed->minMinor);
        $this->assertSame($expectedMax, $parsed->maxMinor);
        $this->assertSame($expectedCurrency, $parsed->currency);
        $this->assertSame($expectedPeriod, $parsed->period);
    }

    public function test_open_ended_range_parses_with_null_bound(): void
    {
        $parsed = (new SalaryTextParser)->parse("Od 15\u{00A0}000 PLN / mies.");

        $this->assertNotNull($parsed);
        $this->assertSame(1500000, $parsed->minMinor);
        $this->assertNull($parsed->maxMinor);
        $this->assertSame('PLN', $parsed->currency);
        $this->assertSame('month', $parsed->period);
    }

    /**
     * @return array<string, array{?string}>
     */
    public static function hiddenSalaries(): array
    {
        return [
            'null' => [null],
            'empty' => ['   '],
            'last interview po' => ['Zarobki po ostatniej rozmowie'],
            'last interview na' => ['Zarobki na ostatniej rozmowie'],
            'first interview' => ['Zarobki na pierwszej rozmowie'],
            'check salary CTA' => ["Sprawdź\u{00A0}zarobki"],
        ];
    }

    #[DataProvider('hiddenSalaries')]
    public function test_hidden_or_non_numeric_salaries_return_null_never_zero(?string $raw): void
    {
        $this->assertNull((new SalaryTextParser)->parse($raw));
    }

    public function test_inverted_salary_range_throws_invalid_domain_data(): void
    {
        try {
            (new SalaryTextParser)->parse('30 000 – 20 000 PLN / mies.');
            $this->fail('Expected InvalidDomainData.');
        } catch (InvalidDomainData $failure) {
            $this->assertSame('salary_range_invalid', $failure->reasonCode);
        }
    }

    public function test_invalid_currency_on_numeric_salary_throws_invalid_domain_data(): void
    {
        try {
            (new SalaryTextParser)->parse('20 000 ZZ / mies.');
            $this->fail('Expected InvalidDomainData.');
        } catch (InvalidDomainData $failure) {
            $this->assertSame('salary_currency_invalid', $failure->reasonCode);
        }
    }
}
