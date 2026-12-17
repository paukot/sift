<?php

namespace Tests\Unit\Sources\Bulldogjob;

use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\AcquisitionProvenance;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use App\Modules\Sources\Domain\Failure\ParseChanged;
use App\Modules\Sources\Infrastructure\Adapters\Bulldogjob\BulldogjobAdapter;
use App\Modules\Sources\Infrastructure\Adapters\Bulldogjob\BulldogjobCandidateMapper;
use App\Modules\Sources\Infrastructure\Adapters\Bulldogjob\JobListParser;
use App\Modules\Sources\Infrastructure\Parsing\NextDataExtractor;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class JobListParserTest extends TestCase
{
    private function fixture(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3).'/Fixtures/Sources/bulldogjob/'.$name);
    }

    public function test_it_parses_jobs_ranges_min_only_hidden_salaries_work_modes_contracts_and_missing_company(): void
    {
        $pageProps = (new NextDataExtractor(BulldogjobAdapter::SOURCE_CODE, 'Bulldogjob'))->extractPageProps($this->fixture('list-php.html'));
        $list = (new JobListParser)->parse($pageProps, 'PHP');

        $this->assertFalse($list->truncated);
        $this->assertCount(6, $list->jobs);

        $mapper = new BulldogjobCandidateMapper;
        $context = new NormalizationContext('bulldogjob', 1, '1.0.0', new DateTimeImmutable('2026-12-11T12:00:00Z'));

        $map = static function ($row) use ($mapper, $context) {
            $url = 'https://bulldogjob.pl/companies/jobs/'.$row->fullId;
            $ref = new ListingReference('bulldogjob', $row->externalId, $url, $row->toHints());
            $acquired = new AcquiredListing(
                $ref,
                new AcquisitionProvenance('bulldogjob', $url, new DateTimeImmutable('2026-12-11T12:00:00Z'), 1, '1.0.0', hash('sha256', $row->externalId)),
                $row->toHints(),
            );

            return $mapper->map($acquired, $context);
        };

        // Job 0: numeric prefix external_id, range PLN, On-site from city, B2B + Employment
        $c0 = $map($list->jobs[0]);
        $this->assertSame('100001', $c0->externalId);
        $this->assertSame('https://bulldogjob.pl/companies/jobs/100001-php-developer-gdansk-northwind', $c0->canonicalUrl);
        $this->assertSame(['Gdansk'], $c0->locationTexts);
        $this->assertSame(['On-site'], $c0->workModeLabels);
        $this->assertSame(['junior'], $c0->seniorityLabels);
        $this->assertSame(['B2B', 'Employment'], $c0->contractLabels);
        $this->assertSame(['Symfony', 'PHP', 'Docker'], $c0->technologies);
        $this->assertCount(1, $c0->salaries);
        $this->assertSame(1200000, $c0->salaries[0]->minMinor);
        $this->assertSame(1600000, $c0->salaries[0]->maxMinor);
        $this->assertSame('PLN', $c0->salaries[0]->currency);
        $this->assertSame('month', $c0->salaries[0]->period);
        $this->assertSame('unspecified', $c0->salaries[0]->taxBasis);
        $this->assertFalse($c0->salaries[0]->explicit);
        $this->assertNull($c0->publishedAt);

        // Job 1: From 30 700 min-only, remotePossible=40 -> Hybrid + warning
        $c1 = $map($list->jobs[1]);
        $this->assertSame(['Hybrid'], $c1->workModeLabels);
        $this->assertContains('work_mode_from_remote_possible', $c1->warnings);
        $this->assertCount(1, $c1->salaries);
        $this->assertSame(3070000, $c1->salaries[0]->minMinor);
        $this->assertNull($c1->salaries[0]->maxMinor);

        // Job 2: remote=true -> Remote
        $c2 = $map($list->jobs[2]);
        $this->assertSame(['Remote'], $c2->workModeLabels);
        $this->assertSame('USD', $c2->salaries[0]->currency);

        // Job 3: hidden salary (showSalary=false, hiddenBrackets=true) -> [] never 0
        $c3 = $map($list->jobs[3]);
        $this->assertSame([], $c3->salaries);
        $this->assertContains('salary_missing', $c3->warnings);
        $this->assertSame(['On-site'], $c3->workModeLabels);

        // Job 4: showSalary=false ignores denominatedSalaryLong even when numeric text exists
        $c4 = $map($list->jobs[4]);
        $this->assertSame([], $c4->salaries);
        $this->assertSame(['Hybrid'], $c4->workModeLabels);

        // Job 5: empty company.name -> InvalidDomainData for that job only
        try {
            $map($list->jobs[5]);
            $this->fail('Expected InvalidDomainData.');
        } catch (InvalidDomainData $failure) {
            $this->assertSame('company_missing', $failure->reasonCode);
        }
    }

    public function test_oversized_total_emits_truncation_warning_and_empty_or_changed_shapes_behave_safely(): void
    {
        $extractor = new NextDataExtractor(BulldogjobAdapter::SOURCE_CODE, 'Bulldogjob');
        $parser = new JobListParser;
        $mapper = new BulldogjobCandidateMapper;
        $context = new NormalizationContext('bulldogjob', 1, '1.0.0', new DateTimeImmutable('2026-12-11T12:00:00Z'));

        $emptyProps = $extractor->extractPageProps($this->fixture('list-empty.html'));
        $emptyList = $parser->parse($emptyProps, 'Playwright');
        $this->assertSame([], $emptyList->jobs);

        $overProps = $extractor->extractPageProps($this->fixture('list-oversized-total.html'));
        $overList = $parser->parse($overProps, 'TypeScript');
        $this->assertTrue($overList->truncated);
        $row = $overList->jobs[0];
        $cand = $mapper->map(
            new AcquiredListing(
                new ListingReference('bulldogjob', $row->externalId, 'https://bulldogjob.pl/companies/jobs/'.$row->fullId, $row->toHints()),
                new AcquisitionProvenance('bulldogjob', 'https://bulldogjob.pl/companies/jobs/'.$row->fullId, new DateTimeImmutable('2026-12-11T12:00:00Z'), 1, '1.0.0', hash('sha256', 'over')),
                $row->toHints(),
            ),
            $context,
        );
        $this->assertContains('list_page_truncated', $cand->warnings);

        try {
            $shapeProps = $extractor->extractPageProps($this->fixture('list-shape-changed.html'));
            $parser->parse($shapeProps, 'PHP');
            $this->fail('Expected ParseChanged.');
        } catch (ParseChanged $failure) {
            $this->assertSame('missing_jobs_list', $failure->reasonCode);
        }
    }
}
