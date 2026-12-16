<?php

namespace Tests\Feature\Sources;

use App\Modules\Sources\Application\Contracts\SourceHttpClientFactory;
use App\Modules\Sources\Application\Data\DiscoveryCursor;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Application\SetSourceEnabled;
use App\Modules\Sources\Application\SourceAdapterRegistry;
use App\Modules\Sources\Domain\DenialReason;
use App\Modules\Sources\Domain\Failure\AccessBlocked;
use App\Modules\Sources\Domain\Failure\PolicyBlocked;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Modules\Sources\Domain\SourcePolicyTerms;
use App\Modules\Sources\Infrastructure\Adapters\NoFluffJobs\NoFluffJobsAdapter;
use App\Shared\Http\HostResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeHostResolver;
use Tests\Support\FrozenClock;
use Tests\Support\OperatesSources;
use Tests\TestCase;

class NoFluffJobsAdapterTest extends TestCase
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
        return (string) file_get_contents(base_path('tests/Fixtures/Sources/no_fluff_jobs/'.$name));
    }

    private function policy(int $rpm = 60): SourcePolicy
    {
        $base = $this->app->make(GetEffectivePolicy::class)('no_fluff_jobs')?->terms;
        $this->assertNotNull($base);

        if ($rpm !== $base->requestsPerMinute) {
            $this->app->make(PublishSourcePolicyVersion::class)('no_fluff_jobs', new SourcePolicyTerms(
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

        $policy = $this->app->make(GetEffectivePolicy::class)('no_fluff_jobs');
        $this->assertNotNull($policy);

        return $policy;
    }

    public function test_adapter_is_registered_in_all_environments_with_inline_capabilities(): void
    {
        $this->app['env'] = 'production';
        $registry = $this->app->make(SourceAdapterRegistry::class);

        $this->assertTrue($registry->has('no_fluff_jobs'));
        $capabilities = $registry->adapterFor('no_fluff_jobs')->capabilities();

        $this->assertSame(NoFluffJobsAdapter::ADAPTER_VERSION, $capabilities->adapterVersion);
        $this->assertFalse($capabilities->requiresDetailFetch);
        $this->assertTrue($capabilities->supportsIncrementalCursor);
        $this->assertFalse($capabilities->providesPublicationDate);
        $this->assertFalse($capabilities->supportsRawRetention);
        $this->assertFalse($capabilities->supportsDescriptionRetention);
        $this->assertFalse($capabilities->allowsAiProcessing);
        $this->assertSame(2, $capabilities->safeRequestsPerMinute);
        $this->assertSame(15, $capabilities->maxDiscoveryPagesPerRun);
    }

    public function test_policy_gate_allows_every_public_page_and_denies_account_pages_and_other_hosts(): void
    {
        $this->app->make(SetSourceEnabled::class)('no_fluff_jobs', true);
        $this->policy(60);
        Http::fake([
            'https://nofluffjobs.com/pl/php' => Http::response('ok', 200, ['Content-Type' => 'text/html']),
            'https://nofluffjobs.com/pl/php?page=2' => Http::response('ok', 200, ['Content-Type' => 'text/html']),
            'https://nofluffjobs.com/pl/job/senior-php-developer' => Http::response('ok', 200, ['Content-Type' => 'text/html']),
        ]);

        $client = $this->app->make(SourceHttpClientFactory::class)->forSource('no_fluff_jobs');
        $this->assertSame(200, $client->get('https://nofluffjobs.com/pl/php')->status);
        $this->assertSame(200, $client->get('https://nofluffjobs.com/pl/php?page=2')->status);
        // ADR 0011: job pages are no longer outside the allowlist.
        $this->assertSame(200, $client->get('https://nofluffjobs.com/pl/job/senior-php-developer')->status);

        foreach ([
            'https://nofluffjobs.com/account/settings' => DenialReason::PathForbidden,
            'https://nofluffjobs.com/login' => DenialReason::PathForbidden,
            'https://nofluffjobs.com/pl/job/senior-php-developer/apply' => DenialReason::PathForbidden,
            'https://api.nofluffjobs.com/search' => DenialReason::HostNotAllowed,
        ] as $deniedUrl => $expectedReason) {
            try {
                $client->get($deniedUrl);
                $this->fail('Expected denial for '.$deniedUrl);
            } catch (PolicyBlocked $blocked) {
                $this->assertSame($expectedReason, $blocked->reason, $deniedUrl);
            }
        }

        Http::assertSentCount(3);
        Http::assertNotSent(fn (Request $req): bool => str_contains($req->url(), '/account/')
            || str_contains($req->url(), '/login')
            || str_contains($req->url(), '/apply')
            || str_contains($req->url(), 'api.nofluffjobs.com'));
    }

    public function test_cumulative_paging_deduplicates_slugs_stops_when_no_new_slugs_appear_and_fetch_sends_zero_requests(): void
    {
        $this->app->make(SetSourceEnabled::class)('no_fluff_jobs', true);
        config(['sift.sources.no_fluff_jobs.lists' => ['php', 'laravel']]);
        config(['sift.sources.no_fluff_jobs.pages_per_list' => 3]);
        $policy = $this->policy(60);

        Http::fake([
            'https://nofluffjobs.com/pl/php' => Http::response($this->fixture('list-page-1.html'), 200, ['Content-Type' => 'text/html']),
            'https://nofluffjobs.com/pl/php?page=2' => Http::response($this->fixture('list-page-2-cumulative.html'), 200, ['Content-Type' => 'text/html']),
            // Page 3 repeats page 2 identically -> 0 new slugs -> advance early or finish cleanly
            'https://nofluffjobs.com/pl/php?page=3' => Http::response($this->fixture('list-page-2-cumulative.html'), 200, ['Content-Type' => 'text/html']),
            'https://nofluffjobs.com/pl/laravel' => Http::response($this->fixture('list-empty.html'), 200, ['Content-Type' => 'text/html']),
        ]);

        $adapter = $this->app->make(SourceAdapterRegistry::class)->adapterFor('no_fluff_jobs');

        $p1 = $adapter->discover(DiscoveryCursor::initial(), $policy);
        $this->assertCount(5, $p1->references);
        $this->assertNotNull($p1->nextCursor);

        $p2 = $adapter->discover($p1->nextCursor, $policy);
        // Cumulative page 2 repeats 4 cards and adds only 2 new slugs; those 4 are NOT re-emitted.
        $this->assertCount(2, $p2->references);
        $this->assertSame([
            'lead-phpunit-engineer-alpha-remote',
            'senior-laravel-architect-delta-gdansk',
        ], array_map(static fn ($r): string => $r->externalId, $p2->references));
        $this->assertNotNull($p2->nextCursor);

        $p3 = $adapter->discover($p2->nextCursor, $policy);
        $this->assertSame([], $p3->references);
        $this->assertNotNull($p3->nextCursor);

        // Laravel page 1 is empty -> 0 new slugs -> stops without fetching laravel?page=2
        $p4 = $adapter->discover($p3->nextCursor, $policy);
        $this->assertSame([], $p4->references);
        $this->assertNull($p4->nextCursor);

        Http::assertSentCount(4);

        // Inline fetch() sends zero network requests.
        $acquired = $adapter->fetch($p1->references[0], $policy);
        $this->assertNull($acquired->rawBody);
        $this->assertNull($acquired->httpStatus);
        Http::assertSentCount(4);
    }

    public function test_closed_window_sends_zero_requests(): void
    {
        $this->app->make(SetSourceEnabled::class)('no_fluff_jobs', true);
        $policy = $this->policy(2);

        $this->clock->travelTo('2026-12-12 12:00:00');
        Http::fake();
        $adapter = $this->app->make(SourceAdapterRegistry::class)->adapterFor('no_fluff_jobs');

        try {
            $adapter->discover(DiscoveryCursor::initial(), $policy);
            $this->fail('Expected closed window refusal.');
        } catch (PolicyBlocked $blocked) {
            $this->assertSame(DenialReason::OutsidePollingWindow, $blocked->reason);
        }

        Http::assertNothingSent();
    }

    public function test_challenge_page_throws_access_blocked(): void
    {
        $this->app->make(SetSourceEnabled::class)('no_fluff_jobs', true);
        $policy = $this->policy(2);

        Http::fake([
            'https://nofluffjobs.com/pl/php' => Http::response($this->fixture('challenge.html'), 200, ['Content-Type' => 'text/html']),
        ]);

        $adapter = $this->app->make(SourceAdapterRegistry::class)->adapterFor('no_fluff_jobs');

        $this->expectException(AccessBlocked::class);
        $adapter->discover(DiscoveryCursor::initial(), $policy);
    }
}
