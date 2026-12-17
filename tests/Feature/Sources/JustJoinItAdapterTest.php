<?php

namespace Tests\Feature\Sources;

use App\Modules\Sources\Application\Contracts\SourceHttpClientFactory;
use App\Modules\Sources\Application\Data\DiscoveryCursor;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\ReferenceSignals;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Application\SetSourceEnabled;
use App\Modules\Sources\Application\SourceAdapterRegistry;
use App\Modules\Sources\Domain\DenialReason;
use App\Modules\Sources\Domain\Failure\AccessBlocked;
use App\Modules\Sources\Domain\Failure\ParseChanged;
use App\Modules\Sources\Domain\Failure\PolicyBlocked;
use App\Modules\Sources\Domain\Failure\ResponseRejected;
use App\Modules\Sources\Domain\ListingUnavailable;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Modules\Sources\Domain\SourcePolicyTerms;
use App\Modules\Sources\Infrastructure\Adapters\JustJoinIt\JustJoinItAdapter;
use App\Shared\Http\HostResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeHostResolver;
use Tests\Support\FrozenClock;
use Tests\Support\OperatesSources;
use Tests\TestCase;

class JustJoinItAdapterTest extends TestCase
{
    use OperatesSources, RefreshDatabase;

    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = $this->freezeClockAt('2026-12-11 12:00:00');
        $this->app->instance(HostResolver::class, new FakeHostResolver);
        $this->seedSources();
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/Sources/just_join_it/'.$name));
    }

    private function jjiPolicy(): SourcePolicy
    {
        $policy = $this->app->make(GetEffectivePolicy::class)('just_join_it');
        $this->assertNotNull($policy);

        return $policy;
    }

    private function publishTestRate(int $rpm = 60): SourcePolicy
    {
        $base = $this->jjiPolicy()->terms;
        $terms = new SourcePolicyTerms(
            status: $base->status,
            acquisitionMethod: $base->acquisitionMethod,
            permissions: $base->permissions,
            allowedHosts: $base->allowedHosts,
            allowedPaths: $base->allowedPaths,
            forbiddenPaths: $base->forbiddenPaths,
            robotsSignals: $base->robotsSignals,
            requestsPerMinute: $rpm,
            maxConcurrency: $base->maxConcurrency,
            rawBodyRetentionDays: $base->rawBodyRetentionDays,
            normalizedHistoryRetentionDays: $base->normalizedHistoryRetentionDays,
            linkBackRequired: $base->linkBackRequired,
            showSourceName: $base->showSourceName,
            robotsReviewedAt: $base->robotsReviewedAt,
            termsReviewedAt: $base->termsReviewedAt,
            nextReviewAt: $base->nextReviewAt,
            reviewer: $base->reviewer,
            decisionNotes: $base->decisionNotes,
            pollingWindow: $base->pollingWindow,
        );

        $this->app->make(PublishSourcePolicyVersion::class)('just_join_it', $terms);

        return $this->jjiPolicy();
    }

    public function test_just_join_it_adapter_is_registered_in_every_environment_and_declares_capabilities(): void
    {
        $this->app['env'] = 'production';
        $registry = $this->app->make(SourceAdapterRegistry::class);

        $this->assertTrue($registry->has('just_join_it'));
        $this->assertFalse($registry->has('fake_source'));

        $capabilities = $registry->adapterFor('just_join_it')->capabilities();
        $this->assertSame(JustJoinItAdapter::ADAPTER_VERSION, $capabilities->adapterVersion);
        $this->assertTrue($capabilities->supportsIncrementalCursor);
        $this->assertTrue($capabilities->requiresDetailFetch);
        $this->assertFalse($capabilities->supportsRawRetention);
        $this->assertTrue($capabilities->supportsDescriptionRetention);
        $this->assertFalse($capabilities->allowsAiProcessing);
        $this->assertSame(2, $capabilities->safeRequestsPerMinute);
        $this->assertSame(1, $capabilities->safeConcurrency);
        $this->assertSame(120, $capabilities->maxFetchesPerRun);
        $this->assertSame(3, $capabilities->recheckAfterDays);
        $this->assertSame(8 * 1024 * 1024, $capabilities->maxResponseBytes);
    }

    public function test_discover_follows_307_redirects_advances_cursor_and_drops_disallowed_or_off_host_locs(): void
    {
        $this->app->make(SetSourceEnabled::class)('just_join_it', true);
        $policy = $this->publishTestRate(60);

        Http::fake([
            'https://justjoin.it/sitemaps/active-jobs.xml' => Http::response('', 307, [
                'Location' => 'https://public.justjoin.com/justjoinit/sitemaps/active-jobs.xml',
            ]),
            'https://public.justjoin.com/justjoinit/sitemaps/active-jobs.xml' => Http::response(
                $this->fixture('sitemap-index-multi.xml'),
                200,
                ['Content-Type' => 'application/xml'],
            ),
            'https://justjoin.it/sitemaps/active-jobs/part0.xml' => Http::response('', 307, [
                'Location' => 'https://public.justjoin.com/justjoinit/sitemaps/active-jobs/part0.xml',
            ]),
            'https://public.justjoin.com/justjoinit/sitemaps/active-jobs/part0.xml' => Http::response(
                $this->fixture('sitemap-part0.xml'),
                200,
                ['Content-Type' => 'application/xml'],
            ),
            'https://justjoin.it/sitemaps/active-jobs/part1.xml' => Http::response('', 307, [
                'Location' => 'https://public.justjoin.com/justjoinit/sitemaps/active-jobs/part1.xml',
            ]),
            'https://public.justjoin.com/justjoinit/sitemaps/active-jobs/part1.xml' => Http::response(
                $this->fixture('sitemap-part1.xml'),
                200,
                ['Content-Type' => 'application/xml'],
            ),
        ]);

        $adapter = $this->app->make(SourceAdapterRegistry::class)->adapterFor('just_join_it');

        $indexPage = $adapter->discover(DiscoveryCursor::initial(), $policy);
        $this->assertSame([], $indexPage->references);
        $this->assertNotNull($indexPage->nextCursor);

        $part0Page = $adapter->discover($indexPage->nextCursor, $policy);
        $this->assertNotNull($part0Page->nextCursor);
        // 15 URLs in part0 fixture: 1 off-host (evil.example), 1 http://, and 1 /api/ are dropped -> 12 references.
        $this->assertCount(12, $part0Page->references);

        $inScopeIds = array_values(array_map(
            static fn ($ref): string => $ref->externalId,
            array_filter($part0Page->references, static fn ($ref): bool => $ref->inScope),
        ));
        $this->assertSame([
            'northwind-software-drupal-php-engineer-warszawa-php',
            'example-corp-react-developer-k-m--warszawa-javascript',
            'example-qa-senior-playwright-engineer-k-m--krakow-testing-38beb5a5',
            'codex-labs-backend-php-developer-gdansk-php-caf9881e',
        ], $inScopeIds);

        $part1Page = $adapter->discover($part0Page->nextCursor, $policy);
        $this->assertNull($part1Page->nextCursor);
        $this->assertCount(2, $part1Page->references);
        $this->assertTrue($part1Page->references[0]->inScope);
        $this->assertSame('second part symfony engineer poznan php', ReferenceSignals::of($part1Page->references[0])->title, 'A sitemap board offers the slug words as its title.');
        $this->assertSame('php', ReferenceSignals::of($part1Page->references[0])->category);
        $this->assertFalse($part1Page->references[1]->inScope);

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'evil.example')
            || str_contains($request->url(), '/api/')
            || str_starts_with($request->url(), 'http://'));
    }

    public function test_an_account_or_off_host_part_in_sitemap_index_throws_with_zero_requests_to_forbidden_url(): void
    {
        $this->app->make(SetSourceEnabled::class)('just_join_it', true);
        $policy = $this->publishTestRate(60);

        $maliciousIndex = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <sitemap><loc>https://justjoin.it/profile/active-jobs.xml</loc></sitemap>
</sitemapindex>
XML;

        Http::fake([
            'https://justjoin.it/sitemaps/active-jobs.xml' => Http::response($maliciousIndex, 200, ['Content-Type' => 'application/xml']),
        ]);

        $adapter = $this->app->make(SourceAdapterRegistry::class)->adapterFor('just_join_it');
        $indexPage = $adapter->discover(DiscoveryCursor::initial(), $policy);

        $this->assertNull($indexPage->nextCursor);
        $this->assertSame([], $indexPage->references);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/profile/'));
    }

    public function test_closed_polling_window_allows_zero_requests(): void
    {
        $this->app->make(SetSourceEnabled::class)('just_join_it', true);
        $this->clock->travelTo('2026-12-12 12:00:00');
        Http::fake();

        $adapter = $this->app->make(SourceAdapterRegistry::class)->adapterFor('just_join_it');

        try {
            $adapter->discover(DiscoveryCursor::initial(), $this->jjiPolicy());
            $this->fail('Expected PolicyBlocked outside working hours.');
        } catch (PolicyBlocked $failure) {
            $this->assertSame(DenialReason::OutsidePollingWindow, $failure->reason);
        }

        Http::assertNothingSent();
    }

    public function test_redirect_to_disallowed_path_or_host_is_blocked_after_hop_validation(): void
    {
        $this->app->make(SetSourceEnabled::class)('just_join_it', true);

        Http::fake([
            'https://justjoin.it/sitemaps/active-jobs.xml' => Http::response('', 307, [
                'Location' => 'https://justjoin.it/profile/settings',
            ]),
        ]);

        $adapter = $this->app->make(SourceAdapterRegistry::class)->adapterFor('just_join_it');

        try {
            $adapter->discover(DiscoveryCursor::initial(), $this->jjiPolicy());
            $this->fail('Expected redirect to an account page to be blocked.');
        } catch (PolicyBlocked $failure) {
            $this->assertSame(DenialReason::PathForbidden, $failure->reason);
        }

        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/profile/'));
    }

    public function test_fetch_maps_404_and_410_to_listing_unavailable_and_challenge_to_access_blocked(): void
    {
        $this->app->make(SetSourceEnabled::class)('just_join_it', true);
        $policy = $this->publishTestRate(60);

        $offerUrl = 'https://justjoin.it/job-offer/northwind-software-drupal-php-engineer-warszawa-php';
        $ref = new ListingReference(
            'just_join_it',
            'northwind-software-drupal-php-engineer-warszawa-php',
            $offerUrl,
        );

        Http::fake([
            $offerUrl => Http::sequence()
                ->push($this->fixture('not-found.html'), 404, ['Content-Type' => 'text/html'])
                ->push($this->fixture('not-found.html'), 410, ['Content-Type' => 'text/html'])
                ->push($this->fixture('challenge.html'), 200, ['Content-Type' => 'text/html']),
        ]);

        $adapter = $this->app->make(SourceAdapterRegistry::class)->adapterFor('just_join_it');

        try {
            $adapter->fetch($ref, $policy);
            $this->fail('Expected 404 ListingUnavailable.');
        } catch (\Throwable $unavailable) {
            $this->assertInstanceOf(ListingUnavailable::class, $unavailable);
            $this->assertSame(404, $unavailable->httpStatus);
        }

        try {
            $adapter->fetch($ref, $policy);
            $this->fail('Expected 410 ListingUnavailable.');
        } catch (\Throwable $unavailable) {
            $this->assertInstanceOf(ListingUnavailable::class, $unavailable);
            $this->assertSame(410, $unavailable->httpStatus);
        }

        try {
            $adapter->fetch($ref, $policy);
            $this->fail('Expected AccessBlocked on challenge page.');
        } catch (AccessBlocked $blocked) {
            $this->assertSame('http_200', $blocked->reasonCode);
        }
    }

    public function test_fetch_maps_an_expired_offer_page_answered_with_http_200_to_listing_unavailable(): void
    {
        $this->app->make(SetSourceEnabled::class)('just_join_it', true);
        $policy = $this->publishTestRate(60);

        $offerUrl = 'https://justjoin.it/job-offer/northwind-software-drupal-php-engineer-warszawa-php';
        $ref = new ListingReference('just_join_it', 'northwind-software-drupal-php-engineer-warszawa-php', $offerUrl);

        Http::fake([$offerUrl => Http::response($this->fixture('offer-expired.html'), 200, ['Content-Type' => 'text/html'])]);

        $adapter = $this->app->make(SourceAdapterRegistry::class)->adapterFor('just_join_it');

        try {
            $adapter->fetch($ref, $policy);
            $this->fail('Expected ListingUnavailable for an expired offer.');
        } catch (\Throwable $unavailable) {
            $this->assertInstanceOf(ListingUnavailable::class, $unavailable);
            $this->assertSame(410, $unavailable->httpStatus);
        }
    }

    public function test_per_source_8_mib_response_cap_accepts_3_mib_sitemap_and_rejects_oversized_response(): void
    {
        $this->app->make(SetSourceEnabled::class)('just_join_it', true);
        $policy = $this->publishTestRate(60);

        // Default sift.http.max_response_bytes is 2 MiB; 3 MiB succeeds only because JustJoinItAdapter declares 8 MiB.
        $threeMibBody = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .str_repeat('<!-- padding -->', 190_000)
            .'<url><loc>https://justjoin.it/job-offer/northwind-software-drupal-php-engineer-warszawa-php</loc></url></urlset>';
        $oversizedBody = str_repeat('x', (8 * 1024 * 1024) + 100);

        Http::fake([
            'https://justjoin.it/sitemaps/active-jobs.xml' => Http::sequence()
                ->push($threeMibBody, 200, ['Content-Type' => 'application/xml'])
                ->push($oversizedBody, 200, ['Content-Type' => 'application/xml'])
                ->push($threeMibBody, 200, ['Content-Type' => 'application/xml']),
        ]);

        $adapter = $this->app->make(SourceAdapterRegistry::class)->adapterFor('just_join_it');
        $page = $adapter->discover(DiscoveryCursor::initial(), $policy);
        $this->assertCount(1, $page->references);

        try {
            $adapter->discover(DiscoveryCursor::initial(), $policy);
            $this->fail('Expected > 8 MiB response to be rejected.');
        } catch (ResponseRejected $rejected) {
            $this->assertSame('too_large', $rejected->reasonCode);
        }

        // Also ensure a client built without the adapter's 8 MiB override enforces the default 2 MiB limit.
        try {
            $this->app->make(SourceHttpClientFactory::class)->forSource('just_join_it')->get('https://justjoin.it/sitemaps/active-jobs.xml');
            $this->fail('Expected default 2 MiB limit to reject 3 MiB response.');
        } catch (ResponseRejected $rejected) {
            $this->assertSame('too_large', $rejected->reasonCode);
        }
    }

    public function test_corrupt_offer_page_body_throws_parse_changed(): void
    {
        $this->app->make(SetSourceEnabled::class)('just_join_it', true);
        $policy = $this->publishTestRate(60);

        $url = 'https://justjoin.it/job-offer/codex-labs-backend-php-developer-gdansk-php-caf9881e';
        Http::fake([
            $url => Http::response($this->fixture('offer-missing-jsonld.html'), 200, ['Content-Type' => 'text/html']),
        ]);

        $adapter = $this->app->make(SourceAdapterRegistry::class)->adapterFor('just_join_it');

        try {
            $adapter->fetch(new ListingReference('just_join_it', 'codex-labs-backend-php-developer-gdansk-php-caf9881e', $url), $policy);
            $this->fail('Expected ParseChanged.');
        } catch (ParseChanged $failure) {
            $this->assertSame('missing_json_ld', $failure->reasonCode);
        }
    }
}
