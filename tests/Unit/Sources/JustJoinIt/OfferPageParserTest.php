<?php

namespace Tests\Unit\Sources\JustJoinIt;

use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\AcquisitionProvenance;
use App\Modules\Sources\Application\Data\ListingCandidate;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use App\Modules\Sources\Domain\Failure\ParseChanged;
use App\Modules\Sources\Domain\ListingUnavailable;
use App\Modules\Sources\Infrastructure\Adapters\JustJoinIt\JustJoinItCandidateMapper;
use App\Modules\Sources\Infrastructure\Adapters\JustJoinIt\OfferPageParser;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class OfferPageParserTest extends TestCase
{
    private function fixture(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3).'/Fixtures/Sources/just_join_it/'.$name);
    }

    /**
     * @param  array<string, mixed>  $hints
     */
    private function normalizeFixture(string $fixture, string $slug, array $hints = []): ListingCandidate
    {
        $parsed = (new OfferPageParser)->parse($this->fixture($fixture));
        $url = 'https://justjoin.it/job-offer/'.$slug;
        $acquired = new AcquiredListing(
            reference: new ListingReference('just_join_it', $slug, $url, $hints),
            provenance: new AcquisitionProvenance(
                sourceCode: 'just_join_it',
                canonicalUrl: $url,
                acquiredAt: new DateTimeImmutable('2026-12-11T12:00:00Z'),
                policyVersion: 1,
                adapterVersion: '1.0.0',
                contentHash: hash('sha256', $fixture),
            ),
            data: $parsed->toArray(),
            httpStatus: 200,
        );

        return (new JustJoinItCandidateMapper)->map($acquired, new NormalizationContext(
            sourceCode: 'just_join_it',
            policyVersion: 1,
            parserVersion: '1.0.0',
            normalizedAt: new DateTimeImmutable('2026-12-11T12:00:00Z'),
            mayKeepDescription: false,
        ));
    }

    public function test_it_parses_and_maps_offer_with_b2b_hourly_salary(): void
    {
        $candidate = $this->normalizeFixture('offer-with-salary.html', 'northwind-software-drupal-php-engineer-warszawa-php');

        $this->assertSame('Drupal PHP Engineer', $candidate->title);
        $this->assertSame('Northwind Software', $candidate->companyName);
        $this->assertSame('PHP', $candidate->categoryLabel);
        $this->assertSame(['Warszawa'], $candidate->locationTexts);
        $this->assertSame(['Remote'], $candidate->workModeLabels);
        $this->assertSame(['Mid'], $candidate->seniorityLabels);
        $this->assertSame(['B2B'], $candidate->contractLabels);
        $this->assertSame(['Drupal', 'PHP', 'PostgreSQL'], $candidate->technologies);
        $this->assertSame(['Polish B2'], $candidate->languageLabels);
        $this->assertSame('2026-12-08T10:00:00Z', $candidate->publishedAt?->format('Y-m-d\TH:i:s\Z'));
        $this->assertSame('2027-01-08T23:59:59Z', $candidate->expiresAt?->format('Y-m-d\TH:i:s\Z'));
        $this->assertNull($candidate->description);
        $this->assertNotNull($candidate->descriptionHash);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $candidate->descriptionHash);

        $this->assertCount(1, $candidate->salaries);
        $salary = $candidate->salaries[0];
        $this->assertSame(10000, $salary->minMinor);
        $this->assertSame(12000, $salary->maxMinor);
        $this->assertSame('PLN', $salary->currency);
        $this->assertSame('hour', $salary->period);
        $this->assertSame('net', $salary->taxBasis);
        $this->assertTrue($salary->explicit);
        $this->assertSame('B2B', $salary->contractLabel);
    }

    public function test_it_parses_and_maps_offer_without_salary(): void
    {
        $candidate = $this->normalizeFixture('offer-without-salary.html', 'example-corp-react-developer-k-m--warszawa-javascript');

        $this->assertSame('React Developer (She/He/They)', $candidate->title);
        $this->assertSame('Example Corp', $candidate->companyName);
        $this->assertSame('JavaScript', $candidate->categoryLabel);
        $this->assertSame(['Warszawa', '+1'], $candidate->locationTexts);
        $this->assertSame(['Hybrid'], $candidate->workModeLabels);
        $this->assertSame(['Mid'], $candidate->seniorityLabels);
        $this->assertSame(['Permanent'], $candidate->contractLabels);
        $this->assertSame(['TypeScript', 'React'], $candidate->technologies);
        $this->assertSame(['English B2', 'Polish B2'], $candidate->languageLabels);
        $this->assertSame([], $candidate->salaries);
        $this->assertContains('salary_missing', $candidate->warnings);
        $this->assertNull($candidate->description);
    }

    public function test_it_parses_multiple_salary_cards_and_optional_skills(): void
    {
        $candidate = $this->normalizeFixture('offer-multi-contract.html', 'example-qa-senior-playwright-engineer-k-m--krakow-testing-38beb5a5');

        $this->assertSame('Senior Playwright Engineer', $candidate->title);
        $this->assertSame(['Office'], $candidate->workModeLabels);
        $this->assertSame(['Senior'], $candidate->seniorityLabels);
        $this->assertSame(['B2B', 'Permanent'], $candidate->contractLabels);
        $this->assertSame(['Playwright', 'TypeScript', 'Docker'], $candidate->technologies);
        $this->assertSame(['Playwright' => 'required', 'TypeScript' => 'required', 'Docker' => 'optional'], $candidate->technologyRequirements);
        $this->assertCount(2, $candidate->salaries);

        $this->assertSame(12000, $candidate->salaries[0]->minMinor);
        $this->assertSame(15000, $candidate->salaries[0]->maxMinor);
        $this->assertSame('hour', $candidate->salaries[0]->period);
        $this->assertSame('net_plus_vat', $candidate->salaries[0]->taxBasis);
        $this->assertTrue($candidate->salaries[0]->explicit);
        $this->assertSame('B2B', $candidate->salaries[0]->contractLabel);

        $this->assertSame(1800000, $candidate->salaries[1]->minMinor);
        $this->assertSame(2200000, $candidate->salaries[1]->maxMinor);
        $this->assertSame('month', $candidate->salaries[1]->period);
        $this->assertSame('gross', $candidate->salaries[1]->taxBasis);
        $this->assertTrue($candidate->salaries[1]->explicit);
        $this->assertSame('Permanent', $candidate->salaries[1]->contractLabel);
    }

    public function test_missing_jsonld_fails_with_parse_changed(): void
    {
        try {
            (new OfferPageParser)->parse($this->fixture('offer-missing-jsonld.html'));
            $this->fail('Expected ParseChanged.');
        } catch (ParseChanged $failure) {
            $this->assertSame('missing_json_ld', $failure->reasonCode);
        }
    }

    public function test_expired_offer_without_jsonld_is_unavailable_not_a_parse_failure(): void
    {
        try {
            (new OfferPageParser)->parse($this->fixture('offer-expired.html'));
            $this->fail('Expected ListingUnavailable.');
        } catch (ListingUnavailable $unavailable) {
            $this->assertSame(410, $unavailable->httpStatus);
            $this->assertSame('just_join_it', $unavailable->sourceCode);
        }
    }

    public function test_inactive_offer_is_unavailable_even_when_it_still_has_jsonld(): void
    {
        $html = str_replace(
            '</head>',
            '<script>self.__next_f.push([1,"2f:[{\\"offer\\":{\\"title\\":\\"x\\",\\"isOfferActive\\":false}}]"])</script></head>',
            $this->fixture('offer-with-salary.html'),
        );

        $this->expectException(ListingUnavailable::class);

        (new OfferPageParser)->parse($html);
    }

    public function test_active_offer_without_jsonld_parses_from_the_flight_payload(): void
    {
        $fromPayload = (new OfferPageParser)->parse($this->fixture('offer-no-jsonld-active.html'))->toArray();
        $fromJsonLd = (new OfferPageParser)->parse($this->fixture('offer-with-salary.html'))->toArray();

        $this->assertStringContainsString('Zażółć gęślą jaźń.', (string) $fromPayload['description']);
        $this->assertSame([], $fromPayload['json_ld_salaries']);

        $this->assertSame([['name' => 'Docker', 'level' => null]], $fromPayload['optional_skills']);

        $ignored = ['json_ld_salaries', 'description', 'description_hash', 'optional_skills'];

        $this->assertSame(
            array_diff_key($fromJsonLd, array_flip($ignored)),
            array_diff_key($fromPayload, array_flip($ignored)),
        );
        $this->assertSame('2026-12-08T10:00:00.123456Z', $fromPayload['date_posted']);
        $this->assertSame('2027-01-08T23:59:59.999Z', $fromPayload['valid_through']);
        $this->assertSame('TELECOMMUTE', $fromPayload['job_location_type']);
        $this->assertSame(['FULL_TIME', 'CONTRACTOR'], $fromPayload['employment_types']);
    }

    public function test_active_offer_without_jsonld_maps_salary_from_the_visible_cards(): void
    {
        $candidate = $this->normalizeFixture('offer-no-jsonld-active.html', 'northwind-software-drupal-php-engineer-warszawa-php');

        $this->assertCount(1, $candidate->salaries);
        $this->assertSame(10000, $candidate->salaries[0]->minMinor);
        $this->assertSame('PLN', $candidate->salaries[0]->currency);
        $this->assertSame('hour', $candidate->salaries[0]->period);
        $this->assertSame(['Warszawa'], $candidate->locationTexts);
        $this->assertSame(['Remote'], $candidate->workModeLabels);
    }

    public function test_skills_come_from_the_flight_payload_when_the_markup_has_none(): void
    {
        $html = str_replace(
            ['offer-details-required-skill', 'offer-details-nice-to-have-skill'],
            ['markup-changed-required', 'markup-changed-optional'],
            $this->fixture('offer-no-jsonld-active.html'),
        );

        $parsed = (new OfferPageParser)->parse($html);

        $this->assertSame(['Drupal', 'PHP', 'PostgreSQL'], array_column($parsed->requiredSkills, 'name'));
        $this->assertSame(['Docker'], array_column($parsed->optionalSkills, 'name'));
        $this->assertNull($parsed->requiredSkills[0]['level']);
    }

    public function test_inverted_salary_fails_with_invalid_domain_data(): void
    {
        try {
            $this->normalizeFixture('offer-bad-salary.html', 'codex-labs-backend-php-developer-gdansk-php-caf9881e');
            $this->fail('Expected InvalidDomainData.');
        } catch (InvalidDomainData $failure) {
            $this->assertSame('salary_range_invalid', $failure->reasonCode);
        }
    }

    public function test_it_handles_open_ended_visible_salaries_and_jsonld_fallback(): void
    {
        $openRangeHtml = str_replace(
            ['100 - 120 PLN', 'Net per hour - B2B'],
            ['From 15 000 PLN', 'Gross per month - Permanent'],
            $this->fixture('offer-with-salary.html'),
        );
        $parsedOpen = (new OfferPageParser)->parse($openRangeHtml);
        $url = 'https://justjoin.it/job-offer/northwind-software-drupal-php-engineer-warszawa-php';
        $openCandidate = (new JustJoinItCandidateMapper)->map(
            new AcquiredListing(
                new ListingReference('just_join_it', 'northwind-software-drupal-php-engineer-warszawa-php', $url),
                new AcquisitionProvenance('just_join_it', $url, new DateTimeImmutable('2026-12-11T12:00:00Z'), 1, '1.0.0', hash('sha256', 'open')),
                $parsedOpen->toArray(),
            ),
            new NormalizationContext('just_join_it', 1, '1.0.0', new DateTimeImmutable('2026-12-11T12:00:00Z'), false),
        );

        $this->assertSame(1500000, $openCandidate->salaries[0]->minMinor);
        $this->assertNull($openCandidate->salaries[0]->maxMinor);
        $this->assertSame('month', $openCandidate->salaries[0]->period);
        $this->assertSame('gross', $openCandidate->salaries[0]->taxBasis);
        $this->assertTrue($openCandidate->salaries[0]->explicit);
        $this->assertSame('Permanent', $openCandidate->salaries[0]->contractLabel);

        // Remove visible salary card while keeping JSON-LD baseSalary: falls back to non-explicit JSON-LD offer.
        $jsonLdOnlyHtml = str_replace(
            "<span>100 - 120 PLN</span>\n            <span>Net per hour - B2B</span>",
            '',
            $this->fixture('offer-with-salary.html'),
        );
        $parsedJsonOnly = (new OfferPageParser)->parse($jsonLdOnlyHtml);
        $jsonCandidate = (new JustJoinItCandidateMapper)->map(
            new AcquiredListing(
                new ListingReference('just_join_it', 'northwind-software-drupal-php-engineer-warszawa-php', $url),
                new AcquisitionProvenance('just_join_it', $url, new DateTimeImmutable('2026-12-11T12:00:00Z'), 1, '1.0.0', hash('sha256', 'json')),
                $parsedJsonOnly->toArray(),
            ),
            new NormalizationContext('just_join_it', 1, '1.0.0', new DateTimeImmutable('2026-12-11T12:00:00Z'), false),
        );

        $this->assertCount(1, $jsonCandidate->salaries);
        $this->assertSame(10000, $jsonCandidate->salaries[0]->minMinor);
        $this->assertSame(12000, $jsonCandidate->salaries[0]->maxMinor);
        $this->assertSame('hour', $jsonCandidate->salaries[0]->period);
        $this->assertSame('unspecified', $jsonCandidate->salaries[0]->taxBasis);
        $this->assertFalse($jsonCandidate->salaries[0]->explicit);
    }

    public function test_unparseable_date_fails_with_invalid_domain_data(): void
    {
        $badDateHtml = str_replace('2026-12-08T10:00:00.123456Z', 'not-a-date', $this->fixture('offer-with-salary.html'));
        $parsed = (new OfferPageParser)->parse($badDateHtml);
        $url = 'https://justjoin.it/job-offer/northwind-software-drupal-php-engineer-warszawa-php';

        try {
            (new JustJoinItCandidateMapper)->map(
                new AcquiredListing(
                    new ListingReference('just_join_it', 'northwind-software-drupal-php-engineer-warszawa-php', $url),
                    new AcquisitionProvenance('just_join_it', $url, new DateTimeImmutable('2026-12-11T12:00:00Z'), 1, '1.0.0', hash('sha256', 'bad-date')),
                    $parsed->toArray(),
                ),
                new NormalizationContext('just_join_it', 1, '1.0.0', new DateTimeImmutable('2026-12-11T12:00:00Z'), false),
            );
            $this->fail('Expected InvalidDomainData.');
        } catch (InvalidDomainData $failure) {
            $this->assertSame('date_invalid', $failure->reasonCode);
        }
    }
}
