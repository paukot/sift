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
use App\Modules\Sources\Domain\Failure\PolicyBlocked;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Modules\Sources\Domain\SourcePolicyTerms;
use App\Modules\Sources\Infrastructure\Adapters\Bulldogjob\BulldogjobAdapter;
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

    public function test_adapter_is_registered_in_all_environments_and_fetches_offer_pages(): void
    {
        $this->app['env'] = 'production';
        $registry = $this->app->make(SourceAdapterRegistry::class);

        $this->assertTrue($registry->has('bulldogjob'));
        $capabilities = $registry->adapterFor('bulldogjob')->capabilities();

        $this->assertSame(BulldogjobAdapter::ADAPTER_VERSION, $capabilities->adapterVersion);
        $this->assertTrue($capabilities->requiresDetailFetch);
        $this->assertSame(120, $capabilities->maxFetchesPerRun);
        $this->assertSame(3, $capabilities->recheckAfterDays);
        $this->assertTrue($capabilities->supportsIncrementalCursor);
        $this->assertTrue($capabilities->providesPublicationDate);
        $this->assertSame(2, $capabilities->safeRequestsPerMinute);
        $this->assertSame(4, $capabilities->maxDiscoveryPagesPerRun);
    }

    public function test_gate_allows_every_public_page_and_denies_account_pages_and_other_hosts_with_zero_requests(): void
    {
        $this->app->make(SetSourceEnabled::class)('bulldogjob', true);
        $this->policy(60);
        Http::fake([
            'https://bulldogjob.pl/companies/jobs/s/skills,PHP' => Http::response('ok', 200, ['Content-Type' => 'text/html']),
            'https://bulldogjob.pl/companies/jobs/100001-php-developer' => Http::response('ok', 200, ['Content-Type' => 'text/html']),
        ]);

        $client = $this->app->make(SourceHttpClientFactory::class)->forSource('bulldogjob');
        // ADR 0011: every page of the board's host may be read, not only the skill lists.
        $this->assertSame(200, $client->get('https://bulldogjob.pl/companies/jobs/s/skills,PHP')->status);
        $this->assertSame(200, $client->get('https://bulldogjob.pl/companies/jobs/100001-php-developer')->status);

        foreach ([
            'https://bulldogjob.pl/account' => DenialReason::PathForbidden,
            'https://bulldogjob.pl/auth/login' => DenialReason::PathForbidden,
            'https://bulldogjob.pl/companies/jobs/100001-php-developer/apply' => DenialReason::PathForbidden,
            'https://api.bulldogjob.pl/jobs' => DenialReason::HostNotAllowed,
        ] as $deniedUrl => $expectedReason) {
            try {
                $client->get($deniedUrl);
                $this->fail('Expected denial for '.$deniedUrl);
            } catch (PolicyBlocked $blocked) {
                $this->assertSame($expectedReason, $blocked->reason, $deniedUrl);
            }
        }

        Http::assertSentCount(2);
        Http::assertNotSent(fn (Request $req): bool => str_contains($req->url(), '/account')
            || str_contains($req->url(), '/auth')
            || str_contains($req->url(), '/apply')
            || str_contains($req->url(), 'api.bulldogjob.pl'));
    }

    public function test_discover_walks_skills_deduplicates_and_fetch_reads_the_offer_page(): void
    {
        $this->app->make(SetSourceEnabled::class)('bulldogjob', true);
        config(['sift.sources.bulldogjob.lists' => ['PHP', 'TypeScript']]);
        $policy = $this->policy(60);

        Http::fake([
            'https://bulldogjob.pl/companies/jobs/s/skills,PHP' => Http::response($this->fixture('list-php.html'), 200, ['Content-Type' => 'text/html']),
            'https://bulldogjob.pl/companies/jobs/s/skills,TypeScript' => Http::response($this->fixture('list-oversized-total.html'), 200, ['Content-Type' => 'text/html']),
            ...SourceDetailPages::stubs(['https://bulldogjob.pl/companies/jobs/100001-php-developer-gdansk-northwind' => 'offer-full.html']),
        ]);

        $adapter = $this->app->make(SourceAdapterRegistry::class)->adapterFor('bulldogjob');
        $p1 = $adapter->discover(DiscoveryCursor::initial(), $policy);
        $this->assertCount(6, $p1->references);
        $this->assertNotNull($p1->nextCursor);

        $p2 = $adapter->discover($p1->nextCursor, $policy);
        $this->assertCount(1, $p2->references);
        $this->assertNull($p2->nextCursor);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $p1->references[0]->hints['list_fingerprint']);

        $acquired = $adapter->fetch($p1->references[0], $policy);
        $this->assertSame(200, $acquired->httpStatus);
        $this->assertStringContainsString('Job:100001', (string) $acquired->rawBody);
        Http::assertSentCount(3);

        // The offer page has what the list truncates: every work mode, city and contract salary.
        $context = new NormalizationContext('bulldogjob', $policy->version, BulldogjobAdapter::PARSER_VERSION, new DateTimeImmutable('2026-12-11T12:00:00Z'), mayKeepDescription: true);
        $candidate = $adapter->normalize($acquired, $context);

        $this->assertSame('100001', $candidate->externalId);
        $this->assertSame(['medium'], $candidate->seniorityLabels);
        $this->assertSame(['Gdańsk', 'London'], $candidate->locationTexts);
        $this->assertCount(3, $candidate->workModeLabels);
        $this->assertCount(2, $candidate->salaries);
        $this->assertSame([], $candidate->technologyRequirements, 'Bulldogjob does not say which skills are required.');
        $this->assertSame([1_600_000, 2_200_000], [$candidate->salaries[0]->minMinor, $candidate->salaries[0]->maxMinor]);
        $this->assertNotContains('list_page_truncated', $candidate->warnings);
        $this->assertNotContains('work_mode_from_remote_possible', $candidate->warnings);
        $this->assertStringContainsString("About the project\n\nSynthetic e-commerce platform.", (string) $candidate->description);
        $this->assertStringContainsString('• 3+ years with PHP', (string) $candidate->description);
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
