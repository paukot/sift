<?php

namespace Tests\Feature\Sources;

use App\Modules\Sources\Application\Contracts\SourceHttpClientFactory;
use App\Modules\Sources\Application\Data\DiscoveryCursor;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Application\SetSourceEnabled;
use App\Modules\Sources\Application\SourceAdapterRegistry;
use App\Modules\Sources\Domain\DenialReason;
use App\Modules\Sources\Domain\Failure\PolicyBlocked;
use App\Modules\Sources\Domain\ListingUnavailable;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Modules\Sources\Domain\SourcePolicyTerms;
use App\Modules\Sources\Infrastructure\Adapters\TheProtocol\TheProtocolAdapter;
use App\Shared\Http\HostResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeHostResolver;
use Tests\Support\OperatesSources;
use Tests\TestCase;
use Throwable;

class TheProtocolAdapterTest extends TestCase
{
    use OperatesSources, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClockAt('2026-12-11 12:00:00');
        $this->app->instance(HostResolver::class, new FakeHostResolver);
        $this->seedSources();
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/Sources/the_protocol/'.$name));
    }

    private function policy(int $rpm = 60): SourcePolicy
    {
        $base = $this->app->make(GetEffectivePolicy::class)('the_protocol')?->terms;
        $this->assertNotNull($base);

        if ($rpm !== $base->requestsPerMinute) {
            $this->app->make(PublishSourcePolicyVersion::class)('the_protocol', new SourcePolicyTerms(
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
            ));
        }

        $policy = $this->app->make(GetEffectivePolicy::class)('the_protocol');
        $this->assertNotNull($policy);

        return $policy;
    }

    public function test_adapter_is_registered_in_all_environments_and_enforces_host_and_path_gates(): void
    {
        $this->app['env'] = 'production';
        $registry = $this->app->make(SourceAdapterRegistry::class);

        $this->assertTrue($registry->has('the_protocol'));
        $capabilities = $registry->adapterFor('the_protocol')->capabilities();
        $this->assertTrue($capabilities->requiresDetailFetch);
        $this->assertTrue($capabilities->providesPublicationDate);
        $this->assertFalse($capabilities->supportsDescriptionRetention);
        $this->assertSame(TheProtocolAdapter::MAX_SITEMAP_BYTES, $capabilities->maxResponseBytes);

        $this->app->make(SetSourceEnabled::class)('the_protocol', true);
        Http::fake([
            'https://theprotocol.it/sitemaps/CurrentOffers/sitemap_index.xml' => Http::response('ok', 200, ['Content-Type' => 'application/xml']),
            'https://static.theprotocol.it/sitemaps/CurrentOffers/sitemap1.xml' => Http::response('ok', 200, ['Content-Type' => 'application/xml']),
        ]);

        $client = $this->app->make(SourceHttpClientFactory::class)->forSource('the_protocol');
        $this->assertSame(200, $client->get(TheProtocolAdapter::SITEMAP_INDEX_URL)->status);
        $this->assertSame(200, $client->get('https://static.theprotocol.it/sitemaps/CurrentOffers/sitemap1.xml')->status);

        foreach ([
            'https://theprotocol.it/konto/ustawienia' => DenialReason::PathForbidden,
            'https://theprotocol.it/szczegoly/praca/php,oferta,1/aplikuj' => DenialReason::PathForbidden,
            'https://evil.example/szczegoly/praca/php,oferta,1' => DenialReason::HostNotAllowed,
        ] as $url => $expectedReason) {
            try {
                $client->get($url);
                $this->fail('Expected denial for '.$url);
            } catch (PolicyBlocked $failure) {
                $this->assertSame($expectedReason, $failure->reason, $url);
            }
        }
    }

    public function test_discover_walks_index_then_static_part_and_applies_keyword_scope(): void
    {
        $this->app->make(SetSourceEnabled::class)('the_protocol', true);
        config(['sift.sources.the_protocol.slug_keywords' => ['php', 'playwright']]);
        Http::fake([
            TheProtocolAdapter::SITEMAP_INDEX_URL => Http::response($this->fixture('sitemap-index.xml'), 200, ['Content-Type' => 'application/xml']),
            'https://static.theprotocol.it/sitemaps/CurrentOffers/sitemap1.xml' => Http::response($this->fixture('sitemap-part1.xml'), 200, ['Content-Type' => 'application/xml']),
        ]);

        $policy = $this->policy(60);
        $adapter = $this->app->make(SourceAdapterRegistry::class)->adapterFor('the_protocol');

        $page1 = $adapter->discover(DiscoveryCursor::initial(), $policy);
        $this->assertCount(0, $page1->references);
        $this->assertNotNull($page1->nextCursor);

        $page2 = $adapter->discover($page1->nextCursor, $policy);
        $this->assertNull($page2->nextCursor);
        $this->assertCount(3, $page2->references);
        $this->assertTrue($page2->references[0]->inScope);
        $this->assertTrue($page2->references[1]->inScope);
        $this->assertFalse($page2->references[2]->inScope);
    }

    public function test_redirect_to_disallowed_host_or_forbidden_path_is_blocked(): void
    {
        $this->app->make(SetSourceEnabled::class)('the_protocol', true);
        Http::fake([
            TheProtocolAdapter::SITEMAP_INDEX_URL => Http::response('', 302, [
                'Location' => 'https://theprotocol.it/login?next=sitemap',
            ]),
        ]);

        $client = $this->app->make(SourceHttpClientFactory::class)->forSource('the_protocol');

        try {
            $client->get(TheProtocolAdapter::SITEMAP_INDEX_URL);
            $this->fail('Expected redirect to the login page to be denied.');
        } catch (PolicyBlocked $failure) {
            $this->assertSame(DenialReason::PathForbidden, $failure->reason);
        }
    }

    public function test_fetch_maps_404_and_410_to_listing_unavailable(): void
    {
        $this->app->make(SetSourceEnabled::class)('the_protocol', true);
        Http::fake([
            'https://theprotocol.it/szczegoly/praca/*' => Http::sequence()
                ->push('Gone', 404, ['Content-Type' => 'text/html'])
                ->push('Gone', 410, ['Content-Type' => 'text/html']),
        ]);

        $policy = $this->policy(60);
        $adapter = $this->app->make(SourceAdapterRegistry::class)->adapterFor('the_protocol');
        $reference = new ListingReference('the_protocol', '11111111-1111-1111-1111-111111111111', 'https://theprotocol.it/szczegoly/praca/sample,oferta,11111111-1111-1111-1111-111111111111');

        try {
            $adapter->fetch($reference, $policy);
            $this->fail('Expected ListingUnavailable on 404.');
        } catch (Throwable $failure) {
            $this->assertInstanceOf(ListingUnavailable::class, $failure);
            $this->assertSame(404, $failure->httpStatus);
        }

        try {
            $adapter->fetch($reference, $policy);
            $this->fail('Expected ListingUnavailable on 410.');
        } catch (Throwable $failure) {
            $this->assertInstanceOf(ListingUnavailable::class, $failure);
            $this->assertSame(410, $failure->httpStatus);
        }
    }
}
