<?php

namespace App\Shared\Presentation;

use Closure;

/**
 * The paging props every paginated list hands to the shared `Pagination`
 * control, so a table and its page links, its range and its rows-per-page
 * choice look and behave the same wherever they appear.
 *
 * A list is either numbered (it knows its total, so it can link to the first,
 * last and neighbouring pages) or cursor based (it only knows where the next
 * and previous pages start). Every link is built by the caller's `$urlFor`,
 * which takes query overrides (a null value drops the parameter) and returns
 * the address of the same view with them applied, so filters and sorting stay
 * on every link.
 *
 * @phpstan-type PageLink array{type: 'page', page: int, url: string, current: bool}|array{type: 'gap'}
 * @phpstan-type PageSizeChoice array{value: int, url: string}
 * @phpstan-type PaginationProps array{
 *     perPage: int,
 *     sizes: list<PageSizeChoice>,
 *     count: int,
 *     total: int|null,
 *     from: int|null,
 *     to: int|null,
 *     page: int|null,
 *     lastPage: int|null,
 *     links: list<PageLink>,
 *     firstUrl: string|null,
 *     previousUrl: string|null,
 *     nextUrl: string|null,
 *     lastUrl: string|null,
 * }
 */
final class Pagination
{
    /**
     * How many page links stay on each side of the current page before a gap.
     */
    private const SIBLINGS = 1;

    /**
     * The `$urlFor` of a list: the address of a named route with the list's own
     * query, the overrides applied on top and the parameters left empty dropped.
     *
     * @param  array<string, mixed>  $query  the filters and sorting of the view, as they are in its address
     * @param  array<string, mixed>  $routeParameters
     * @return Closure(array<string, int|string|null>): string
     */
    public static function urls(string $routeName, array $query = [], array $routeParameters = []): Closure
    {
        return static fn (array $overrides): string => route(
            $routeName,
            [...$routeParameters, ...array_filter([...$query, ...$overrides], static fn (mixed $value): bool => $value !== null && $value !== '')],
            absolute: false,
        );
    }

    /**
     * A list whose total is known.
     *
     * @param  int  $count  the rows on this page
     * @param  Closure(array<string, int|string|null>): string  $urlFor
     * @return PaginationProps
     */
    public static function numbered(int $page, int $perPage, int $total, int $count, Closure $urlFor): array
    {
        $page = max(1, $page);
        $lastPage = max(1, (int) ceil($total / max(1, $perPage)));
        $pageUrl = static fn (int $target): string => $urlFor([PageSize::PARAMETER => $perPage, 'page' => $target > 1 ? $target : null]);
        $offset = ($page - 1) * $perPage;

        return [
            'perPage' => $perPage,
            'sizes' => self::sizes($urlFor),
            'count' => $count,
            'total' => $total,
            'from' => $count > 0 ? $offset + 1 : 0,
            'to' => $offset + $count,
            'page' => $page,
            'lastPage' => $lastPage,
            'links' => self::links($page, $lastPage, $pageUrl),
            'firstUrl' => $page > 1 ? $pageUrl(1) : null,
            'previousUrl' => $page > 1 ? $pageUrl(min($page - 1, $lastPage)) : null,
            'nextUrl' => $page < $lastPage ? $pageUrl($page + 1) : null,
            'lastUrl' => $page < $lastPage ? $pageUrl($lastPage) : null,
        ];
    }

    /**
     * A list that is read from a cursor: it has no page numbers and no total.
     *
     * @param  int  $count  the rows on this page
     * @param  Closure(array<string, int|string|null>): string  $urlFor
     * @return PaginationProps
     */
    public static function cursor(int $perPage, int $count, ?string $firstUrl, ?string $previousUrl, ?string $nextUrl, Closure $urlFor): array
    {
        return [
            'perPage' => $perPage,
            'sizes' => self::sizes($urlFor),
            'count' => $count,
            'total' => null,
            'from' => null,
            'to' => null,
            'page' => null,
            'lastPage' => null,
            'links' => [],
            'firstUrl' => $firstUrl,
            'previousUrl' => $previousUrl,
            'nextUrl' => $nextUrl,
            'lastUrl' => null,
        ];
    }

    /**
     * The page links: the first and last page, the current page and its
     * neighbours, and a gap wherever pages are left out. A gap that would hide
     * a single page shows that page instead.
     *
     * @param  Closure(int): string  $pageUrl
     * @return list<PageLink>
     */
    public static function links(int $page, int $lastPage, Closure $pageUrl): array
    {
        $shown = array_filter(
            range(1, $lastPage),
            static fn (int $number): bool => $number === 1
                || $number === $lastPage
                || abs($number - $page) <= self::SIBLINGS,
        );
        $numbers = array_values($shown);
        $links = [];
        $previous = null;

        foreach ($numbers as $number) {
            if ($previous !== null && $number - $previous === 2) {
                $links[] = self::pageLink($previous + 1, $page, $pageUrl);
            } elseif ($previous !== null && $number - $previous > 2) {
                $links[] = ['type' => 'gap'];
            }

            $links[] = self::pageLink($number, $page, $pageUrl);
            $previous = $number;
        }

        return $links;
    }

    /**
     * @param  Closure(int): string  $pageUrl
     * @return array{type: 'page', page: int, url: string, current: bool}
     */
    private static function pageLink(int $number, int $current, Closure $pageUrl): array
    {
        return ['type' => 'page', 'page' => $number, 'url' => $pageUrl($number), 'current' => $number === $current];
    }

    /**
     * Each size and the address that applies it from the first page.
     *
     * @param  Closure(array<string, int|string|null>): string  $urlFor
     * @return list<PageSizeChoice>
     */
    private static function sizes(Closure $urlFor): array
    {
        return array_map(
            static fn (int $size): array => ['value' => $size, 'url' => $urlFor([PageSize::PARAMETER => $size, 'page' => null, 'cursor' => null])],
            PageSize::OPTIONS,
        );
    }
}
