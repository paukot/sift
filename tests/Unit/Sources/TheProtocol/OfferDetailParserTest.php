<?php

namespace Tests\Unit\Sources\TheProtocol;

use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\AcquisitionProvenance;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use App\Modules\Sources\Domain\Failure\ParseChanged;
use App\Modules\Sources\Infrastructure\Adapters\TheProtocol\OfferDetailParser;
use App\Modules\Sources\Infrastructure\Adapters\TheProtocol\TheProtocolCandidateMapper;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class OfferDetailParserTest extends TestCase
{
    private function fixture(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3).'/Fixtures/Sources/the_protocol/'.$name);
    }

    private function acquired(string $html, string $id = '11111111-1111-1111-1111-111111111111'): AcquiredListing
    {
        $url = 'https://theprotocol.it/szczegoly/praca/sample-offer,oferta,'.$id;
        $detail = (new OfferDetailParser)->parse($html);

        return new AcquiredListing(
            reference: new ListingReference('the_protocol', $id, $url),
            provenance: new AcquisitionProvenance('the_protocol', $url, new DateTimeImmutable('2026-12-11T10:00:00Z'), 1, '1.0.0', hash('sha256', $html)),
            data: $detail->toArray(),
            rawBody: $html,
            httpStatus: 200,
            contentType: 'text/html',
        );
    }

    private function context(): NormalizationContext
    {
        return new NormalizationContext('the_protocol', 1, '1.0.0', new DateTimeImmutable('2026-12-11T10:00:00Z'));
    }

    public function test_it_parses_and_maps_json_ld_plus_next_data_and_keeps_the_description_only_with_consent(): void
    {
        $acquired = $this->acquired($this->fixture('offer-php-full.html'));
        $candidate = (new TheProtocolCandidateMapper)->map($acquired, $this->context());

        $this->assertSame('Senior PHP / Laravel Developer', $candidate->title);
        $this->assertSame('Example Cloud Sp. z o.o.', $candidate->companyName);
        $this->assertSame(hash('sha256', 'Build modular Laravel services with PostgreSQL and Redis.'), $candidate->descriptionHash);
        $this->assertSame(['B2B'], $candidate->contractLabels);
        $this->assertSame(['hybrid'], $candidate->workModeLabels);
        $this->assertSame(['senior'], $candidate->seniorityLabels);
        $this->assertSame(['PHP', 'Laravel', 'PostgreSQL'], $candidate->technologies);
        $this->assertSame(['PHP' => 'required', 'Laravel' => 'required', 'PostgreSQL' => 'optional'], $candidate->technologyRequirements);
        $this->assertSame(['Warszawa'], $candidate->locationTexts);
        $this->assertCount(1, $candidate->salaries);
        $this->assertSame(1800000, $candidate->salaries[0]->minMinor);
        $this->assertSame(2400000, $candidate->salaries[0]->maxMinor);
        $this->assertSame('PLN', $candidate->salaries[0]->currency);
        $this->assertSame('month', $candidate->salaries[0]->period);
        $this->assertSame('net_plus_vat', $candidate->salaries[0]->taxBasis);
        $this->assertSame([], $candidate->warnings);
        $this->assertNull($candidate->description);

        $withConsent = (new TheProtocolCandidateMapper)->map($acquired, new NormalizationContext('the_protocol', 1, '1.0.0', new DateTimeImmutable('2026-12-11T10:00:00Z'), mayKeepDescription: true));
        $this->assertSame('Build modular Laravel services with PostgreSQL and Redis.', $withConsent->description);
        $this->assertSame($candidate->descriptionHash, $withConsent->descriptionHash);
    }

    /**
     * Live offers since December 2026 name the currency by its symbol under
     * `currencyCode` and the tax basis in Polish under `kindCode`; they once
     * quarantined every salaried offer as `salary_currency_invalid`.
     */
    public function test_it_maps_the_current_contract_salary_shape_with_a_currency_symbol(): void
    {
        $html = str_replace(
            ['"currency": "PLN"', '"timeUnit": {"shortForm": "m"}', '"kindName": "net (+ VAT)"'],
            ['"currencyCode": "zł"', '"timeUnitId": 1, "timeUnit": {"id": 1, "shortForm": "godz.", "longForm": "godzinowo"}', '"kindCode": "netto (+ VAT)"'],
            $this->fixture('offer-php-full.html'),
        );
        $this->assertStringContainsString('"currencyCode": "zł"', $html, 'The fixture must carry the current shape.');

        $candidate = (new TheProtocolCandidateMapper)->map($this->acquired($html), $this->context());

        $this->assertCount(1, $candidate->salaries);
        $this->assertSame('PLN', $candidate->salaries[0]->currency);
        $this->assertSame(1800000, $candidate->salaries[0]->minMinor);
        $this->assertSame(2400000, $candidate->salaries[0]->maxMinor);
        $this->assertSame('hour', $candidate->salaries[0]->period);
        $this->assertSame('net_plus_vat', $candidate->salaries[0]->taxBasis);
        $this->assertSame('B2B', $candidate->salaries[0]->contractLabel);
    }

    public function test_an_unknown_currency_symbol_is_still_rejected(): void
    {
        $html = str_replace('"currency": "PLN"', '"currencyCode": "¤"', $this->fixture('offer-php-full.html'));

        try {
            (new TheProtocolCandidateMapper)->map($this->acquired($html), $this->context());
            $this->fail('Expected InvalidDomainData for an unknown currency.');
        } catch (InvalidDomainData $failure) {
            $this->assertSame('salary_currency_invalid', $failure->reasonCode);
        }
    }

    public function test_it_degrades_gracefully_with_warning_when_next_data_is_absent(): void
    {
        $acquired = $this->acquired($this->fixture('offer-qa-jsonld-only.html'), '22222222-2222-2222-2222-222222222222');
        $candidate = (new TheProtocolCandidateMapper)->map($acquired, $this->context());

        $this->assertSame('QA Playwright Engineer', $candidate->title);
        $this->assertSame('Nordic QA Studio', $candidate->companyName);
        $this->assertSame(['Kraków'], $candidate->locationTexts);
        $this->assertSame(['B2B'], $candidate->contractLabels);
        $this->assertSame(1400000, $candidate->salaries[0]->minMinor);
        $this->assertSame(1800000, $candidate->salaries[0]->maxMinor);
        $this->assertSame('month', $candidate->salaries[0]->period);
        $this->assertContains('next_data_missing', $candidate->warnings);
        $this->assertContains('seniority_missing', $candidate->warnings);
    }

    public function test_it_fails_loudly_when_json_ld_job_posting_is_missing(): void
    {
        $this->expectException(ParseChanged::class);

        (new OfferDetailParser)->parse($this->fixture('offer-changed-missing-jsonld.html'));
    }

    public function test_mapper_rejects_inverted_json_ld_salary_range(): void
    {
        $acquired = $this->acquired($this->fixture('offer-bad-salary.html'), '33333333-3333-3333-3333-333333333333');

        try {
            (new TheProtocolCandidateMapper)->map($acquired, $this->context());
            $this->fail('Expected InvalidDomainData on inverted range.');
        } catch (InvalidDomainData $failure) {
            $this->assertSame('salary_range_invalid', $failure->reasonCode);
        }
    }
}
