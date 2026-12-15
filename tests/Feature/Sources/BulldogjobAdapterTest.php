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
use App\Modules\Sources\Infrastructure\Adapters\Bulldogjob\BulldogjobAdapter;
use App\Shared\Http\HostResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeHostResolver;
use Tests\Support\FrozenClock;
use Tests\Support\OperatesSources;
use Tests\TestCase;

class BulldogjobAdapterTest extends TestCase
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
        return (string) file_get_contents(base_path('tests/Fixtures/Sources/bulldogjob/'.$name));
    }

    private function policy(int $rpm = 60): SourcePolicy
    {
        $base = $this->app->make(GetEffectivePolicy::class)('bulldogjob')?->terms;
        $this->assertNotNull($base);

        if ($rpm !== $base->requestsPerMinute) {
            $this->app->make(PublishSourcePolicyVersion::class)('bulldogjob', new SourcePolicyTerms(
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

        $policy = $this->app->make(GetEffectivePolicy::class)('bulldogjob');
        $this->assertNotNull($policy);

        return $policy;
    }

    public function test_adapter_is_registered_in_all_environments_and_declares_inline_capabilities(): void
    {
        $this->app['env'] = 'production';
        $registry = $this->app->make(SourceAdapterRegistry::class);

        $this->assertTrue($registry->has('bulldogjob'));
        $capabilities = $registry->adapterFor('bulldogjob')->capabilities();

        $this->assertSame(BulldogjobAdapter::ADAPTER_VERSION, $capabilities->adapterVersion);
        $this->assertFalse($capabilities->requiresDetailFetch);
        $this->assertTrue($capabilities->supportsIncrementalCursor);
        $this->assertFalse($capabilities->providesPublicationDate);
        $this->assertSame(2, $capabilities->safeRequestsPerMinute);
        $this->assertSame(4, $capabilities->maxDiscoveryPagesPerRun);
    }

    public function test_gate_allows_confirmed_comma_paths_and_denies_forbidden_and_unlisted_routes_with_zero_requests(): void
    {
        $this->app->make(SetSourceEnabled::class)('bulldogjob', true);
        $this->policy(60);
        Http::fake([
            'https://bulldogjob.pl/companies/jobs/s/skills,PHP' => Http::response('ok', 200, ['Content-Type' => 'text/html']),
        ]);

        $client = $this->app->make(SourceHttpClientFactory::class)->forSource('bulldogjob');
        $this->assertSame(200, $client->get('https://bulldogjob.pl/companies/jobs/s/skills,PHP')->status);

        foreach ([
            'https://bulldogjob.pl/feeds' => DenialReason::PathForbidden,
            'https://bulldogjob.pl/account' => DenialReason::PathForbidden,
            'https://bulldogjob.pl/withSalary,true' => DenialReason::PathForbidden,
            'https://bulldogjob.pl/salaryBrackets' => DenialReason::PathForbidden,
            'https://bulldogjob.pl/page/2' => DenialReason::PathForbidden,
            'https://bulldogjob.pl/api/jobs' => DenialReason::PathNotAllowed,
            'https://bulldogjob.pl/companies/jobs/100001-php-developer' => DenialReason::PathNotAllowed,
            'https://bulldogjob.pl/companies/jobs/s/skills,PHP/withSalary,true' => DenialReason::PathNotAllowed,
        ] as $deniedUrl => $expectedReason) {
            try {
                $client->get($deniedUrl);
                $this->fail('Expected denial for '.$deniedUrl);
            } catch (PolicyBlocked $blocked) {
                $this->assertSame($expectedReason, $blocked->reason, $deniedUrl);
            }
        }

        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $req): bool => str_contains($req->url(), '/feeds')
            || str_contains($req->url(), '/account')
            || str_contains($req->url(), '/api/')
            || str_contains($req->url(), 'withSalary'));
    }

    public function test_discover_walks_skills_deduplicates_and_inline_fetch_sends_no_request(): void
    {
        $this->app->make(SetSourceEnabled::class)('bulldogjob', true);
        config(['sift.sources.bulldogjob.lists' => ['PHP', 'TypeScript']]);
        $policy = $this->policy(60);

        Http::fake([
            'https://bulldogjob.pl/companies/jobs/s/skills,PHP' => Http::response($this->fixture('list-php.html'), 200, ['Content-Type' => 'text/html']),
            'https://bulldogjob.pl/companies/jobs/s/skills,TypeScript' => Http::response($this->fixture('list-oversized-total.html'), 200, ['Content-Type' => 'text/html']),
        ]);

        $adapter = $this->app->make(SourceAdapterRegistry::class)->adapterFor('bulldogjob');
        $p1 = $adapter->discover(DiscoveryCursor::initial(), $policy);
        $this->assertCount(6, $p1->references);
        $this->assertNotNull($p1->nextCursor);

        $p2 = $adapter->discover($p1->nextCursor, $policy);
        $this->assertCount(1, $p2->references);
        $this->assertNull($p2->nextCursor);

        $acquired = $adapter->fetch($p1->references[0], $policy);
        $this->assertNull($acquired->rawBody);
        $this->assertNull($acquired->httpStatus);
        Http::assertSentCount(2);
    }

    public function test_closed_window_sends_zero_requests(): void
    {
        $this->app->make(SetSourceEnabled::class)('bulldogjob', true);
        $policy = $this->policy(2);
        $this->clock->travelTo('2026-12-12 12:00:00');
        Http::fake();

        $adapter = $this->app->make(SourceAdapterRegistry::class)->adapterFor('bulldogjob');

        try {
            $adapter->discover(DiscoveryCursor::initial(), $policy);
            $this->fail('Expected OutsidePollingWindow refusal.');
        } catch (PolicyBlocked $blocked) {
            $this->assertSame(DenialReason::OutsidePollingWindow, $blocked->reason);
        }

        Http::assertNothingSent();
    }

    public function test_challenge_page_throws_access_blocked(): void
    {
        $this->app->make(SetSourceEnabled::class)('bulldogjob', true);
        $policy = $this->policy(2);
        Http::fake([
            'https://bulldogjob.pl/companies/jobs/s/skills,PHP' => Http::response($this->fixture('challenge.html'), 200, ['Content-Type' => 'text/html']),
        ]);

        $adapter = $this->app->make(SourceAdapterRegistry::class)->adapterFor('bulldogjob');

        $this->expectException(AccessBlocked::class);
        $adapter->discover(DiscoveryCursor::initial(), $policy);
    }
}
