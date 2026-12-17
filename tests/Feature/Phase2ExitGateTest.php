<?php

namespace Tests\Feature;

use App\Modules\Ingestion\Application\Data\FetchRequest;
use App\Modules\Ingestion\Application\Data\PollLimits;
use App\Modules\Ingestion\Application\Data\PollRequest;
use App\Modules\Ingestion\Application\FetchListingDetail;
use App\Modules\Ingestion\Application\RunSourcePoll;
use App\Modules\Ingestion\Domain\FetchTaskState;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Domain\RunSlot;
use App\Modules\Ingestion\Infrastructure\Models\FetchTaskRecord;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Ingestion\Infrastructure\Models\QuarantinedRecord;
use App\Modules\Ingestion\Infrastructure\Models\RawSourceRecord;
use App\Modules\Listings\Domain\ChangeMateriality;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Infrastructure\Models\ListingChangeEvent;
use App\Modules\Listings\Infrastructure\Models\ListingObservation;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Application\SetSourceEnabled;
use App\Modules\Sources\Domain\CircuitState;
use App\Modules\Sources\Domain\SourcePolicyTerms;
use App\Modules\Sources\Infrastructure\Adapters\TheProtocol\TheProtocolAdapter;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Shared\Http\HostResolver;
use App\Shared\Observability\CorrelationId;
use ArrayObject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeHostResolver;
use Tests\Support\FrozenClock;
use Tests\Support\OperatesSources;
use Tests\Support\RunsArtisanCommands;
use Tests\Support\SourceDetailPages;
use Tests\TestCase;

/**
 * Phase 2 exit gate: verifies end-to-end policy-gated canonical ingestion across
 * all four implemented real adapters (just_join_it, no_fluff_jobs, bulldogjob,
 * the_protocol) using Http::fake and FrozenClock with zero network access.
 */
class Phase2ExitGateTest extends TestCase
{
    use OperatesSources, RefreshDatabase, RunsArtisanCommands;

    private const CORRELATION = '3f2504e0-4f89-41d3-9a0c-0305e82c3301';

    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = $this->freezeClockAt('2026-12-11 10:00:00');
        $this->app->instance(HostResolver::class, new FakeHostResolver);
        $this->seedSources();
        $this->command('taxonomy:sync')->assertSuccessful();
    }

    private function fixture(string $board, string $name): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/Sources/'.$board.'/'.$name));
    }

    private function enableWithHighRate(string $code, int $rpm = 60): void
    {
        $this->app->make(SetSourceEnabled::class)($code, true);
        $base = $this->app->make(GetEffectivePolicy::class)($code)?->terms;
        $this->assertNotNull($base);

        $this->app->make(PublishSourcePolicyVersion::class)($code, new SourcePolicyTerms(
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

    private function pollAndDrain(string $code, string $slotToken, int $attempt = 1, int $maxAttempts = 3): IngestionRunRecord
    {
        $outcome = $this->app->make(RunSourcePoll::class)(
            new PollRequest($code, RunSlot::manual($slotToken), CorrelationId::fromString(self::CORRELATION)),
            $attempt,
            $maxAttempts,
        );

        $fetchHandler = $this->app->make(FetchListingDetail::class);

        while (true) {
            $openTasks = FetchTaskRecord::query()
                ->where('ingestion_run_id', $outcome->runId)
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

                $result = $fetchHandler(new FetchRequest($task->id, $outcome->runId, self::CORRELATION));

                if ($result->release) {
                    $this->clock->travelTo($this->clock->now()->addSeconds($result->releaseAfterSeconds));
                }
            }
        }

        return IngestionRunRecord::query()->findOrFail($outcome->runId);
    }

    public function test_all_four_adapters_are_idempotent_record_single_mutation_and_keep_raw_pages_and_descriptions(): void
    {
        Queue::fake();

        config([
            'sift.sources.just_join_it.categories' => ['php', 'javascript', 'testing'],
            'sift.sources.no_fluff_jobs.lists' => ['php'],
            'sift.sources.no_fluff_jobs.pages_per_list' => 1,
            'sift.sources.bulldogjob.lists' => ['PHP'],
            'sift.sources.the_protocol.slug_keywords' => ['php', 'playwright'],
        ]);

        foreach (['just_join_it', 'no_fluff_jobs', 'bulldogjob', 'the_protocol'] as $code) {
            $this->enableWithHighRate($code, 60);
        }

        /** @var ArrayObject<string, array{0: int, 1: string, 2: array<string, string>}> $routes */
        $routes = new ArrayObject([
            'https://justjoin.it/sitemaps/active-jobs.xml' => [200, $this->fixture('just_join_it', 'sitemap-index.xml'), ['Content-Type' => 'application/xml']],
            'https://justjoin.it/sitemaps/active-jobs/part0.xml' => [200, $this->fixture('just_join_it', 'sitemap-part0.xml'), ['Content-Type' => 'application/xml']],
            'https://justjoin.it/job-offer/northwind-software-drupal-php-engineer-warszawa-php' => [200, $this->fixture('just_join_it', 'offer-with-salary.html'), ['Content-Type' => 'text/html']],
            'https://justjoin.it/job-offer/example-corp-react-developer-k-m--warszawa-javascript' => [200, $this->fixture('just_join_it', 'offer-without-salary.html'), ['Content-Type' => 'text/html']],
            'https://justjoin.it/job-offer/example-qa-senior-playwright-engineer-k-m--krakow-testing-38beb5a5' => [200, $this->fixture('just_join_it', 'offer-multi-contract.html'), ['Content-Type' => 'text/html']],
            'https://justjoin.it/job-offer/codex-labs-backend-php-developer-gdansk-php-caf9881e' => [200, $this->fixture('just_join_it', 'offer-with-salary.html'), ['Content-Type' => 'text/html']],

            'https://nofluffjobs.com/pl/php' => [200, $this->fixture('no_fluff_jobs', 'list-page-1.html'), ['Content-Type' => 'text/html']],
            'https://bulldogjob.pl/companies/jobs/s/skills,PHP' => [200, $this->fixture('bulldogjob', 'list-php.html'), ['Content-Type' => 'text/html']],

            TheProtocolAdapter::SITEMAP_INDEX_URL => [200, $this->fixture('the_protocol', 'sitemap-index.xml'), ['Content-Type' => 'application/xml']],
            'https://static.theprotocol.it/sitemaps/CurrentOffers/sitemap1.xml' => [200, $this->fixture('the_protocol', 'sitemap-part1.xml'), ['Content-Type' => 'application/xml']],
            'https://theprotocol.it/szczegoly/praca/senior-php-laravel-developer-warszawa,oferta,11111111-1111-1111-1111-111111111111' => [200, $this->fixture('the_protocol', 'offer-php-full.html'), ['Content-Type' => 'text/html']],
            'https://theprotocol.it/szczegoly/praca/qa-playwright-engineer-krakow,oferta,22222222-2222-2222-2222-222222222222' => [200, $this->fixture('the_protocol', 'offer-qa-jsonld-only.html'), ['Content-Type' => 'text/html']],
        ]);

        Http::fake(function (Request $request) use ($routes) {
            if (($offer = SourceDetailPages::response($request->url())) !== null) {
                return $offer;
            }

            [$status, $body, $headers] = $routes[$request->url()] ?? [404, 'Not found: '.$request->url(), ['Content-Type' => 'text/plain']];

            return Http::response($body, $status, $headers);
        });

        // Pass 1 across all four boards: JJI=4, NFJ=4, BDJ=5, TP=2 -> 15 active listings.
        $this->assertSame(IngestionRunStatus::Succeeded, $this->pollAndDrain('just_join_it', 'gate-jji-1')->status);
        $this->assertSame(IngestionRunStatus::Partial, $this->pollAndDrain('no_fluff_jobs', 'gate-nfj-1')->status);
        $this->assertSame(IngestionRunStatus::Partial, $this->pollAndDrain('bulldogjob', 'gate-bdj-1')->status);
        $this->assertSame(IngestionRunStatus::Succeeded, $this->pollAndDrain('the_protocol', 'gate-tp-1')->status);

        $this->assertSame(15, SourceListing::query()->count());
        $this->assertSame(15, ListingSnapshot::query()->count());
        $this->assertSame(15, ListingObservation::query()->count());
        // ADR 0011 lets every board keep raw pages (for the retention window) and descriptions: every listing's offer page was read.
        $this->assertSame(15, RawSourceRecord::query()->count());
        $this->assertSame(15, ListingSnapshot::query()->whereNotNull('description')->count());

        // Pass 2a (inside recheck_after_days=3): snapshots identical, +15 seen observations (+1 per listing).
        $this->clock->travelTo('2026-12-11 14:00:00');
        $this->assertSame(IngestionRunStatus::Succeeded, $this->pollAndDrain('just_join_it', 'gate-jji-2a')->status);
        $this->assertSame(IngestionRunStatus::Partial, $this->pollAndDrain('no_fluff_jobs', 'gate-nfj-2a')->status);
        $this->assertSame(IngestionRunStatus::Partial, $this->pollAndDrain('bulldogjob', 'gate-bdj-2a')->status);
        $this->assertSame(IngestionRunStatus::Succeeded, $this->pollAndDrain('the_protocol', 'gate-tp-2a')->status);

        $this->assertSame(15, ListingSnapshot::query()->count());
        $this->assertSame(30, ListingObservation::query()->count());
        $this->assertSame(0, ListingChangeEvent::query()->where('materiality', ChangeMateriality::Material->value)->count());

        // Pass 2b (past recheck_after_days=3 with identical fixtures): detail fetches run too, snapshots STILL 15.
        $this->clock->travelTo('2026-12-18 10:00:00');
        $this->assertSame(IngestionRunStatus::Succeeded, $this->pollAndDrain('just_join_it', 'gate-jji-2b')->status);
        $this->assertSame(IngestionRunStatus::Partial, $this->pollAndDrain('no_fluff_jobs', 'gate-nfj-2b')->status);
        $this->assertSame(IngestionRunStatus::Partial, $this->pollAndDrain('bulldogjob', 'gate-bdj-2b')->status);
        $this->assertSame(IngestionRunStatus::Succeeded, $this->pollAndDrain('the_protocol', 'gate-tp-2b')->status);

        $this->assertSame(15, ListingSnapshot::query()->count());
        $this->assertSame(0, ListingChangeEvent::query()->where('materiality', ChangeMateriality::Material->value)->count());

        // Mutate one listing on Just Join IT -> exactly +1 snapshot and 1 material change event for that listing only.
        $routes['https://justjoin.it/job-offer/northwind-software-drupal-php-engineer-warszawa-php'] = [
            200,
            $this->fixture('just_join_it', 'offer-with-salary-changed.html'),
            ['Content-Type' => 'text/html'],
        ];

        // Past recheck_after_days=3 counted from pass 2b's last fetch (its tasks drain over a few minutes after 10:00).
        $this->clock->travelTo('2026-12-21 12:00:00');
        $run3 = $this->pollAndDrain('just_join_it', 'gate-jji-3');
        $this->assertSame(IngestionRunStatus::Succeeded, $run3->status);
        $this->assertSame(16, ListingSnapshot::query()->count());

        $mutatedListing = SourceListing::query()->where('external_id', 'northwind-software-drupal-php-engineer-warszawa-php')->sole();
        $this->assertSame(1, ListingChangeEvent::query()->where('materiality', ChangeMateriality::Material->value)->count());
        $this->assertSame(1, ListingChangeEvent::query()->where('source_listing_id', $mutatedListing->id)->where('materiality', ChangeMateriality::Material->value)->count());
    }

    public function test_failed_challenge_truncated_runs_preserve_lifecycle_and_invalid_fixture_quarantines(): void
    {
        Queue::fake();

        config([
            'sift.sources.the_protocol.slug_keywords' => ['php'],
            'sift.sources.no_fluff_jobs.lists' => ['php'],
            'sift.sources.no_fluff_jobs.pages_per_list' => 1,
        ]);

        $this->enableWithHighRate('the_protocol', 60);
        $this->enableWithHighRate('no_fluff_jobs', 60);

        /** @var ArrayObject<string, mixed> $state */
        $state = new ArrayObject([
            'tp_offer_fixture' => 'offer-php-full.html',
            'nfj_status' => 200,
            'nfj_body' => $this->fixture('no_fluff_jobs', 'list-page-1.html'),
            'tp_sitemap_status' => 200,
        ]);

        Http::fake(function (Request $request) use ($state) {
            $url = $request->url();

            if (($offer = SourceDetailPages::response($url)) !== null) {
                return $offer;
            }

            if ($url === 'https://nofluffjobs.com/pl/php') {
                return Http::response((string) $state['nfj_body'], (int) $state['nfj_status'], ['Content-Type' => 'text/html']);
            }

            if ($url === TheProtocolAdapter::SITEMAP_INDEX_URL) {
                return Http::response(
                    (int) $state['tp_sitemap_status'] === 200 ? $this->fixture('the_protocol', 'sitemap-index.xml') : 'Server error',
                    (int) $state['tp_sitemap_status'],
                    ['Content-Type' => (int) $state['tp_sitemap_status'] === 200 ? 'application/xml' : 'text/plain'],
                );
            }

            if ($url === 'https://static.theprotocol.it/sitemaps/CurrentOffers/sitemap1.xml') {
                return Http::response($this->fixture('the_protocol', 'sitemap-part1.xml'), 200, ['Content-Type' => 'application/xml']);
            }

            if (str_contains($url, '11111111-1111-1111-1111-111111111111')) {
                return Http::response($this->fixture('the_protocol', (string) $state['tp_offer_fixture']), 200, ['Content-Type' => 'text/html']);
            }

            return Http::response('Not found', 404, ['Content-Type' => 'text/plain']);
        });

        // Initial clean run on the_protocol -> 1 listing active.
        $this->assertSame(IngestionRunStatus::Succeeded, $this->pollAndDrain('the_protocol', 'gate-ft-tp1')->status);
        $tpListing = SourceListing::query()->where('external_id', '11111111-1111-1111-1111-111111111111')->sole();
        $this->assertSame(0, $tpListing->missing_run_count);

        // Truncated run (pageBudget = 1 stops after sitemap index) leaves missing_run_count untouched.
        $this->clock->travelTo('2026-12-14 09:00:00');
        $originalLimits = $this->app->make(PollLimits::class);
        $this->app->instance(PollLimits::class, new PollLimits(1, 100, 1));
        $truncated = $this->pollAndDrain('the_protocol', 'gate-ft-trunc');
        $this->app->instance(PollLimits::class, $originalLimits);
        $this->assertTrue((bool) ($truncated->metrics['truncated'] ?? false));
        $tpRefreshed = $tpListing->refresh();
        $this->assertSame(0, $tpRefreshed->missing_run_count);
        $this->assertSame(LifecycleStatus::Active, $tpRefreshed->lifecycle_status);

        // Server error run on no_fluff_jobs leaves missing_run_count & lifecycle untouched, then challenge trips breaker.
        $this->assertSame(IngestionRunStatus::Partial, $this->pollAndDrain('no_fluff_jobs', 'gate-ft-nfj1')->status);
        $nfjListing = SourceListing::query()->where('external_id', 'senior-php-developer-northwind-remote')->sole();
        $this->assertSame(0, $nfjListing->missing_run_count);

        $this->clock->travelTo('2026-12-14 11:00:00');
        $state['nfj_status'] = 500;
        $failed = $this->pollAndDrain('no_fluff_jobs', 'gate-ft-500', 1, 1);
        $this->assertSame(IngestionRunStatus::Failed, $failed->status);
        $nfjAfterFail = $nfjListing->refresh();
        $this->assertSame(0, $nfjAfterFail->missing_run_count);
        $this->assertSame(LifecycleStatus::Active, $nfjAfterFail->lifecycle_status);

        // Challenge page on no_fluff_jobs blocks and trips circuit breaker without touching existing rows.
        $this->clock->travelTo('2026-12-14 13:00:00');
        $state['nfj_status'] = 200;
        $state['nfj_body'] = $this->fixture('no_fluff_jobs', 'challenge.html');
        $challenge = $this->pollAndDrain('no_fluff_jobs', 'gate-ft-chal');
        $this->assertSame(IngestionRunStatus::Blocked, $challenge->status);
        $this->assertSame(0, $nfjListing->refresh()->missing_run_count);
        $this->assertSame(CircuitState::Open, Source::query()->where('code', 'no_fluff_jobs')->sole()->circuit_state);
    }

    public function test_broken_shape_fixture_quarantines_and_absent_listing_cycles_stale_removed_and_reactivated(): void
    {
        Queue::fake();

        config(['sift.sources.the_protocol.slug_keywords' => ['php', 'playwright']]);
        $this->enableWithHighRate('the_protocol', 60);

        $fullPartXml = $this->fixture('the_protocol', 'sitemap-part1.xml');
        $onlyPhpPartXml = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url>
    <loc>https://theprotocol.it/szczegoly/praca/senior-php-laravel-developer-warszawa,oferta,11111111-1111-1111-1111-111111111111</loc>
  </url>
</urlset>
XML;

        /** @var ArrayObject<string, mixed> $state */
        $state = new ArrayObject([
            'part' => $fullPartXml,
            'qa_html' => $this->fixture('the_protocol', 'offer-bad-salary.html'),
        ]);

        Http::fake(function (Request $request) use ($state) {
            $url = $request->url();

            return match (true) {
                $url === TheProtocolAdapter::SITEMAP_INDEX_URL => Http::response($this->fixture('the_protocol', 'sitemap-index.xml'), 200, ['Content-Type' => 'application/xml']),
                $url === 'https://static.theprotocol.it/sitemaps/CurrentOffers/sitemap1.xml' => Http::response((string) $state['part'], 200, ['Content-Type' => 'application/xml']),
                str_contains($url, '11111111-1111-1111-1111-111111111111') => Http::response($this->fixture('the_protocol', 'offer-php-full.html'), 200, ['Content-Type' => 'text/html']),
                str_contains($url, '22222222-2222-2222-2222-222222222222') => Http::response((string) $state['qa_html'], 200, ['Content-Type' => 'text/html']),
                default => Http::response('Not found', 404, ['Content-Type' => 'text/plain']),
            };
        });

        // Initial run: valid PHP offer commits, broken QA offer is quarantined without creating a SourceListing.
        $this->pollAndDrain('the_protocol', 'gate-lc-1');
        $this->assertSame(1, SourceListing::query()->count());
        $this->assertSame(1, QuarantinedRecord::query()->count());

        // Fix QA offer so both are active, then track QA offer through Stale -> Removed -> Active.
        $state['qa_html'] = $this->fixture('the_protocol', 'offer-qa-jsonld-only.html');
        $this->clock->travelTo('2026-12-11 14:00:00');
        $this->assertSame(IngestionRunStatus::Succeeded, $this->pollAndDrain('the_protocol', 'gate-lc-2')->status);

        $qaListing = SourceListing::query()->where('external_id', '22222222-2222-2222-2222-222222222222')->sole();
        $this->assertSame(LifecycleStatus::Active, $qaListing->lifecycle_status);

        $state['part'] = $onlyPhpPartXml;
        $steps = [
            ['2026-12-14 10:00:00', 'gate-lc-m1', LifecycleStatus::Active],
            ['2026-12-14 14:00:00', 'gate-lc-m2', LifecycleStatus::Stale],
            ['2026-12-15 10:00:00', 'gate-lc-m3', LifecycleStatus::Stale],
            ['2026-12-15 14:00:00', 'gate-lc-m4', LifecycleStatus::Removed],
        ];

        foreach ($steps as [$time, $slot, $expected]) {
            $this->clock->travelTo($time);
            $this->assertSame(IngestionRunStatus::Succeeded, $this->pollAndDrain('the_protocol', $slot)->status);
            $this->assertSame($expected, $qaListing->fresh()?->lifecycle_status, $slot);
        }

        // Reappear -> returns to Active with missing_run_count = 0.
        $state['part'] = $fullPartXml;
        $this->clock->travelTo('2026-12-16 10:00:00');
        $this->assertSame(IngestionRunStatus::Succeeded, $this->pollAndDrain('the_protocol', 'gate-lc-back')->status);
        $qaRefreshed = $qaListing->refresh();
        $this->assertSame(LifecycleStatus::Active, $qaRefreshed->lifecycle_status);
        $this->assertSame(0, $qaRefreshed->missing_run_count);
    }

    public function test_outside_polling_window_and_kill_switch_cancel_everything_with_zero_http_requests(): void
    {
        Queue::fake();

        config(['sift.sources.the_protocol.slug_keywords' => ['php']]);
        $this->enableWithHighRate('the_protocol', 60);

        Http::fake([
            TheProtocolAdapter::SITEMAP_INDEX_URL => Http::response($this->fixture('the_protocol', 'sitemap-index.xml'), 200, ['Content-Type' => 'application/xml']),
            'https://static.theprotocol.it/sitemaps/CurrentOffers/sitemap1.xml' => Http::response($this->fixture('the_protocol', 'sitemap-part1.xml'), 200, ['Content-Type' => 'application/xml']),
            'https://theprotocol.it/szczegoly/praca/*' => Http::response($this->fixture('the_protocol', 'offer-php-full.html'), 200, ['Content-Type' => 'text/html']),
        ]);

        // Discover during working hours so pending fetch tasks exist, without draining them yet.
        $run = $this->app->make(RunSourcePoll::class)(
            new PollRequest('the_protocol', RunSlot::manual('gate-kill-1'), CorrelationId::fromString(self::CORRELATION)),
            2,
            10,
        );
        $pendingTask = FetchTaskRecord::query()->where('ingestion_run_id', $run->runId)->firstOrFail();

        // Saturday outside Mon-Fri 08:00-18:00 Europe/Warsaw: scheduler, manual poll, and queued fetch all refuse.
        $this->app->make(SetSourceEnabled::class)('fake_source', false);
        Queue::fake();
        $this->clock->travelTo('2026-12-12 12:00:00');
        $beforeOutWindowCount = count(Http::recorded());

        $this->command('sources:schedule')->assertSuccessful();
        Queue::assertNothingPushed();

        $outsidePoll = $this->app->make(RunSourcePoll::class)(
            new PollRequest('the_protocol', RunSlot::manual('gate-weekend'), CorrelationId::fromString(self::CORRELATION)),
            2,
            10,
        );
        $this->assertSame(IngestionRunStatus::Cancelled, $outsidePoll->status);

        $outsideFetch = $this->app->make(FetchListingDetail::class)(
            new FetchRequest((string) $pendingTask->id, $run->runId, self::CORRELATION),
        );
        $this->assertTrue($outsideFetch->release);
        $this->assertSame($beforeOutWindowCount, count(Http::recorded()));

        // Kill switch during working hours disables the source and cancels pending fetches & new polls with 0 HTTP requests.
        $this->clock->travelTo('2026-12-14 10:00:00');
        $this->app->make(SetSourceEnabled::class)('the_protocol', false);

        $killedFetch = $this->app->make(FetchListingDetail::class)(
            new FetchRequest((string) $pendingTask->id, $run->runId, self::CORRELATION),
        );
        $this->assertFalse($killedFetch->release);
        $this->assertSame(FetchTaskState::Skipped, $pendingTask->fresh()?->state);

        $killedPoll = $this->app->make(RunSourcePoll::class)(
            new PollRequest('the_protocol', RunSlot::manual('gate-killed'), CorrelationId::fromString(self::CORRELATION)),
            2,
            10,
        );
        $this->assertSame(IngestionRunStatus::Cancelled, $killedPoll->status);
        $this->assertSame($beforeOutWindowCount, count(Http::recorded()));
    }
}
