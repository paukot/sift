<?php

namespace Tests\Unit\Sources\Bulldogjob;

use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\AcquisitionProvenance;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Infrastructure\Adapters\Bulldogjob\BulldogjobAdapter;
use App\Modules\Sources\Infrastructure\Adapters\Bulldogjob\BulldogjobCandidateMapper;
use App\Modules\Sources\Infrastructure\Adapters\Bulldogjob\JobListParser;
use App\Modules\Sources\Infrastructure\Parsing\NextDataExtractor;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('local-captures')]
class BulldogjobLocalCapturesTest extends TestCase
{
    public function test_it_parses_local_bulldogjob_php_capture(): void
    {
        $path = dirname(__DIR__, 4).'/storage/app/research/bdj-list-php.html';

        if (! is_file($path)) {
            $this->markTestSkipped('Local capture missing: '.$path);
        }

        $html = (string) file_get_contents($path);
        $pageProps = (new NextDataExtractor(BulldogjobAdapter::SOURCE_CODE, 'Bulldogjob'))->extractPageProps($html);
        $list = (new JobListParser)->parse($pageProps, 'PHP');

        $this->assertCount(12, $list->jobs);
        $this->assertSame(12, $list->totalCount);
        $this->assertFalse($list->truncated);

        $mapper = new BulldogjobCandidateMapper;
        $context = new NormalizationContext('bulldogjob', 1, '1.0.0', new DateTimeImmutable('2026-12-11T12:00:00Z'));

        $withSalary = 0;

        foreach ($list->jobs as $row) {
            $url = 'https://bulldogjob.pl/companies/jobs/'.$row->fullId;
            $candidate = $mapper->map(
                new AcquiredListing(
                    new ListingReference('bulldogjob', $row->externalId, $url, $row->toHints()),
                    new AcquisitionProvenance('bulldogjob', $url, new DateTimeImmutable('2026-12-11T12:00:00Z'), 1, '1.0.0', hash('sha256', $row->externalId)),
                    $row->toHints(),
                ),
                $context,
            );

            $this->assertMatchesRegularExpression('/^\d+$/', $candidate->externalId);
            $this->assertNotSame('', $candidate->title);
            $this->assertNotSame('', $candidate->companyName);
            $this->assertNull($candidate->publishedAt);

            if ($candidate->salaries !== []) {
                $withSalary++;
            }
        }

        // Capture has 4 disclosed salary rows (2 PLN ranges, 1 USD range, 1 'From 30 700' min-only).
        $this->assertSame(4, $withSalary);
    }
}
