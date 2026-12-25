<?php

namespace Tests\Feature\Sources;

use App\Modules\Ingestion\Application\Data\PollRequest;
use App\Modules\Ingestion\Application\DispatchDueSourcePolls;
use App\Modules\Ingestion\Application\RunSourcePoll;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Domain\RunSlot;
use App\Modules\Ingestion\Infrastructure\Jobs\PollSource;
use App\Modules\Sources\Application\Contracts\SourceAdapter;
use App\Modules\Sources\Application\Contracts\SourceAdapterFactory;
use App\Modules\Sources\Application\Contracts\SourceHttpClient;
use App\Modules\Sources\Application\Contracts\SourceHttpClientFactory;
use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\DiscoveryCursor;
use App\Modules\Sources\Application\Data\DiscoveryPage;
use App\Modules\Sources\Application\Data\ListingCandidate;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Application\Data\SourceCapabilities;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PolicyGate;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Application\SourceAdapterRegistry;
use App\Modules\Sources\Domain\AcquisitionMethod;
use App\Modules\Sources\Domain\CircuitBreaker;
use App\Modules\Sources\Domain\CircuitState;
use App\Modules\Sources\Domain\DenialReason;
use App\Modules\Sources\Domain\Failure\PolicyBlocked;
use App\Modules\Sources\Domain\Failure\ResponseRejected;
use App\Modules\Sources\Domain\Failure\RetryableTransport;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Modules\Sources\Infrastructure\Adapters\Fake\FakeSourceAdapter;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Shared\Clock\Clock;
use App\Shared\Http\HostResolver;
use App\Shared\Observability\CorrelationId;
use Database\Seeders\SourceSeeder;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeHostResolver;
use Tests\Support\FrozenClock;
use Tests\Support\PolicyFixtures;
use Tests\Support\ScriptedSourceAdapter;
use Tests\Support\ScriptedSourceAdapterFactory;
use Tests\TestCase;

class CircuitBreakerGateTest extends TestCase
{
    use RefreshDatabase;

    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = new FrozenClock('2026-12-11 12:00:00');
        $this->app->instance(Clock::class, $this->clock);
        $this->app->instance(HostResolver::class, new FakeHostResolver);
        $this->app->make(SourceSeeder::class)->setContainer($this->app)();
        $this->app->make(TaxonomySeeder::class)->setContainer($this->app)();
    }

    public function test_open_circuit_denies_requests_with_zero_http_io_and_recovers_via_half_open_probe(): void
    {
        config()->set('sift.circuit_breaker.consecutive_failed_runs', 2);
        config()->set('sift.circuit_breaker.initial_cooldown_seconds', 900);

        $state = new class
        {
            public bool $fail = true;
        };
        $adapter = new ScriptedSourceAdapter(
            new FakeSourceAdapter($this->clock),
            onDiscover: function () use ($state): DiscoveryPage {
                if ($state->fail) {
                    throw new RetryableTransport('503 upstream', 'fake_source', 'http_503');
                }

                return new DiscoveryPage([], null);
            },
        );
        $this->app->singleton(SourceAdapterRegistry::class, fn ($app): SourceAdapterRegistry => new SourceAdapterRegistry(
            ['fake_source' => new ScriptedSourceAdapterFactory($adapter)],
            $app->make(SourceHttpClientFactory::class),
        ));

        $poll = $this->app->make(RunSourcePoll::class);

        // Two failed final runs trip the circuit open.
        $poll(new PollRequest('fake_source', RunSlot::manual('slot-c-0001'), CorrelationId::generate()), 3, 3);
        $poll(new PollRequest('fake_source', RunSlot::manual('slot-c-0002'), CorrelationId::generate()), 3, 3);

        $source = Source::query()->where('code', 'fake_source')->sole();
        $this->assertSame(CircuitState::Open, $source->circuit_state);
        $this->assertSame(CircuitBreaker::REASON_FAILED_RUNS, $source->circuit_reason);
        $this->assertSame('degraded', $source->health_status, 'A short pause is not yet an incident.');

        // Gate denies, client sends zero requests, scheduler skips.
        Http::fake();
        $policy = $this->app->make(GetEffectivePolicy::class)('fake_source');
        $this->assertNotNull($policy);
        $decision = $this->app->make(PolicyGate::class)->evaluateSource($policy);
        $this->assertSame(DenialReason::CircuitOpen, $decision->reason);

        try {
            $this->app->make(SourceHttpClientFactory::class)->forSource('fake_source')->get('https://fake-source.test/jobs/1');
            $this->fail('Expected PolicyBlocked.');
        } catch (PolicyBlocked $blocked) {
            $this->assertSame(DenialReason::CircuitOpen, $blocked->reason);
        }

        Http::assertNothingSent();

        Queue::fake();
        $this->assertSame([], $this->app->make(DispatchDueSourcePolls::class)(CorrelationId::generate()));
        Queue::assertNothingPushed();

        // After 15 minutes cooldown, effective state is HalfOpen and scheduler dispatches a single probe.
        $this->clock->travelTo('2026-12-11 12:15:00');
        $this->assertSame(['fake_source'], $this->app->make(DispatchDueSourcePolls::class)(CorrelationId::generate()));
        Queue::assertPushed(PollSource::class, 1);

        // Probe succeeds -> circuit closes.
        $state->fail = false;
        $poll(new PollRequest('fake_source', RunSlot::manual('slot-c-0003'), CorrelationId::generate()), 1, 3);

        $source->refresh();
        $this->assertSame(CircuitState::Closed, $source->circuit_state);
        $this->assertSame('healthy', $source->health_status);
    }

    public function test_access_blocked_pauses_the_source_and_probes_again_by_itself(): void
    {
        Http::fake(['fake-source.test/*' => Http::response('Forbidden', 403)]);

        $this->app->make(PublishSourcePolicyVersion::class)('fake_source', PolicyFixtures::terms());
        $adapter = new ScriptedSourceAdapter(
            new FakeSourceAdapter($this->clock),
            onDiscover: function (): DiscoveryPage {
                $this->app->make(SourceHttpClientFactory::class)->forSource('fake_source')->get('https://fake-source.test/jobs/1');

                return new DiscoveryPage([], null);
            },
        );
        $this->app->singleton(SourceAdapterRegistry::class, fn ($app): SourceAdapterRegistry => new SourceAdapterRegistry(
            ['fake_source' => new ScriptedSourceAdapterFactory($adapter)],
            $app->make(SourceHttpClientFactory::class),
        ));

        $outcome = ($this->app->make(RunSourcePoll::class))(
            new PollRequest('fake_source', RunSlot::manual('slot-blk-0001'), CorrelationId::generate()),
            1,
            3,
        );

        $this->assertSame(IngestionRunStatus::Blocked, $outcome->status);
        $source = Source::query()->where('code', 'fake_source')->sole();
        $this->assertSame(CircuitState::Open, $source->circuit_state);
        $this->assertSame(CircuitBreaker::REASON_ACCESS_BLOCKED, $source->circuit_reason);
        $this->assertSame(3600, $source->circuit_cooldown_seconds);
        $this->assertSame('incident', $source->health_status);

        $gate = $this->app->make(PolicyGate::class);
        $this->clock->travelTo($this->clock->now()->addSeconds(3599));
        $policy = $this->app->make(GetEffectivePolicy::class)('fake_source');
        $this->assertNotNull($policy);
        $this->assertSame(DenialReason::CircuitOpen, $gate->evaluateSource($policy)->reason);

        $this->clock->travelTo($this->clock->now()->addSeconds(1));
        $this->assertTrue($gate->evaluateSource($policy)->isAllowed(), 'After the pause one probe run may contact the source.');

        // The probe is refused again: the pause doubles.
        ($this->app->make(RunSourcePoll::class))(
            new PollRequest('fake_source', RunSlot::manual('slot-blk-0002'), CorrelationId::generate()),
            1,
            3,
        );
        $this->assertSame(7200, $source->refresh()->circuit_cooldown_seconds);
    }

    public function test_per_source_max_response_bytes_accepts_large_sitemap_and_rejects_default_cap(): void
    {
        $this->app->make(PublishSourcePolicyVersion::class)('fake_source', PolicyFixtures::terms());
        $largeBody = str_repeat('x', 2_700_000);
        Http::fake(['fake-source.test/*' => Http::response($largeBody, 200, ['Content-Type' => 'application/xml'])]);

        // Default 2 MiB rejects 2.7 MB.
        try {
            $this->app->make(SourceHttpClientFactory::class)->forSource('fake_source')->get('https://fake-source.test/jobs/sitemap.xml');
            $this->fail('Expected ResponseRejected.');
        } catch (ResponseRejected $rejected) {
            $this->assertSame('too_large', $rejected->reasonCode);
        }

        // Adapter declaring 4 MiB accepts 2.7 MB through SourceAdapterRegistry.
        $factory = new class implements SourceAdapterFactory
        {
            public function make(SourceHttpClient $client): SourceAdapter
            {
                return new class($client) implements SourceAdapter
                {
                    public function __construct(private readonly SourceHttpClient $client) {}

                    public function capabilities(): SourceCapabilities
                    {
                        return new SourceCapabilities(
                            adapterVersion: '1.0.0',
                            acquisitionMethods: [AcquisitionMethod::Sitemap],
                            supportsIncrementalCursor: false,
                            requiresDetailFetch: false,
                            providesPublicationDate: false,
                            providesExpiration: false,
                            supportsRawRetention: false,
                            supportsDescriptionRetention: false,
                            allowsAiProcessing: false,
                            safeRequestsPerMinute: 2,
                            safeConcurrency: 1,
                            maxResponseBytes: 4 * 1024 * 1024,
                        );
                    }

                    public function discover(DiscoveryCursor $cursor, SourcePolicy $policy): DiscoveryPage
                    {
                        $response = $this->client->get('https://fake-source.test/jobs/sitemap.xml');

                        return new DiscoveryPage([], null, strlen($response->body));
                    }

                    public function fetch(ListingReference $reference, SourcePolicy $policy): AcquiredListing
                    {
                        throw new \LogicException('Unused');
                    }

                    public function normalize(AcquiredListing $listing, NormalizationContext $context): ListingCandidate
                    {
                        throw new \LogicException('Unused');
                    }
                };
            }
        };

        $registry = new SourceAdapterRegistry(['fake_source' => $factory], $this->app->make(SourceHttpClientFactory::class));
        $adapter = $registry->adapterFor('fake_source');
        $policy = $this->app->make(GetEffectivePolicy::class)('fake_source');
        $this->assertNotNull($policy);

        $page = $adapter->discover(DiscoveryCursor::initial(), $policy);
        $this->assertSame(2_700_000, $page->skippedOutOfScope);
    }
}
