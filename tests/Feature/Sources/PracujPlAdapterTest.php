<?php

namespace Tests\Feature\Sources;

use App\Modules\Sources\Application\Contracts\SourceHttpClientFactory;
use App\Modules\Sources\Application\Data\DiscoveryCursor;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Application\SetSourceEnabled;
use App\Modules\Sources\Application\SourceAdapterRegistry;
use App\Modules\Sources\Domain\DenialReason;
use App\Modules\Sources\Domain\Failure\AccessBlocked;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use App\Modules\Sources\Domain\Failure\PolicyBlocked;
use App\Modules\Sources\Domain\ListingUnavailable;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Modules\Sources\Domain\SourcePolicyTerms;
use App\Modules\Sources\Infrastructure\Adapters\PracujPl\PracujPlAdapter;
use App\Shared\Http\HostResolver;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeHostResolver;
use Tests\Support\FrozenClock;
use Tests\Support\OperatesSources;
use Tests\Support\SourceDetailPages;
use Tests\TestCase;

final class PracujPlAdapterTest extends TestCase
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
        return (string) file_get_contents(base_path('tests/Fixtures/Sources/pracuj_pl/'.$name));
    }

    private function policy(int $rpm = 60): SourcePolicy
    {
        $base = $this->app->make(GetEffectivePolicy::class)('pracuj_pl')?->terms;
        $this->assertNotNull($base);

        if ($rpm !== $base->requestsPerMinute) {
            $this->app->make(PublishSourcePolicyVersion::class)('pracuj_pl', new SourcePolicyTerms(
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

        $policy = $this->app->make(GetEffectivePolicy::class)('pracuj_pl');
        $this->assertNotNull($policy);

        return $policy;
    }

    public function test_adapter_is_registered_in_all_environments_and_fetches_offer_pages(): void
    {
        $this->app['env'] = 'production';
        $registry = $this->app->make(SourceAdapterRegistry::class);

        $this->assertTrue($registry->has('pracuj_pl'));
        $capabilities = $registry->adapterFor('pracuj_pl')->capabilities();

        $this->assertSame(PracujPlAdapter::ADAPTER_VERSION, $capabilities->adapterVersion);
        $this->assertTrue($capabilities->requiresDetailFetch);
        $this->assertSame(120, $capabilities->maxFetchesPerRun);
        $this->assertSame(3, $capabilities->recheckAfterDays);
        $this->assertTrue($capabilities->supportsIncrementalCursor);
        $this->assertTrue($capabilities->providesPublicationDate);
        $this->assertTrue($capabilities->providesExpiration);
        $this->assertTrue($capabilities->supportsRawRetention);
        $this->assertTrue($capabilities->supportsDescriptionRetention);
        $this->assertFalse($capabilities->allowsAiProcessing);
        $this->assertSame(2, $capabilities->safeRequestsPerMinute);
        $this->assertSame(10, $capabilities->maxDiscoveryPagesPerRun);
    }

    public function test_gate_allows_every_public_page_and_denies_account_and_apply_routes_with_zero_requests(): void
    {
        $this->app->make(SetSourceEnabled::class)('pracuj_pl', true);
        $this->policy(60);
        Http::fake([
            'https://www.pracuj.pl/praca/php;kw' => Http::response('ok', 200, ['Content-Type' => 'text/html']),
            'https://www.pracuj.pl/praca/php;kw?pn=2' => Http::response('ok', 200, ['Content-Type' => 'text/html']),
            'https://www.pracuj.pl/praca/senior-php,oferta,9001001' => Http::response('ok', 200, ['Content-Type' => 'text/html']),
        ]);

        $client = $this->app->make(SourceHttpClientFactory::class)->forSource('pracuj_pl');
        $this->assertSame(200, $client->get('https://www.pracuj.pl/praca/php;kw')->status);
        $this->assertSame(200, $client->get('https://www.pracuj.pl/praca/php;kw?pn=2')->status);
        // ADR 0011: offer pages are no longer outside the allowlist.
        $this->assertSame(200, $client->get('https://www.pracuj.pl/praca/senior-php,oferta,9001001')->status);

        foreach ([
            'https://www.pracuj.pl/konto/logowanie' => DenialReason::PathForbidden,
            'https://www.pracuj.pl/aplikuj/9001001' => DenialReason::PathForbidden,
            'https://www.pracuj.pl/aplikowanie/9001001' => DenialReason::PathForbidden,
            'https://pracuj.pl/praca/php;kw' => DenialReason::HostNotAllowed,
        ] as $deniedUrl => $expectedReason) {
            try {
                $client->get($deniedUrl);
                $this->fail('Expected denial for '.$deniedUrl);
            } catch (PolicyBlocked $blocked) {
                $this->assertSame($expectedReason, $blocked->reason, $deniedUrl);
            }
        }

        Http::assertSentCount(3);
        Http::assertNotSent(fn (Request $req): bool => str_contains($req->url(), '/konto/')
            || str_contains($req->url(), '/aplikuj/')
            || str_contains($req->url(), '/aplikowanie/'));
    }

    public function test_discover_paginates_deduplicates_and_fetch_reads_the_offer_page(): void
    {
        $this->app->make(SetSourceEnabled::class)('pracuj_pl', true);
        config([
            'sift.sources.pracuj_pl.keywords' => ['php', 'laravel'],
            'sift.sources.pracuj_pl.pages_per_keyword' => 2,
        ]);
        $policy = $this->policy(60);

        Http::fake([
            'https://www.pracuj.pl/praca/php;kw' => Http::response($this->fixture('list-php-page-1.html'), 200, ['Content-Type' => 'text/html']),
            'https://www.pracuj.pl/praca/php;kw?pn=2' => Http::response($this->fixture('list-php-page-2.html'), 200, ['Content-Type' => 'text/html']),
            'https://www.pracuj.pl/praca/laravel;kw' => Http::response($this->fixture('list-empty.html'), 200, ['Content-Type' => 'text/html']),
            ...SourceDetailPages::stubs(['https://www.pracuj.pl/praca/senior-php-laravel-developer-warszawa,oferta,9001001' => 'offer-full.html']),
        ]);

        $adapter = $this->app->make(SourceAdapterRegistry::class)->adapterFor('pracuj_pl');

        $p1 = $adapter->discover(DiscoveryCursor::initial(), $policy);
        $this->assertCount(4, $p1->references);
        $this->assertNotNull($p1->nextCursor);

        // Page 2 has duplicate 9001001 and new 9001004.
        $p2 = $adapter->discover($p1->nextCursor, $policy);
        $this->assertCount(1, $p2->references);
        $this->assertSame('9001004', $p2->references[0]->externalId);
        $this->assertNotNull($p2->nextCursor);

        // Keyword 2 returns empty list (maxPages=1), ending discovery.
        $p3 = $adapter->discover($p2->nextCursor, $policy);
        $this->assertCount(0, $p3->references);
        $this->assertNull($p3->nextCursor);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $p1->references[0]->hints['list_fingerprint']);

        $context = new NormalizationContext('pracuj_pl', $policy->version, PracujPlAdapter::PARSER_VERSION, new DateTimeImmutable('2026-12-11T12:00:00Z'), mayKeepDescription: true);
        $acquired = $adapter->fetch($p1->references[0], $policy);
        $this->assertSame(200, $acquired->httpStatus);
        $this->assertStringContainsString('jobOffer', (string) $acquired->rawBody);

        // The offer page adds what the list card lacks: every level, contract, work mode and city.
        $candidate = $adapter->normalize($acquired, $context);
        $this->assertSame('9001001', $candidate->externalId);
        $this->assertSame('Senior PHP / Laravel Developer', $candidate->title);
        $this->assertSame('Northwind Sp. z o.o.', $candidate->companyName);
        $this->assertSame(['Hybrid', 'Remote'], $candidate->workModeLabels);
        $this->assertSame(['Mid', 'Senior'], $candidate->seniorityLabels);
        $this->assertSame(['B2B', 'Employment'], $candidate->contractLabels);
        $this->assertSame(['Warszawa', 'Gdańsk'], $candidate->locationTexts);
        $this->assertSame(['PHP' => 'required', 'Laravel' => 'required', 'Vue.js' => 'optional'], $candidate->technologyRequirements);
        $this->assertSame(1_800_000, $candidate->salaries[0]->minMinor);
        $this->assertSame('net_plus_vat', $candidate->salaries[0]->taxBasis);
        $this->assertStringContainsString('We build a synthetic logistics platform.', (string) $candidate->description);
        $this->assertStringContainsString('• Design APIs', (string) $candidate->description);
        $this->assertStringNotContainsString('Vue.js', (string) $candidate->description);
        $this->assertNotContains('list_page_truncated', $candidate->warnings);

        // A page that only adds a description leaves the list card's fields in place.
        $other = $adapter->normalize($adapter->fetch($p1->references[1], $policy), $context);
        $this->assertSame('9001002', $other->externalId);
        $this->assertSame([], $other->technologyRequirements, 'List-card technologies stay mentioned.');
        $this->assertStringContainsString('Synthetic project text.', (string) $other->description);

        // Malformed row (missing companyName) raises InvalidDomainData.
        try {
            $adapter->normalize($adapter->fetch($p1->references[3], $policy), $context);
            $this->fail('Expected InvalidDomainData.');
        } catch (InvalidDomainData $failure) {
            $this->assertSame('company_missing', $failure->reasonCode);
        }

        Http::assertSentCount(6);
    }

    public function test_an_inactive_offer_page_is_unavailable(): void
    {
        $this->app->make(SetSourceEnabled::class)('pracuj_pl', true);
        config(['sift.sources.pracuj_pl.keywords' => ['php'], 'sift.sources.pracuj_pl.pages_per_keyword' => 1]);
        $policy = $this->policy(60);
        $inactive = str_replace('"isActive": true', '"isActive": false', $this->fixture('offer-full.html'));

        Http::fake([
            'https://www.pracuj.pl/praca/php;kw' => Http::response($this->fixture('list-php-page-1.html'), 200, ['Content-Type' => 'text/html']),
            'https://www.pracuj.pl/praca/*,oferta,*' => Http::response($inactive, 200, ['Content-Type' => 'text/html']),
        ]);

        $adapter = $this->app->make(SourceAdapterRegistry::class)->adapterFor('pracuj_pl');
        $reference = $adapter->discover(DiscoveryCursor::initial(), $policy)->references[0];

        $this->expectException(ListingUnavailable::class);
        $adapter->fetch($reference, $policy);
    }

    public function test_closed_window_sends_zero_requests(): void
    {
        $this->app->make(SetSourceEnabled::class)('pracuj_pl', true);
        config(['sift.sources.pracuj_pl.keywords' => ['php'], 'sift.sources.pracuj_pl.pages_per_keyword' => 1]);
        $policy = $this->policy(60);

        $this->clock->travelTo('2026-12-12 12:00:00');
        Http::fake();

        $adapter = $this->app->make(SourceAdapterRegistry::class)->adapterFor('pracuj_pl');

        try {
            $adapter->discover(DiscoveryCursor::initial(), $policy);
            $this->fail('Expected outside_polling_window denial.');
        } catch (PolicyBlocked $blocked) {
            $this->assertSame(DenialReason::OutsidePollingWindow, $blocked->reason);
        }

        Http::assertNothingSent();
    }

    public function test_cloudflare_challenge_throws_access_blocked(): void
    {
        $this->app->make(SetSourceEnabled::class)('pracuj_pl', true);
        config(['sift.sources.pracuj_pl.keywords' => ['php'], 'sift.sources.pracuj_pl.pages_per_keyword' => 1]);
        $policy = $this->policy(2);

        Http::fake([
            'https://www.pracuj.pl/praca/php;kw' => Http::response($this->fixture('challenge.html'), 200, ['Content-Type' => 'text/html']),
        ]);

        $adapter = $this->app->make(SourceAdapterRegistry::class)->adapterFor('pracuj_pl');

        $this->expectException(AccessBlocked::class);
        $adapter->discover(DiscoveryCursor::initial(), $policy);
    }
}
