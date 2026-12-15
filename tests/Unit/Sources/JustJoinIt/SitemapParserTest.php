<?php

namespace Tests\Unit\Sources\JustJoinIt;

use App\Modules\Sources\Domain\Failure\ParseChanged;
use App\Modules\Sources\Infrastructure\Adapters\JustJoinIt\SitemapParser;
use PHPUnit\Framework\TestCase;

class SitemapParserTest extends TestCase
{
    private const ALLOWED_HOSTS = ['justjoin.it', 'public.justjoin.com'];

    public function test_it_parses_sitemap_index_and_urlset_including_bom(): void
    {
        $parser = new SitemapParser;

        $indexXml = (string) file_get_contents(dirname(__DIR__, 3).'/Fixtures/Sources/just_join_it/sitemap-index-multi.xml');
        $index = $parser->parse($indexXml, self::ALLOWED_HOSTS, 'just_join_it');

        $this->assertSame(SitemapParser::KIND_INDEX, $index->kind);
        $this->assertCount(2, $index->entries);
        $this->assertSame('https://justjoin.it/sitemaps/active-jobs/part0.xml', $index->entries[0]->loc);
        $this->assertSame(0, $index->droppedCount);

        $partXml = "\xEF\xBB\xBF".(string) file_get_contents(dirname(__DIR__, 3).'/Fixtures/Sources/just_join_it/sitemap-part0.xml');
        $urlset = $parser->parse($partXml, self::ALLOWED_HOSTS, 'just_join_it');

        $this->assertSame(SitemapParser::KIND_URLSET, $urlset->kind);
        // 15 total entries: 1 off-host (evil.example) and 1 http:// are dropped by SitemapParser; /api/ stays for PolicyGate/adapter host+path filter
        $this->assertCount(13, $urlset->entries);
        $this->assertSame(2, $urlset->droppedCount);
    }

    public function test_it_rejects_doctype_and_entity_declarations(): void
    {
        $parser = new SitemapParser;
        $xml = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<!DOCTYPE urlset [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url><loc>https://justjoin.it/job-offer/&xxe;</loc></url>
</urlset>
XML;

        try {
            $parser->parse($xml, self::ALLOWED_HOSTS, 'just_join_it');
            $this->fail('Expected DTD/entity declaration to fail.');
        } catch (ParseChanged $failure) {
            $this->assertSame('sitemap_unsafe_xml', $failure->reasonCode);
        }
    }

    public function test_it_rejects_oversized_sitemaps_before_parsing(): void
    {
        $parser = new SitemapParser;
        $xml = '<urlset><url><loc>https://justjoin.it/job-offer/a-php</loc></url></urlset>';

        try {
            $parser->parse($xml, self::ALLOWED_HOSTS, 'just_join_it', maxBytes: 20);
            $this->fail('Expected size limit failure.');
        } catch (ParseChanged $failure) {
            $this->assertSame('sitemap_too_large', $failure->reasonCode);
        }
    }

    public function test_it_rejects_url_count_above_bound(): void
    {
        $parser = new SitemapParser;
        $xml = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url><loc>https://justjoin.it/job-offer/one-php</loc></url>
  <url><loc>https://justjoin.it/job-offer/two-php</loc></url>
  <url><loc>https://justjoin.it/job-offer/three-php</loc></url>
</urlset>
XML;

        try {
            $parser->parse($xml, self::ALLOWED_HOSTS, 'just_join_it', maxUrls: 2);
            $this->fail('Expected URL count bound failure.');
        } catch (ParseChanged $failure) {
            $this->assertSame('sitemap_url_limit_exceeded', $failure->reasonCode);
        }
    }

    public function test_it_rejects_malformed_or_unexpected_root_xml(): void
    {
        $parser = new SitemapParser;

        foreach ([
            ['not xml at all', 'sitemap_invalid_xml'],
            ['<html><body>oops</body></html>', 'sitemap_unexpected_root'],
        ] as [$body, $expectedCode]) {
            try {
                $parser->parse($body, self::ALLOWED_HOSTS, 'just_join_it');
                $this->fail('Expected ParseChanged.');
            } catch (ParseChanged $failure) {
                $this->assertSame($expectedCode, $failure->reasonCode);
            }
        }
    }
}
