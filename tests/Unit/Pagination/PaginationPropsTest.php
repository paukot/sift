<?php

namespace Tests\Unit\Pagination;

use App\Shared\Presentation\PageSize;
use App\Shared\Presentation\Pagination;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PaginationPropsTest extends TestCase
{
    /**
     * @return array<string, array{int, int, list<int|string>}>
     */
    public static function pageLinkCases(): array
    {
        return [
            'one page' => [1, 1, [1]],
            'few pages show every page' => [3, 5, [1, 2, 3, 4, 5]],
            'start of a long list' => [1, 20, [1, 2, '…', 20]],
            'a gap of one page shows the page' => [4, 20, [1, 2, 3, 4, 5, '…', 20]],
            'middle of a long list' => [10, 20, [1, '…', 9, 10, 11, '…', 20]],
            'end of a long list' => [20, 20, [1, '…', 19, 20]],
            'one before the end' => [18, 20, [1, '…', 17, 18, 19, 20]],
        ];
    }

    /**
     * @param  list<int|string>  $expected
     */
    #[DataProvider('pageLinkCases')]
    public function test_the_page_links_keep_the_ends_and_the_neighbours_and_gap_the_rest(int $page, int $lastPage, array $expected): void
    {
        $links = Pagination::links($page, $lastPage, static fn (int $target): string => "/p/{$target}");

        $this->assertSame($expected, array_map(static fn (array $link): int|string => $link['type'] === 'gap' ? '…' : $link['page'], $links));
        $this->assertSame([$page], array_values(array_map(
            static fn (array $link): int => $link['page'],
            array_filter($links, static fn (array $link): bool => $link['type'] === 'page' && $link['current']),
        )));
    }

    public function test_a_numbered_page_knows_its_range_and_every_edge_link(): void
    {
        $props = Pagination::numbered(3, 25, 130, 25, self::urlFor(...));

        $this->assertSame(['perPage' => 25, 'count' => 25, 'total' => 130, 'from' => 51, 'to' => 75, 'page' => 3, 'lastPage' => 6], array_intersect_key($props, array_flip(['perPage', 'count', 'total', 'from', 'to', 'page', 'lastPage'])));
        $this->assertSame('/list?per_page=25', $props['firstUrl']);
        $this->assertSame('/list?per_page=25&page=2', $props['previousUrl']);
        $this->assertSame('/list?per_page=25&page=4', $props['nextUrl']);
        $this->assertSame('/list?per_page=25&page=6', $props['lastUrl']);
    }

    public function test_the_first_and_last_page_have_no_link_past_the_edge_and_the_last_page_ends_at_the_total(): void
    {
        $first = Pagination::numbered(1, 10, 23, 10, self::urlFor(...));
        $last = Pagination::numbered(3, 10, 23, 3, self::urlFor(...));

        $this->assertNull($first['firstUrl']);
        $this->assertNull($first['previousUrl']);
        $this->assertNotNull($first['nextUrl']);
        $this->assertSame([1, 10], [$first['from'], $first['to']]);

        $this->assertNull($last['nextUrl']);
        $this->assertNull($last['lastUrl']);
        $this->assertSame([21, 23], [$last['from'], $last['to']]);
    }

    public function test_an_empty_list_has_a_single_page_and_no_range(): void
    {
        $props = Pagination::numbered(1, 25, 0, 0, self::urlFor(...));

        $this->assertSame([0, 0, 0, 1], [$props['total'], $props['from'], $props['to'], $props['lastPage']]);
        $this->assertNull($props['nextUrl']);
    }

    public function test_every_page_size_choice_returns_to_the_first_page_of_that_size(): void
    {
        $props = Pagination::numbered(4, 25, 500, 25, self::urlFor(...));

        $this->assertSame(PageSize::OPTIONS, array_column($props['sizes'], 'value'));
        $this->assertSame('/list?per_page=100', $props['sizes'][3]['url']);
    }

    public function test_a_cursor_list_has_no_total_range_or_page_links(): void
    {
        $props = Pagination::cursor(25, 25, null, null, '/list?cursor=abc', self::urlFor(...));

        $this->assertNull($props['total']);
        $this->assertNull($props['from']);
        $this->assertNull($props['page']);
        $this->assertSame([], $props['links']);
        $this->assertSame('/list?cursor=abc', $props['nextUrl']);
        $this->assertSame(PageSize::OPTIONS, array_column($props['sizes'], 'value'));
    }

    public function test_only_the_listed_sizes_are_accepted_and_anything_else_falls_back_to_the_default(): void
    {
        $this->assertSame(10, PageSize::resolve('10'));
        $this->assertSame(100, PageSize::resolve(100));
        $this->assertSame(25, PageSize::resolve(null));
        $this->assertSame(25, PageSize::resolve('7'));
        $this->assertSame(25, PageSize::resolve('1000'));
        $this->assertSame(50, PageSize::resolve('abc', 50));
    }

    /**
     * @param  array<string, int|string|null>  $overrides
     */
    private static function urlFor(array $overrides): string
    {
        $query = array_filter($overrides, static fn (mixed $value): bool => $value !== null);

        return '/list'.($query === [] ? '' : '?'.http_build_query($query));
    }
}
