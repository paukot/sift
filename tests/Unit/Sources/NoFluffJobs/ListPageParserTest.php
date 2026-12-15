<?php

namespace Tests\Unit\Sources\NoFluffJobs;

use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\AcquisitionProvenance;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use App\Modules\Sources\Domain\Failure\ParseChanged;
use App\Modules\Sources\Infrastructure\Adapters\NoFluffJobs\ListPageParser;
use App\Modules\Sources\Infrastructure\Adapters\NoFluffJobs\NoFluffJobsCandidateMapper;
use App\Modules\Sources\Infrastructure\Adapters\NoFluffJobs\SalaryTextParser;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class ListPageParserTest extends TestCase
{
    private function fixture(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3).'/Fixtures/Sources/no_fluff_jobs/'.$name);
    }

    public function test_it_parses_result_sections_and_excludes_recommendations(): void
    {
        $cards = (new ListPageParser)->parse($this->fixture('list-page-1.html'), 'php');

        $this->assertCount(5, $cards);
        $ids = array_map(static fn ($card): string => $card->externalId, $cards);
        $this->assertNotContains('recommended-java-offer-never-stored', $ids);

        $first = $cards[0];
        $this->assertSame('Senior PHP Developer', $first->title);
        $this->assertSame('Northwind Software', $first->company);
        $this->assertSame('B2B', $first->contract);
        $this->assertSame('Backend', $first->category);
        $this->assertSame(['PHP', 'Symfony', 'Docker'], $first->technologies);
        $this->assertSame('Zdalnie', $first->locationText);
        $this->assertSame('Zdalnie', $first->workModeMarker);
        $this->assertTrue($first->isNew);

        $second = $cards[1];
        $this->assertSame('Warszawa +2', $second->locationText);
        $this->assertSame('Hybrydowo', $second->workModeMarker);

        $third = $cards[2];
        $this->assertSame('Zabrze', $third->locationText);
        $this->assertNull($third->workModeMarker);
    }

    public function test_mapper_maps_inferred_tax_basis_hidden_salary_as_empty_and_quarantines_missing_company(): void
    {
        $cards = (new ListPageParser)->parse($this->fixture('list-page-1.html'), 'php');
        $mapper = new NoFluffJobsCandidateMapper(new SalaryTextParser);
        $context = new NormalizationContext('no_fluff_jobs', 1, '1.0.0', new DateTimeImmutable('2026-12-11T12:00:00Z'));

        $normalize = static function ($card) use ($mapper, $context) {
            $ref = new ListingReference('no_fluff_jobs', $card->externalId, $card->url, $card->toHints());
            $acquired = new AcquiredListing(
                $ref,
                new AcquisitionProvenance('no_fluff_jobs', $card->url, new DateTimeImmutable('2026-12-11T12:00:00Z'), 1, '1.0.0', hash('sha256', $card->externalId)),
                $card->toHints(),
            );

            return $mapper->map($acquired, $context);
        };

        $b2b = $normalize($cards[0]);
        $this->assertCount(1, $b2b->salaries);
        $this->assertSame(2300000, $b2b->salaries[0]->minMinor);
        $this->assertSame(3200000, $b2b->salaries[0]->maxMinor);
        $this->assertSame('month', $b2b->salaries[0]->period);
        $this->assertSame('net', $b2b->salaries[0]->taxBasis);
        $this->assertFalse($b2b->salaries[0]->explicit);
        $this->assertNull($b2b->publishedAt);

        $uop = $normalize($cards[2]);
        $this->assertCount(1, $uop->salaries);
        $this->assertSame('gross', $uop->salaries[0]->taxBasis);
        $this->assertFalse($uop->salaries[0]->explicit);
        $this->assertSame([], $uop->workModeLabels);
        $this->assertContains('work_mode_unspecified', $uop->warnings);
        $this->assertContains('seniority_not_in_title', $uop->warnings);

        $hidden = $normalize($cards[3]);
        $this->assertSame([], $hidden->salaries);
        $this->assertContains('salary_missing', $hidden->warnings);

        try {
            $normalize($cards[4]);
            $this->fail('Expected card missing company to throw InvalidDomainData.');
        } catch (InvalidDomainData $failure) {
            $this->assertSame('company_missing', $failure->reasonCode);
        }
    }

    public function test_empty_results_page_returns_no_cards_and_changed_layout_throws_parse_changed(): void
    {
        $parser = new ListPageParser;

        $this->assertSame([], $parser->parse($this->fixture('list-empty.html'), 'php'));

        try {
            $parser->parse($this->fixture('list-structure-changed.html'), 'php');
            $this->fail('Expected ParseChanged.');
        } catch (ParseChanged $failure) {
            $this->assertSame('missing_postings_container', $failure->reasonCode);
        }
    }
}
