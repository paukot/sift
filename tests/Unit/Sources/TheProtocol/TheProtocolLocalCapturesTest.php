<?php

namespace Tests\Unit\Sources\TheProtocol;

use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\AcquisitionProvenance;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Infrastructure\Adapters\TheProtocol\OfferDetailParser;
use App\Modules\Sources\Infrastructure\Adapters\TheProtocol\SlugScope;
use App\Modules\Sources\Infrastructure\Adapters\TheProtocol\TheProtocolCandidateMapper;
use App\Modules\Sources\Infrastructure\Parsing\SitemapParser;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('local-captures')]
class TheProtocolLocalCapturesTest extends TestCase
{
    private function requireCapture(string $filename): string
    {
        $path = dirname(__DIR__, 4).'/storage/app/research/'.$filename;

        if (! is_file($path)) {
            $this->markTestSkipped('Local capture missing: '.$path);
        }

        return (string) file_get_contents($path);
    }

    public function test_it_parses_local_tp_sitemap_capture(): void
    {
        $xml = $this->requireCapture('tp-sitemap1.xml');

        $parsed = (new SitemapParser)->parse($xml, ['theprotocol.it', 'static.theprotocol.it'], 'the_protocol');

        $this->assertSame(SitemapParser::KIND_URLSET, $parsed->kind);
        $this->assertGreaterThan(5_000, count($parsed->entries));
        $this->assertSame(0, $parsed->droppedCount);

        $inScope = 0;

        foreach ($parsed->entries as $entry) {
            $extracted = SlugScope::extract($entry->loc);
            $this->assertNotNull($extracted, $entry->loc);

            if (SlugScope::matches($extracted['slug'], ['php', 'laravel', 'symfony', 'typescript', 'javascript', 'playwright', 'testing', 'qa'])) {
                $inScope++;
            }
        }

        $this->assertGreaterThan(20, $inScope);
    }

    public function test_it_parses_and_normalizes_local_tp_detail_capture(): void
    {
        $html = $this->requireCapture('tp-detail.html');
        $parsed = (new OfferDetailParser)->parse($html);

        $this->assertSame('Senior Java Back-End Developer', $parsed->title);
        $this->assertSame('Worldline', $parsed->companyName);
        $this->assertSame('Warszawa', $parsed->workplaces[0]['city'] ?? null);
        $this->assertSame(['senior'], $parsed->positionLevelIds);
        $this->assertSame(['hybrid'], $parsed->workModes);
        $this->assertContains('Java', $parsed->expectedTechnologies);
        $this->assertNotNull($parsed->descriptionHash);

        $url = 'https://theprotocol.it/szczegoly/praca/senior-java-back-end-developer-warszawa-prosta-68,oferta,01000000-0234-0966-4c6a-08df34054268';
        $acquired = new AcquiredListing(
            reference: new ListingReference('the_protocol', '01000000-0234-0966-4c6a-08df34054268', $url),
            provenance: new AcquisitionProvenance('the_protocol', $url, new DateTimeImmutable('2026-12-11T12:00:00Z'), 1, '1.0.0', hash('sha256', $html)),
            data: $parsed->toArray(),
            rawBody: $html,
            httpStatus: 200,
            contentType: 'text/html',
        );

        $candidate = (new TheProtocolCandidateMapper)->map(
            $acquired,
            new NormalizationContext('the_protocol', 1, '1.0.0', new DateTimeImmutable('2026-12-11T12:00:00Z')),
        );

        $this->assertSame('Senior Java Back-End Developer', $candidate->title);
        $this->assertSame('Worldline', $candidate->companyName);
        $this->assertNotNull($candidate->publishedAt);
        $this->assertNotNull($candidate->expiresAt);
    }
}
