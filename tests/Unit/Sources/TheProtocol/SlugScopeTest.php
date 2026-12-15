<?php

namespace Tests\Unit\Sources\TheProtocol;

use App\Modules\Sources\Infrastructure\Adapters\TheProtocol\SlugScope;
use PHPUnit\Framework\TestCase;

class SlugScopeTest extends TestCase
{
    public function test_it_extracts_slug_and_lowercase_guid_from_offer_url(): void
    {
        $extracted = SlugScope::extract(
            'https://theprotocol.it/szczegoly/praca/senior-php-laravel-developer-warszawa,oferta,01000000-0234-0966-4C6A-08DF34054268',
        );

        $this->assertSame([
            'slug' => 'senior-php-laravel-developer-warszawa',
            'guid' => '01000000-0234-0966-4c6a-08df34054268',
        ], $extracted);
    }

    public function test_it_rejects_urls_outside_the_offer_detail_pattern_or_with_queries(): void
    {
        $this->assertNull(SlugScope::extract('https://theprotocol.it/praca/php'));
        $this->assertNull(SlugScope::extract('https://theprotocol.it/szczegoly/praca/no-guid'));
        $this->assertNull(SlugScope::extract('https://theprotocol.it/szczegoly/praca/php-dev,oferta,1234?ref=foo'));
        $this->assertNull(SlugScope::extract('https://static.theprotocol.it/sitemaps/CurrentOffers/sitemap1.xml'));
    }

    public function test_it_matches_keywords_on_token_boundaries_case_insensitively(): void
    {
        $keywords = ['php', 'laravel', 'playwright', 'qa'];

        $this->assertTrue(SlugScope::matches('full-stack-php-senior-developer-warszawa', $keywords));
        $this->assertTrue(SlugScope::matches('QA-Playwright-Engineer-Krakow', $keywords));
        $this->assertFalse(SlugScope::matches('sap-square-consultant-gdansk', $keywords));
        $this->assertFalse(SlugScope::matches('senior-java-back-end-developer-warszawa', $keywords));
        $this->assertTrue(SlugScope::matches('anything-at-all', []));
    }
}
