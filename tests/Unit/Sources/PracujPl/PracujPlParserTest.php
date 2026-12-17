<?php

namespace Tests\Unit\Sources\PracujPl;

use App\Modules\Sources\Application\Data\SalaryOffer;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use App\Modules\Sources\Domain\Failure\ParseChanged;
use App\Modules\Sources\Infrastructure\Adapters\PracujPl\GroupedOffersParser;
use App\Modules\Sources\Infrastructure\Adapters\PracujPl\PracujPlAdapter;
use App\Modules\Sources\Infrastructure\Adapters\PracujPl\SalaryTextParser;
use App\Modules\Sources\Infrastructure\Parsing\NextDataExtractor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PracujPlParserTest extends TestCase
{
    public function test_next_data_and_grouped_offers_parsers_extract_valid_fixtures(): void
    {
        $html = (string) file_get_contents(__DIR__.'/../../../Fixtures/Sources/pracuj_pl/list-php-page-1.html');
        $pageProps = (new NextDataExtractor(PracujPlAdapter::SOURCE_CODE, 'Pracuj.pl'))->extractPageProps($html);
        $list = (new GroupedOffersParser)->parse($pageProps, currentPage: 1, pagesPerKeyword: 2, keyword: 'php');

        $this->assertCount(4, $list->offers);
        $this->assertSame(4, $list->totalCount);
        $this->assertSame(2, $list->maxPages);
        $this->assertTrue($list->hasNextPage);
        $this->assertFalse($list->truncated);

        $first = $list->offers[0];
        $this->assertSame('9001001', $first->externalId);
        $this->assertSame('Senior PHP / Laravel Developer', $first->jobTitle);
        $this->assertSame('Northwind Tech Sp. z o.o.', $first->companyName);
        $this->assertSame(['Warszawa'], $first->workplaces);
        $this->assertSame(['praca zdalna'], $first->workModes);
        $this->assertSame(['Starszy specjalista (Senior)'], $first->positionLevels);
        $this->assertSame(['kontrakt B2B'], $first->contractTypes);
        $this->assertSame('18 000–24 000 zł netto (+ VAT) / mies.', $first->salaryDisplayText);
        $this->assertSame(['PHP', 'Laravel', 'PostgreSQL'], $first->technologies);
        $this->assertSame('2026-12-10T09:30:00Z', $first->publishedAt);
        $this->assertSame('2027-01-10T09:30:00Z', $first->expiresAt);
        $this->assertSame('https://www.pracuj.pl/praca/senior-php-laravel-developer-warszawa,oferta,9001001', $first->canonicalUrl);

        $second = $list->offers[1];
        $this->assertSame(['Gdańsk', 'Gdynia'], $second->workplaces);
        $this->assertSame(['PHP', 'TypeScript'], $second->technologies);
    }

    public function test_missing_next_data_and_missing_grouped_offers_throw_parse_changed(): void
    {
        $extractor = new NextDataExtractor(PracujPlAdapter::SOURCE_CODE, 'Pracuj.pl');

        try {
            $extractor->extractPageProps('<html><body><div>No next data</div></body></html>');
            $this->fail('Expected ParseChanged.');
        } catch (ParseChanged $failure) {
            $this->assertSame('missing_next_data', $failure->reasonCode);
        }

        try {
            (new GroupedOffersParser)->parse(['dehydratedState' => ['queries' => []]]);
            $this->fail('Expected ParseChanged.');
        } catch (ParseChanged $failure) {
            $this->assertSame('missing_grouped_offers', $failure->reasonCode);
        }
    }

    /**
     * @return array<string, array{0: string, 1: ?int, 2: ?int, 3: string, 4: string, 5: string}>
     */
    public static function validSalaries(): array
    {
        return [
            'net plus vat month' => [
                '18 000–24 000 zł netto (+ VAT) / mies.',
                1_800_000,
                2_400_000,
                'PLN',
                'month',
                'net_plus_vat',
            ],
            'gross month' => [
                '15 000 - 20 000 zł brutto / mies.',
                1_500_000,
                2_000_000,
                'PLN',
                'month',
                'gross',
            ],
            'hourly unspecified' => [
                '120–160 zł / godz.',
                12_000,
                16_000,
                'PLN',
                'hour',
                'unspecified',
            ],
            'open min net month' => [
                'od 16 000 zł netto / mies.',
                1_600_000,
                null,
                'PLN',
                'month',
                'net',
            ],
            'open max gross month' => [
                'do 22 000 zł brutto / mies.',
                null,
                2_200_000,
                'PLN',
                'month',
                'gross',
            ],
            'eur range' => [
                '4 500–5 500 EUR / mies.',
                450_000,
                550_000,
                'EUR',
                'month',
                'unspecified',
            ],
        ];
    }

    #[DataProvider('validSalaries')]
    public function test_salary_text_parser_handles_polish_and_english_formats(
        string $raw,
        ?int $minMinor,
        ?int $maxMinor,
        string $currency,
        string $period,
        string $taxBasis,
    ): void {
        $parsed = (new SalaryTextParser)->parse($raw, 'B2B');

        $this->assertInstanceOf(SalaryOffer::class, $parsed);
        $this->assertSame($minMinor, $parsed->minMinor);
        $this->assertSame($maxMinor, $parsed->maxMinor);
        $this->assertSame($currency, $parsed->currency);
        $this->assertSame($period, $parsed->period);
        $this->assertSame($taxBasis, $parsed->taxBasis);
        $this->assertSame('B2B', $parsed->contractLabel);
    }

    public function test_salary_text_parser_returns_null_on_empty_or_unparseable_and_rejects_inverted_range(): void
    {
        $parser = new SalaryTextParser;

        $this->assertNull($parser->parse(null));
        $this->assertNull($parser->parse('   '));
        $this->assertNull($parser->parse('do negocjacji'));

        $this->expectException(InvalidDomainData::class);
        $parser->parse('25 000–20 000 zł brutto / mies.');
    }
}
