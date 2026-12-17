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
use App\Modules\Ingestion\Infrastructure\Models\QuarantinedRecord;
use App\Modules\Ingestion\Infrastructure\Models\RawSourceRecord;
use App\Modules\Listings\Domain\ChangeMateriality;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Infrastructure\Models\ListingChangeEvent;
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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeHostResolver;
use Tests\Support\FrozenClock;
use Tests\Support\OperatesSources;
use Tests\Support\RunsArtisanCommands;
use Tests\TestCase;

class TheProtocolPipelineTest extends TestCase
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
        $this->app->make(SetSourceEnabled::class)('the_protocol', true);
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/Sources/the_protocol/'.$name));
    }

    private function allowHighRate(int $rpm = 60): void
    {
        $base = $this->app->make(GetEffectivePolicy::class)('the_protocol')?->terms;
        $this->assertNotNull($base);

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

    private function pollAndDrain(string $slotToken, ?RunSlot $slot = null): IngestionRunRecord
    {
        $outcome = $this->app->make(RunSourcePoll::class)(
            new PollRequest('the_protocol', $slot ?? RunSlot::manual($slotToken), CorrelationId::fromString(self::CORRELATION)),
            2,
            10,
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

    public function test_a_forced_run_discovers_and_fetches_details_outside_the_polling_window(): void
    {
        config(['sift.sources.the_protocol.slug_keywords' => ['php']]);
        $this->allowHighRate();
        Http::fake([
            TheProtocolAdapter::SITEMAP_INDEX_URL => Http::response($this->fixture('sitemap-index.xml'), 200, ['Content-Type' => 'application/xml']),
            'https://static.theprotocol.it/sitemaps/CurrentOffers/sitemap1.xml' => Http::response($this->fixture('sitemap-part1.xml'), 200, ['Content-Type' => 'application/xml']),
            'https://theprotocol.it/szczegoly/praca/*' => Http::response($this->fixture('offer-php-full.html'), 200, ['Content-Type' => 'text/html']),
        ]);
        $this->clock->travelTo('2026-12-12 12:00:00');

        $run = $this->pollAndDrain('unused', RunSlot::forced('weekend-run'));

        $this->assertSame(IngestionRunStatus::Succeeded, $run->status);
        $this->assertGreaterThan(0, SourceListing::query()->count());
        Http::assertSent(static fn (Request $request): bool => str_contains($request->url(), '/szczegoly/praca/'));
    }

    public function test_full_pipeline_discovers_fetches_normalizes_updates_and_applies_lifecycle(): void
    {
        $this->allowHighRate(60);
        config(['sift.sources.the_protocol.slug_keywords' => ['php', 'playwright']]);
        Queue::fake();

        $indexXml = $this->fixture('sitemap-index.xml');
        $partXml = $this->fixture('sitemap-part1.xml');
        $phpOfferHtml = $this->fixture('offer-php-full.html');
        $qaOfferHtml = $this->fixture('offer-qa-jsonld-only.html');

        Http::fake(function (Request $request) use (&$indexXml, &$partXml, &$phpOfferHtml, &$qaOfferHtml) {
            $url = $request->url();

            return match (true) {
                $url === TheProtocolAdapter::SITEMAP_INDEX_URL => Http::response($indexXml, 200, ['Content-Type' => 'application/xml']),
                $url === 'https://static.theprotocol.it/sitemaps/CurrentOffers/sitemap1.xml' => Http::response($partXml, 200, ['Content-Type' => 'application/xml']),
                str_contains($url, '11111111-1111-1111-1111-111111111111') => Http::response($phpOfferHtml, 200, ['Content-Type' => 'text/html']),
                str_contains($url, '22222222-2222-2222-2222-222222222222') => Http::response($qaOfferHtml, 200, ['Content-Type' => 'text/html']),
                default => Http::response('Unexpected URL '.$url, 500, ['Content-Type' => 'text/plain']),
            };
        });

        $run1 = $this->pollAndDrain('slot-tp-0001');

        $this->assertSame(IngestionRunStatus::Succeeded, $run1->status);
        $this->assertSame(2, SourceListing::query()->count());
        // Fetched offer pages are kept for debugging (ADR 0011: 7 days by default).
        $this->assertSame(2, RawSourceRecord::query()->count());

        $phpListing = SourceListing::query()->where('external_id', '11111111-1111-1111-1111-111111111111')->sole();
        $snapshot = ListingSnapshot::query()->where('id', $phpListing->current_snapshot_id)->sole();
        // Allowed since ADR 0011: the description text is kept with its hash.
        $this->assertSame('Build modular Laravel services with PostgreSQL and Redis.', $snapshot->description);
        $this->assertNotNull($snapshot->description_hash);
        $this->assertSame('warszawa', $snapshot->locations[0]['city'] ?? null);
        $this->assertSame(1800000, $snapshot->salaryRanges()->firstOrFail()->amount_min_minor);

        // Second complete run past recheck_after_days=3 updates title & omits QA offer (1 missing run)
        $phpOfferHtml = str_replace('Senior PHP / Laravel Developer', 'Staff PHP / Laravel Developer', $phpOfferHtml);
        $partXml = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url>
    <loc>https://theprotocol.it/szczegoly/praca/senior-php-laravel-developer-warszawa,oferta,11111111-1111-1111-1111-111111111111</loc>
  </url>
</urlset>
XML;

        $this->clock->travelTo('2026-12-15 10:00:00');
        $run2 = $this->pollAndDrain('slot-tp-0002');

        $this->assertSame(IngestionRunStatus::Succeeded, $run2->status);
        $this->assertSame(
            'Staff PHP / Laravel Developer',
            ListingSnapshot::query()->where('id', $phpListing->fresh()?->current_snapshot_id)->sole()->title,
        );
        $this->assertGreaterThan(
            0,
            ListingChangeEvent::query()
                ->where('source_listing_id', $phpListing->id)
                ->where('materiality', ChangeMateriality::Material->value)
                ->count(),
        );

        // Third complete run with QA still absent progresses QA listing to Stale (2 missing runs)
        $this->clock->travelTo('2026-12-15 14:00:00');
        $run3 = $this->pollAndDrain('slot-tp-0003');
        $this->assertSame(IngestionRunStatus::Succeeded, $run3->status);

        $qaListing = SourceListing::query()->where('external_id', '22222222-2222-2222-2222-222222222222')->sole();
        $this->assertSame(LifecycleStatus::Stale, $qaListing->lifecycle_status);
    }

    public function test_invalid_salary_is_quarantined_access_block_opens_circuit_and_outside_window_sends_zero_http(): void
    {
        $this->allowHighRate(60);
        config(['sift.sources.the_protocol.slug_keywords' => ['php']]);
        Queue::fake();

        $indexXml = $this->fixture('sitemap-index.xml');
        $partXml = $this->fixture('sitemap-part1.xml');
        $badSalaryHtml = $this->fixture('offer-bad-salary.html');
        Http::fake(function (Request $request) use ($indexXml, $partXml, $badSalaryHtml) {
            $url = $request->url();

            if ($this->clock->now()->toDateString() >= '2026-12-14') {
                return Http::response('Access Denied', 403, ['Content-Type' => 'text/html']);
            }

            return match (true) {
                $url === TheProtocolAdapter::SITEMAP_INDEX_URL => Http::response($indexXml, 200, ['Content-Type' => 'application/xml']),
                $url === 'https://static.theprotocol.it/sitemaps/CurrentOffers/sitemap1.xml' => Http::response($partXml, 200, ['Content-Type' => 'application/xml']),
                str_contains($url, '11111111-1111-1111-1111-111111111111') => Http::response($badSalaryHtml, 200, ['Content-Type' => 'text/html']),
                default => Http::response('Unexpected URL '.$url, 500, ['Content-Type' => 'text/plain']),
            };
        });

        $run = $this->pollAndDrain('slot-tp-quarantine');

        $this->assertSame(1, QuarantinedRecord::query()->count());
        $this->assertSame(0, SourceListing::query()->count());
        $this->assertSame(IngestionRunStatus::Failed, $run->fresh()?->status);

        $this->clock->travelTo('2026-12-12 12:00:00');
        $outsideWindowRun = $this->pollAndDrain('slot-tp-weekend');
        $this->assertSame(IngestionRunStatus::Cancelled, $outsideWindowRun->status);
        $this->assertSame(0, $outsideWindowRun->requests_count);

        $this->clock->travelTo('2026-12-14 10:00:00');

        $blockedRun = $this->pollAndDrain('slot-tp-blocked');
        $this->assertSame(IngestionRunStatus::Blocked, $blockedRun->status);
        $this->assertSame(CircuitState::Open, Source::query()->where('code', 'the_protocol')->sole()->circuit_state);
    }
}
