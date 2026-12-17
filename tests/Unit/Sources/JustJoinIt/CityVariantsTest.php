<?php

namespace Tests\Unit\Sources\JustJoinIt;

use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Infrastructure\Adapters\JustJoinIt\CityVariants;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CityVariantsTest extends TestCase
{
    /**
     * @param  list<array{string, ?string}>  $slugs  slug and lastmod, in sitemap order
     * @return list<ListingReference>
     */
    private function collapse(array $slugs, bool $inScope = true): array
    {
        return CityVariants::collapse(array_map(
            static fn (array $entry): ListingReference => new ListingReference('just_join_it', $entry[0], 'https://justjoin.it/job-offer/'.$entry[0], ['lastmod' => $entry[1]], $inScope),
            $slugs,
        ));
    }

    /**
     * @param  list<ListingReference>  $references
     * @return array<string, bool>
     */
    private function scope(array $references): array
    {
        return array_column(array_map(static fn (ListingReference $reference): array => [$reference->externalId, $reference->inScope], $references), 1, 0);
    }

    public function test_copies_of_one_offer_written_together_keep_only_the_first_in_scope(): void
    {
        $references = $this->collapse([
            ['acme-php-developer-krakow-php-1a2b3c4d', '2026-12-06T11:05:12+00:00'],
            ['acme-php-developer-warszawa-php-5e6f7a8b', '2026-12-06T11:05:10+00:00'],
            ['acme-php-developer-gdansk-php', '2026-12-06T11:00:09+00:00'],
        ]);

        $this->assertSame(['acme-php-developer-krakow-php-1a2b3c4d' => true, 'acme-php-developer-warszawa-php-5e6f7a8b' => false, 'acme-php-developer-gdansk-php' => false], $this->scope($references));
        $this->assertSame('acme-php-developer-krakow-php-1a2b3c4d', $references[1]->hints['variant_of']);
        $this->assertSame('2026-12-06T11:05:10+00:00', $references[1]->hints['lastmod'], 'The other hints stay.');
        $this->assertArrayNotHasKey('variant_of', $references[0]->hints);
    }

    /**
     * @return iterable<string, array{list<array{string, ?string}>}>
     */
    public static function separateOffers(): iterable
    {
        yield 'written days apart' => [[['acme-php-developer-katowice-php', '2026-12-08T10:00:14+00:00'], ['acme-php-developer-warszawa-php', '2026-12-10T15:25:02+00:00']]];
        yield 'just outside the window' => [[['acme-php-developer-katowice-php', '2026-12-08T10:00:00+00:00'], ['acme-php-developer-warszawa-php', '2026-12-08T10:15:01+00:00']]];
        yield 'a city twice means several offers' => [[['acme-php-developer-krakow-php-1a2b3c4d', '2026-12-06T11:05:12+00:00'], ['acme-php-developer-krakow-php-5e6f7a8b', '2026-12-06T11:05:12+00:00'], ['acme-php-developer-warszawa-php', '2026-12-06T11:05:12+00:00']]];
        yield 'a missing lastmod' => [[['acme-php-developer-krakow-php', null], ['acme-php-developer-warszawa-php', '2026-12-06T11:05:12+00:00']]];
        yield 'another title' => [[['acme-php-developer-krakow-php', '2026-12-06T11:05:12+00:00'], ['acme-java-developer-warszawa-php', '2026-12-06T11:05:12+00:00']]];
        yield 'another category' => [[['acme-developer-krakow-php', '2026-12-06T11:05:12+00:00'], ['acme-developer-krakow-java', '2026-12-06T11:05:12+00:00']]];
        yield 'too short to have a city' => [[['acme-php', '2026-12-06T11:05:12+00:00'], ['beta-php', '2026-12-06T11:05:12+00:00']]];
    }

    /**
     * @param  list<array{string, ?string}>  $slugs
     */
    #[DataProvider('separateOffers')]
    public function test_offers_without_strong_evidence_of_being_one_stay_in_scope(array $slugs): void
    {
        $this->assertNotContains(false, $this->scope($this->collapse($slugs)));
    }

    public function test_references_already_out_of_scope_are_left_as_they_are(): void
    {
        $references = $this->collapse([
            ['acme-php-developer-krakow-php', '2026-12-06T11:05:12+00:00'],
            ['acme-php-developer-warszawa-php', '2026-12-06T11:05:12+00:00'],
        ], inScope: false);

        $this->assertArrayNotHasKey('variant_of', $references[1]->hints);
    }
}
