<?php

namespace Tests\Feature\Sources;

use App\Modules\Ingestion\Application\Data\FetchRequest;
use App\Modules\Ingestion\Application\Data\PollRequest;
use App\Modules\Ingestion\Application\FetchListingDetail;
use App\Modules\Ingestion\Application\RunSourcePoll;
use App\Modules\Ingestion\Domain\FetchTaskState;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Domain\RunSlot;
use App\Modules\Ingestion\Infrastructure\Models\FetchTaskRecord;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Ingestion\Infrastructure\Models\RawSourceRecord;
use App\Modules\Listings\Application\Data\ContentVersions;
use App\Modules\Listings\Application\Data\ObservationContext;
use App\Modules\Listings\Application\Data\ObservedListing;
use App\Modules\Listings\Application\RecordListingObservation;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Listings\Domain\ObservationKind;
use App\Modules\Listings\Domain\ObservationOutcome;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Operations\Application\SourceHealthOverviewQuery;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Application\SetSourceEnabled;
use App\Modules\Sources\Domain\CircuitState;
use App\Modules\Sources\Domain\MetadataPermission;
use App\Modules\Sources\Domain\SourcePermissions;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Modules\Sources\Domain\SourcePolicyTerms;
use App\Modules\Sources\Infrastructure\Adapters\Bulldogjob\BulldogjobAdapter;
use App\Modules\Sources\Infrastructure\Adapters\JustJoinIt\JustJoinItAdapter;
use App\Modules\Sources\Infrastructure\Adapters\NoFluffJobs\NoFluffJobsAdapter;
use App\Modules\Sources\Infrastructure\Adapters\PracujPl\PracujPlAdapter;
use App\Modules\Sources\Infrastructure\Adapters\TheProtocol\TheProtocolAdapter;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Shared\Http\HostResolver;
use App\Shared\Observability\CorrelationId;
use ArrayObject;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakeHostResolver;
use Tests\Support\FrozenClock;
use Tests\Support\OperatesSources;
use Tests\Support\RunsArtisanCommands;
use Tests\Support\SourceDetailPages;
use Tests\TestCase;

/**
 * Per-source exit-gate audit (roadmap section 7) across all five implemented
 * adapters: just_join_it, no_fluff_jobs, bulldogjob, the_protocol, pracuj_pl.
 */
final class SourceExitGateTest extends TestCase
{
    use OperatesSources, RefreshDatabase, RunsArtisanCommands;

    private const CORRELATION = '4f2504e0-4f89-41d3-9a0c-0305e82c3309';

    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = $this->freezeClockAt('2026-12-11 10:00:00');
        $this->app->instance(HostResolver::class, new FakeHostResolver);
        $this->seedSources();
        $this->command('taxonomy:sync')->assertSuccessful();
    }

    /**
     * @return array<string, array{0: string}>
     */
    /**
     * @var array<string, string>
     */
    private const PARSER_VERSIONS = [
        'just_join_it' => JustJoinItAdapter::PARSER_VERSION,
        'no_fluff_jobs' => NoFluffJobsAdapter::PARSER_VERSION,
        'bulldogjob' => BulldogjobAdapter::PARSER_VERSION,
        'the_protocol' => TheProtocolAdapter::PARSER_VERSION,
        'pracuj_pl' => PracujPlAdapter::PARSER_VERSION,
    ];

    /**
     * @return array<string, array{string}>
     */
    public static function sourceProvider(): array
    {
        return [
            'just_join_it' => ['just_join_it'],
            'no_fluff_jobs' => ['no_fluff_jobs'],
            'bulldogjob' => ['bulldogjob'],
            'the_protocol' => ['the_protocol'],
            'pracuj_pl' => ['pracuj_pl'],
        ];
    }

    #[DataProvider('sourceProvider')]
    public function test_policy_gate_denies_disabled_unreviewed_expired_and_revoked_with_zero_http(string $code): void
    {
        Http::fake();
        Queue::fake();

        $slug = str_replace('_', '-', $code);

        // 1. Default seeded state is disabled -> 0 HTTP requests.
        $disabledPoll = $this->pollOnce($code, "gate-dis-{$slug}");
        $this->assertContains($disabledPoll->status, [IngestionRunStatus::Blocked, IngestionRunStatus::Cancelled]);
        Http::assertNothingSent();

        // 2. Enabled with Reviewing (unreviewed) -> 0 HTTP requests.
        $this->app->make(SetSourceEnabled::class)($code, true);
        $this->publishPolicy($code, status: SourcePolicyStatus::Reviewing, automatedAccess: false);
        $reviewingPoll = $this->pollOnce($code, "gate-rev-{$slug}");
        $this->assertContains($reviewingPoll->status, [IngestionRunStatus::Blocked, IngestionRunStatus::Cancelled]);
        Http::assertNothingSent();

        // 3. Enabled with expired nextReviewAt -> 0 HTTP requests.
        $this->publishPolicy(
            $code,
            status: SourcePolicyStatus::Restricted,
            automatedAccess: true,
            nextReviewAt: new DateTimeImmutable('2026-12-01T00:00:00Z'),
        );
        $expiredPoll = $this->pollOnce($code, "gate-exp-{$slug}");
        $this->assertContains($expiredPoll->status, [IngestionRunStatus::Blocked, IngestionRunStatus::Cancelled]);
        Http::assertNothingSent();

        // 4. Enabled with Revoked -> 0 HTTP requests.
        $this->publishPolicy($code, status: SourcePolicyStatus::Revoked, automatedAccess: true);
        $revokedPoll = $this->pollOnce($code, "gate-rvk-{$slug}");
        $this->assertContains($revokedPoll->status, [IngestionRunStatus::Blocked, IngestionRunStatus::Cancelled]);
        Http::assertNothingSent();
    }

    #[DataProvider('sourceProvider')]
    public function test_fixture_parse_idempotency_and_parser_version_bump_rule(string $code): void
    {
        Queue::fake();
        $this->configureSingleListScope($code);
        $this->app->make(SetSourceEnabled::class)($code, true);
        $this->publishPolicy($code, status: SourcePolicyStatus::Restricted, automatedAccess: true, rpm: 60);

        $this->fakeValidFixtures($code);

        $slug = str_replace('_', '-', $code);

        // Pass 1: parses fixtures cleanly, stores 0 raw bodies and 0 descriptions (this policy keeps neither), records the adapter's parser version.
        $run1 = $this->pollAndDrain($code, "parse-1-{$slug}");
        $this->assertContains($run1->status, [IngestionRunStatus::Succeeded, IngestionRunStatus::Partial]);

        $source = Source::query()->where('code', $code)->sole();
        $listingsCount = SourceListing::query()->where('source_id', $source->id)->count();
        $this->assertGreaterThan(0, $listingsCount);
        $this->assertSame($listingsCount, ListingSnapshot::query()->count());
        $this->assertSame(0, RawSourceRecord::query()->count());
        $this->assertSame(0, ListingSnapshot::query()->whereNotNull('description')->count());
        $this->assertSame(self::PARSER_VERSIONS[$code], ListingSnapshot::query()->firstOrFail()->parser_version);

        // Pass 2 (past recheck_after_days=3 with identical fixtures): observations only, zero extra snapshots.
        $this->clock->travelTo('2026-12-18 10:00:00');
        $this->pollAndDrain($code, "parse-2-{$slug}");
        $this->assertSame($listingsCount, ListingSnapshot::query()->count());

        // Parser version bump alone (identical normalized content) creates observation only, no extra snapshot.
        $recorder = $this->app->make(RecordListingObservation::class);
        $run3 = IngestionRunRecord::factory()->create(['source_id' => $source->id, 'source_policy_id' => $run1->source_policy_id]);
        $observed = new ObservedListing(
            sourceId: $source->id,
            externalId: 'parser-bump-check-'.$code,
            canonicalUrl: 'https://example.test/offer/'.$code,
            title: 'Senior PHP Developer',
            normalizedTitle: 'senior php developer',
            versions: new ContentVersions('1.0.0', '1.0.0', 'facets-1', 'core-3', 1),
            employerName: 'Acme Corp',
            workMode: ListingWorkMode::Remote,
            languageCodes: ['en'],
            publishedAt: new DateTimeImmutable('2026-12-11T10:00:00Z'),
        );
        $context1 = new ObservationContext($run1->id, ObservationKind::Detail, new DateTimeImmutable('2026-12-11T10:00:00Z'), 200);
        $firstRecord = $recorder($observed, $context1);
        $this->assertSame(ObservationOutcome::Created, $firstRecord->outcome);

        $bumpedObserved = new ObservedListing(
            sourceId: $source->id,
            externalId: 'parser-bump-check-'.$code,
            canonicalUrl: 'https://example.test/offer/'.$code,
            title: 'Senior PHP Developer',
            normalizedTitle: 'senior php developer',
            versions: new ContentVersions('1.0.0', '1.0.1', 'facets-1', 'core-3', 1),
            employerName: 'Acme Corp',
            workMode: ListingWorkMode::Remote,
            languageCodes: ['en'],
            publishedAt: new DateTimeImmutable('2026-12-11T10:00:00Z'),
        );
        $context2 = new ObservationContext($run3->id, ObservationKind::Detail, new DateTimeImmutable('2026-12-18T10:00:00Z'), 200);
        $secondRecord = $recorder($bumpedObserved, $context2);
        $this->assertSame(ObservationOutcome::Unchanged, $secondRecord->outcome);
        $this->assertSame($firstRecord->snapshotId, $secondRecord->snapshotId);
    }

    #[DataProvider('sourceProvider')]
    public function test_rate_limit_concurrency_failed_run_lifecycle_breaker_and_kill_switch(string $code): void
    {
        Queue::fake();
        $this->configureSingleListScope($code);

        // The seeded default rate is gentle (ADR 0011: 6 rpm, concurrency 1; the admin may change it in Settings).
        $defaultPolicy = $this->app->make(GetEffectivePolicy::class)($code)?->terms;
        $this->assertNotNull($defaultPolicy);
        $this->assertSame(1, $defaultPolicy->maxConcurrency);
        $this->assertSame(6, $defaultPolicy->requestsPerMinute);

        $this->app->make(SetSourceEnabled::class)($code, true);
        $this->publishPolicy($code, status: SourcePolicyStatus::Restricted, automatedAccess: true, rpm: 60);
        $state = $this->fakeSourceRoutes($code);

        $slug = str_replace('_', '-', $code);

        $this->pollAndDrain($code, "life-1-{$slug}");
        $source = Source::query()->where('code', $code)->sole();
        $initialCount = SourceListing::query()->where('source_id', $source->id)->count();
        $this->assertGreaterThan(0, $initialCount);

        // Failed run (HTTP 500) preserves missing_run_count=0 and Active lifecycle.
        $this->clock->travelTo('2026-12-11 14:00:00');
        $state['mode'] = 'fail';
        $failedRun = $this->pollOnce($code, "life-fail-{$slug}", 1, 1);
        $this->assertContains($failedRun->status, [IngestionRunStatus::Failed, IngestionRunStatus::Partial]);
        $this->assertSame(0, SourceListing::query()->where('source_id', $source->id)->where('missing_run_count', '>', 0)->count());
        $this->assertSame($initialCount, SourceListing::query()->where('source_id', $source->id)->where('lifecycle_status', LifecycleStatus::Active->value)->count());

        // Challenge page triggers Blocked status, opens circuit breaker, and surfaces in SourceHealthQuery.
        $this->clock->travelTo('2026-12-14 10:00:00');
        $state['mode'] = 'challenge';
        $blockedRun = $this->pollOnce($code, "life-blk-{$slug}");
        $this->assertSame(IngestionRunStatus::Blocked, $blockedRun->status);
        $this->assertSame(CircuitState::Open, $source->refresh()->circuit_state);

        $health = ($this->app->make(SourceHealthOverviewQuery::class))();
        $row = array_values(array_filter($health->rows, static fn ($s): bool => $s->code === $code));
        $this->assertCount(1, $row);
        $this->assertSame(CircuitState::Open->value, $row[0]->circuit?->state);

        // Kill switch disables immediately: subsequent poll cancels with 0 HTTP requests and keeps stored data.
        $this->app->make(SetSourceEnabled::class)($code, false);
        $beforeCount = count(Http::recorded());
        $killedRun = $this->pollOnce($code, "life-kill-{$slug}");
        $this->assertContains($killedRun->status, [IngestionRunStatus::Blocked, IngestionRunStatus::Cancelled]);
        $this->assertSame($beforeCount, count(Http::recorded()));
        $this->assertSame($initialCount, SourceListing::query()->where('source_id', $source->id)->count());
    }

    private function pollOnce(string $code, string $slot, int $attempt = 1, int $maxAttempts = 3): IngestionRunRecord
    {
        $outcome = $this->app->make(RunSourcePoll::class)(
            new PollRequest($code, RunSlot::manual($slot), CorrelationId::fromString(self::CORRELATION)),
            $attempt,
            $maxAttempts,
        );

        return IngestionRunRecord::query()->findOrFail($outcome->runId);
    }

    private function pollAndDrain(string $code, string $slot): IngestionRunRecord
    {
        $run = $this->pollOnce($code, $slot);
        $fetchHandler = $this->app->make(FetchListingDetail::class);

        while (true) {
            $openTasks = FetchTaskRecord::query()
                ->where('ingestion_run_id', $run->id)
                ->where('state', FetchTaskState::Pending)
                ->whereNotNull('activated_at')
                ->orderBy('created_at')
                ->get();

            if ($openTasks->isEmpty()) {
                break;
            }

            foreach ($openTasks as $task) {
                $notBefore = $task->not_before;

                if ($notBefore !== null && $notBefore->getTimestamp() > $this->clock->now()->getTimestamp()) {
                    $this->clock->travelTo($notBefore->toImmutable());
                }

                $result = $fetchHandler(new FetchRequest($task->id, $run->id, self::CORRELATION));

                if ($result->release) {
                    $this->clock->travelTo($this->clock->now()->addSeconds($result->releaseAfterSeconds));
                }
            }
        }

        return $run->refresh();
    }

    private function publishPolicy(
        string $code,
        SourcePolicyStatus $status,
        bool $automatedAccess,
        int $rpm = 2,
        ?DateTimeImmutable $nextReviewAt = null,
    ): void {
        $base = $this->app->make(GetEffectivePolicy::class)($code)?->terms;
        $this->assertNotNull($base);

        $this->app->make(PublishSourcePolicyVersion::class)($code, new SourcePolicyTerms(
            status: $status,
            acquisitionMethod: $base->acquisitionMethod,
            permissions: new SourcePermissions(
                automatedAccess: $automatedAccess,
                metadata: array_fill_keys(array_keys($base->permissions->metadata), MetadataPermission::Allowed),
            ),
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
            nextReviewAt: $nextReviewAt ?? $base->nextReviewAt,
            reviewer: $base->reviewer,
            decisionNotes: $base->decisionNotes,
            pollingWindow: $base->pollingWindow,
        ));
    }

    private function configureSingleListScope(string $code): void
    {
        match ($code) {
            'just_join_it' => config(['sift.sources.just_join_it.categories' => ['php']]),
            'no_fluff_jobs' => config(['sift.sources.no_fluff_jobs.lists' => ['php'], 'sift.sources.no_fluff_jobs.pages_per_list' => 1]),
            'bulldogjob' => config(['sift.sources.bulldogjob.lists' => ['PHP']]),
            'the_protocol' => config(['sift.sources.the_protocol.slug_keywords' => ['php']]),
            'pracuj_pl' => config(['sift.sources.pracuj_pl.keywords' => ['php'], 'sift.sources.pracuj_pl.pages_per_keyword' => 1]),
            default => null,
        };
    }

    private function fakeValidFixtures(string $code): void
    {
        $this->fakeSourceRoutes($code);
    }

    /**
     * @return ArrayObject<string, string>
     */
    private function fakeSourceRoutes(string $code): ArrayObject
    {
        $routes = match ($code) {
            'just_join_it' => [
                'https://justjoin.it/sitemaps/active-jobs.xml' => [200, $this->fixture('just_join_it', 'sitemap-index.xml'), ['Content-Type' => 'application/xml']],
                'https://justjoin.it/sitemaps/active-jobs/part0.xml' => [200, $this->fixture('just_join_it', 'sitemap-part0.xml'), ['Content-Type' => 'application/xml']],
                'https://justjoin.it/job-offer/northwind-software-drupal-php-engineer-warszawa-php' => [200, $this->fixture('just_join_it', 'offer-with-salary.html'), ['Content-Type' => 'text/html']],
                'https://justjoin.it/job-offer/codex-labs-backend-php-developer-gdansk-php-caf9881e' => [200, $this->fixture('just_join_it', 'offer-with-salary.html'), ['Content-Type' => 'text/html']],
            ],
            'no_fluff_jobs' => [
                'https://nofluffjobs.com/pl/php' => [200, $this->fixture('no_fluff_jobs', 'list-page-1.html'), ['Content-Type' => 'text/html']],
            ],
            'bulldogjob' => [
                'https://bulldogjob.pl/companies/jobs/s/skills,PHP' => [200, $this->fixture('bulldogjob', 'list-php.html'), ['Content-Type' => 'text/html']],
            ],
            'the_protocol' => [
                TheProtocolAdapter::SITEMAP_INDEX_URL => [200, $this->fixture('the_protocol', 'sitemap-index.xml'), ['Content-Type' => 'application/xml']],
                'https://static.theprotocol.it/sitemaps/CurrentOffers/sitemap1.xml' => [200, $this->fixture('the_protocol', 'sitemap-part1.xml'), ['Content-Type' => 'application/xml']],
                'https://theprotocol.it/szczegoly/praca/senior-php-laravel-developer-warszawa,oferta,11111111-1111-1111-1111-111111111111' => [200, $this->fixture('the_protocol', 'offer-php-full.html'), ['Content-Type' => 'text/html']],
            ],
            'pracuj_pl' => [
                'https://www.pracuj.pl/praca/php;kw' => [200, $this->fixture('pracuj_pl', 'list-php-page-1.html'), ['Content-Type' => 'text/html']],
            ],
            default => [],
        };

        $challenge = $this->fixture($code, 'challenge.html');
        /** @var ArrayObject<string, string> $state */
        $state = new ArrayObject(['mode' => 'valid']);

        Http::fake(static function (Request $request) use ($routes, $challenge, $state) {
            if ($state['mode'] === 'fail') {
                return Http::response('Server Error', 500, ['Content-Type' => 'text/plain']);
            }

            if ($state['mode'] === 'challenge') {
                return Http::response($challenge, 200, ['Content-Type' => 'text/html']);
            }

            if (($offer = SourceDetailPages::response($request->url())) !== null) {
                return $offer;
            }

            [$status, $body, $headers] = $routes[$request->url()] ?? [404, 'Not found', ['Content-Type' => 'text/plain']];

            return Http::response($body, $status, $headers);
        });

        return $state;
    }

    private function fixture(string $board, string $name): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/Sources/'.$board.'/'.$name));
    }
}
