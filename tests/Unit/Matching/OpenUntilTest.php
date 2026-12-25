<?php

namespace Tests\Unit\Matching;

use App\Modules\Matching\Domain\OpenUntil;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OpenUntilTest extends TestCase
{
    /**
     * @param  list<array{0: ?string, 1: string}>  $listings  expiry and last sighting of each live listing
     */
    #[DataProvider('vacancies')]
    public function test_a_vacancy_is_open_until_its_last_live_listing_expires(array $listings, ?string $expected): void
    {
        $openUntil = OpenUntil::of(array_map(static fn (array $listing): array => [
            'expiresAt' => $listing[0] === null ? null : new DateTimeImmutable($listing[0]),
            'lastSeenAt' => new DateTimeImmutable($listing[1]),
        ], $listings));

        $this->assertSame($expected, $openUntil?->format('Y-m-d'));
    }

    /**
     * @return iterable<string, array{list<array{0: ?string, 1: string}>, ?string}>
     */
    public static function vacancies(): iterable
    {
        yield 'the latest of several boards' => [[['2026-12-20', '2026-12-11'], ['2026-12-28', '2026-12-11']], '2026-12-28'];
        yield 'one board states no expiry' => [[['2026-12-20', '2026-12-11'], [null, '2026-12-11']], null];
        yield 'seen on its board after it expired' => [[['2026-12-10', '2026-12-11']], null];
        yield 'not seen since it expired' => [[['2026-12-10', '2026-12-09']], '2026-12-10'];
        yield 'no live listing' => [[], null];
    }
}
