<?php

namespace Tests\Unit\Sources\Parsing;

use App\Modules\Sources\Infrastructure\Parsing\MoneyText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTextTest extends TestCase
{
    /**
     * @return array<string, array{string, ?int}>
     */
    public static function amounts(): array
    {
        return [
            'thousands with NBSP' => ["12\u{00A0}500", 1_250_000],
            'comma decimals' => ['12 500,50', 1_250_050],
            'one decimal' => ['12500.5', 1_250_050],
            'three decimals' => ['12500.505', null],
            'negative' => ['-100', null],
            'thousands shorthand' => ['12.5k', null],
        ];
    }

    #[DataProvider('amounts')]
    public function test_decimal_amounts_become_minor_units(string $amount, ?int $expected): void
    {
        $this->assertSame($expected, MoneyText::decimalToMinor(MoneyText::compact($amount)));
    }

    public function test_million_amounts_become_minor_units(): void
    {
        $this->assertSame(120_000_000, MoneyText::millionsToMinor('1.2M'));
        $this->assertNull(MoneyText::millionsToMinor('1200'));
    }

    /**
     * @return array<string, array{string, array{0: ?string, 1: ?string}}>
     */
    public static function ranges(): array
    {
        return [
            'en dash' => ['10 000 – 15 000', ['10 000', '15 000']],
            'from' => ['od 10 000', ['10 000', null]],
            'up to' => ['up to 15 000', [null, '15 000']],
            'single' => ['12 000', ['12 000', '12 000']],
        ];
    }

    /**
     * @param  array{0: ?string, 1: ?string}  $expected
     */
    #[DataProvider('ranges')]
    public function test_range_text_splits_into_bounds(string $text, array $expected): void
    {
        $this->assertSame($expected, MoneyText::rangeBounds($text));
    }

    public function test_period_and_tax_tokens_are_read(): void
    {
        $this->assertSame('month', MoneyText::periodOfUnit(' mies.'));
        $this->assertSame('hour', MoneyText::periodOfUnit('h'));
        $this->assertSame('unknown', MoneyText::periodOfUnit('week'));
        $this->assertSame('net_plus_vat', MoneyText::taxBasisOf('15 000 zł netto (+ VAT)'));
        $this->assertSame('gross', MoneyText::taxBasisOf('12 000 zł brutto'));
        $this->assertSame('unspecified', MoneyText::taxBasisOf('12 000 zł'));
        $this->assertSame('15 000 zł', MoneyText::withoutTaxTokens('15 000 zł netto (+ VAT)'));
    }
}
