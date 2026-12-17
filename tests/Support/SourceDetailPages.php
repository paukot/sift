<?php

namespace Tests\Support;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Support\Facades\Http;

/**
 * Serves offer pages for the boards whose adapters open every offer after
 * reading the list (No Fluff Jobs, Bulldogjob, Pracuj.pl), so tests built
 * around list fixtures keep working.
 *
 * An offer URL gets that board's `offer-description-only.html`: a valid page
 * that adds a description and nothing else, so the list card still decides
 * every other field. Pass `$pages` (URL => fixture name) to give one offer a
 * richer page such as `offer-full.html`.
 */
final class SourceDetailPages
{
    /**
     * @var array<string, string> board => offer URL pattern
     */
    private const OFFER_URLS = [
        'no_fluff_jobs' => '~^https://nofluffjobs\.com/pl/job/[^/?#]+$~',
        'bulldogjob' => '~^https://bulldogjob\.pl/companies/jobs/\d+[^/?#]*$~',
        'pracuj_pl' => '~^https://www\.pracuj\.pl/praca/[^?#]+,oferta,\d+$~',
    ];

    /**
     * The response for an offer URL of one of the boards, or null for any
     * other URL (a list page, a sitemap, another host).
     *
     * @param  array<string, string>  $pages  offer URL => fixture file name in the board's fixture folder
     */
    public static function response(string $url, array $pages = []): ?PromiseInterface
    {
        foreach (self::OFFER_URLS as $board => $pattern) {
            if (preg_match($pattern, $url) === 1) {
                return Http::response(self::fixture($board, $pages[$url] ?? 'offer-description-only.html'), 200, ['Content-Type' => 'text/html']);
            }
        }

        return null;
    }

    /**
     * Http::fake stubs for the offer URLs of every board, to merge into an
     * array of URL stubs ahead of a catch-all.
     *
     * @param  array<string, string>  $pages  offer URL => fixture file name
     * @return array<string, callable>
     */
    public static function stubs(array $pages = []): array
    {
        return [
            'nofluffjobs.com/pl/job/*' => static fn ($request): ?PromiseInterface => self::response($request->url(), $pages),
            'bulldogjob.pl/companies/jobs/*' => static fn ($request): ?PromiseInterface => self::response($request->url(), $pages),
            'www.pracuj.pl/praca/*,oferta,*' => static fn ($request): ?PromiseInterface => self::response($request->url(), $pages),
        ];
    }

    public static function fixture(string $board, string $name): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/Sources/'.$board.'/'.$name));
    }
}
