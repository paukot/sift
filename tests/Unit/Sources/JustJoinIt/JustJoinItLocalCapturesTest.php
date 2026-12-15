<?php

namespace Tests\Unit\Sources\JustJoinIt;

use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\AcquisitionProvenance;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Infrastructure\Adapters\JustJoinIt\JustJoinItCandidateMapper;
use App\Modules\Sources\Infrastructure\Adapters\JustJoinIt\OfferPageParser;
use App\Modules\Sources\Infrastructure\Adapters\JustJoinIt\SitemapParser;
use App\Modules\Sources\Infrastructure\Adapters\JustJoinIt\SlugHints;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('local-captures')]
class JustJoinItLocalCapturesTest extends TestCase
{
    private function capturePath(string $filename): string
    {
        return dirname(__DIR__, 4).'/storage/app/research/'.$filename;
    }

    private function requireCapture(string $filename): string
    {
        $path = $this->capturePath($filename);

        if (! is_file($path)) {
            $this->markTestSkipped('Local capture missing: '.$path);
        }

        return (string) file_get_contents($path);
    }

    public function test_it_parses_local_sitemap_part0_capture(): void
    {
        $xml = $this->requireCapture('jji-sitemap-part0.xml');

        $parsed = (new SitemapParser)->parse($xml, ['justjoin.it', 'public.justjoin.com'], 'just_join_it');

        $this->assertSame(SitemapParser::KIND_URLSET, $parsed->kind);
        $this->assertGreaterThan(10_000, count($parsed->entries));
        $this->assertSame(0, $parsed->droppedCount);

        $categories = [];

        foreach ($parsed->entries as $entry) {
            $slug = substr($entry->loc, strlen('https://justjoin.it/job-offer/'));
            $hints = SlugHints::extract($slug, $entry->lastmod);
            $cat = $hints['category'];

            if ($cat !== null) {
                $categories[$cat] = ($categories[$cat] ?? 0) + 1;
            }
        }

        $this->assertGreaterThan(50, $categories['php'] ?? 0);
        $this->assertGreaterThan(200, $categories['javascript'] ?? 0);
        $this->assertGreaterThan(500, $categories['testing'] ?? 0);
    }

    public function test_it_parses_local_detail_capture_without_salary(): void
    {
        $html = $this->requireCapture('jji-detail.html');
        $parsed = (new OfferPageParser)->parse($html);

        $url = 'https://justjoin.it/job-offer/accenture-react-developer-warszawa-javascript';
        $acquired = new AcquiredListing(
            reference: new ListingReference('just_join_it', 'accenture-react-developer-warszawa-javascript', $url),
            provenance: new AcquisitionProvenance('just_join_it', $url, new DateTimeImmutable('2026-12-11T12:00:00Z'), 1, '1.0.0', hash('sha256', '1')),
            data: $parsed->toArray(),
            httpStatus: 200,
        );
        $candidate = (new JustJoinItCandidateMapper)->map($acquired, new NormalizationContext('just_join_it', 1, '1.0.0', new DateTimeImmutable('2026-12-11T12:00:00Z'), false));

        $this->assertSame('React Developer (She/He/They)', $candidate->title);
        $this->assertSame('Accenture', $candidate->companyName);
        $this->assertSame('JavaScript', $candidate->categoryLabel);
        $this->assertSame(['-, Warszawa +1 Location'], $candidate->locationTexts);
        $this->assertSame(['Hybrid'], $candidate->workModeLabels);
        $this->assertSame(['Mid'], $candidate->seniorityLabels);
        $this->assertSame(['Permanent'], $candidate->contractLabels);
        $this->assertSame([], $candidate->salaries);
        $this->assertNotEmpty($candidate->technologies);
        $this->assertSame(['English B2', 'Polish B2'], $candidate->languageLabels);
        $this->assertNull($candidate->description);
        $this->assertNotNull($candidate->descriptionHash);
    }

    public function test_it_parses_local_detail_capture_with_salary(): void
    {
        $html = $this->requireCapture('jji-detail2.html');
        $parsed = (new OfferPageParser)->parse($html);

        $url = 'https://justjoin.it/job-offer/act-digital-drupal-software-engineer-warszawa-php';
        $acquired = new AcquiredListing(
            reference: new ListingReference('just_join_it', 'act-digital-drupal-software-engineer-warszawa-php', $url),
            provenance: new AcquisitionProvenance('just_join_it', $url, new DateTimeImmutable('2026-12-11T12:00:00Z'), 1, '1.0.0', hash('sha256', '2')),
            data: $parsed->toArray(),
            httpStatus: 200,
        );
        $candidate = (new JustJoinItCandidateMapper)->map($acquired, new NormalizationContext('just_join_it', 1, '1.0.0', new DateTimeImmutable('2026-12-11T12:00:00Z'), false));

        $this->assertSame('Drupal Software Engineer', $candidate->title);
        $this->assertSame('act digital', $candidate->companyName);
        $this->assertSame('PHP', $candidate->categoryLabel);
        $this->assertSame(['Warszawa, Warszawa'], $candidate->locationTexts);
        $this->assertSame(['Remote'], $candidate->workModeLabels);
        $this->assertSame(['Mid'], $candidate->seniorityLabels);
        $this->assertSame(['B2B'], $candidate->contractLabels);
        $this->assertCount(1, $candidate->salaries);
        $this->assertSame(10000, $candidate->salaries[0]->minMinor);
        $this->assertSame(12000, $candidate->salaries[0]->maxMinor);
        $this->assertSame('PLN', $candidate->salaries[0]->currency);
        $this->assertSame('hour', $candidate->salaries[0]->period);
        $this->assertSame('net', $candidate->salaries[0]->taxBasis);
        $this->assertTrue($candidate->salaries[0]->explicit);
        $this->assertSame('B2B', $candidate->salaries[0]->contractLabel);
        $this->assertContains('Drupal', $candidate->technologies);
        $this->assertContains('PHP', $candidate->technologies);
        $this->assertSame(['Polish B2'], $candidate->languageLabels);
        $this->assertNull($candidate->description);
        $this->assertNotNull($candidate->descriptionHash);
    }
}
