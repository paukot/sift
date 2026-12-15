<?php

namespace Tests\Unit\Sources\NoFluffJobs;

use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\AcquisitionProvenance;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Infrastructure\Adapters\NoFluffJobs\ListPageParser;
use App\Modules\Sources\Infrastructure\Adapters\NoFluffJobs\NoFluffJobsCandidateMapper;
use App\Modules\Sources\Infrastructure\Adapters\NoFluffJobs\SalaryTextParser;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('local-captures')]
class NoFluffJobsLocalCapturesTest extends TestCase
{
    private function requireCapture(string $filename): string
    {
        $path = dirname(__DIR__, 4).'/storage/app/research/'.$filename;

        if (! is_file($path)) {
            $this->markTestSkipped('Local capture missing: '.$path);
        }

        return (string) file_get_contents($path);
    }

    public function test_it_parses_local_page1_and_cumulative_page2_captures_excluding_recommendations(): void
    {
        $parser = new ListPageParser;
        $mapper = new NoFluffJobsCandidateMapper(new SalaryTextParser);
        $context = new NormalizationContext('no_fluff_jobs', 1, '1.0.0', new DateTimeImmutable('2026-12-11T12:00:00Z'));

        $page1Cards = $parser->parse($this->requireCapture('nfj-list-php.html'), 'php');
        $this->assertCount(20, $page1Cards);

        $page2Cards = $parser->parse($this->requireCapture('nfj-list-php-p2.html'), 'php');
        // Real p2 capture has 26 result cards (7 + 19) before "Mogą Cię też zainteresować" and 14 recommendations after.
        $this->assertCount(26, $page2Cards);

        $withSalary = 0;
        $withWorkMode = 0;

        foreach ($page2Cards as $card) {
            $ref = new ListingReference('no_fluff_jobs', $card->externalId, $card->url, $card->toHints());
            $acquired = new AcquiredListing(
                $ref,
                new AcquisitionProvenance('no_fluff_jobs', $card->url, new DateTimeImmutable('2026-12-11T12:00:00Z'), 1, '1.0.0', hash('sha256', $card->externalId)),
                $card->toHints(),
            );
            $candidate = $mapper->map($acquired, $context);

            $this->assertNotSame('', $candidate->title);
            $this->assertNotSame('', $candidate->companyName);
            $this->assertNull($candidate->publishedAt);

            if ($candidate->salaries !== []) {
                $withSalary++;
            }

            if ($candidate->workModeLabels !== []) {
                $withWorkMode++;
            }
        }

        $this->assertGreaterThan(15, $withSalary);
        $this->assertGreaterThan(10, $withWorkMode);
    }
}
