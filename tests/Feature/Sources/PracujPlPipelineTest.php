<?php

namespace Tests\Feature\Sources;

use App\Modules\Ingestion\Application\Data\PollRequest;
use App\Modules\Ingestion\Application\RunSourcePoll;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Domain\RunSlot;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Ingestion\Infrastructure\Models\QuarantinedRecord;
use App\Modules\Listings\Domain\ChangeMateriality;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Listings\Infrastructure\Models\ListingChangeEvent;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Application\SetSourceEnabled;
use App\Modules\Sources\Domain\CircuitState;
use App\Modules\Sources\Domain\SourcePolicyTerms;
use App\Shared\Http\HostResolver;
use App\Shared\Observability\CorrelationId;
use ArrayObject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\DrainsFetchTasks;
use Tests\Support\FakeHostResolver;
use Tests\Support\FrozenClock;
use Tests\Support\OperatesSources;
use Tests\Support\RunsArtisanCommands;
use Tests\Support\SourceDetailPages;
use Tests\TestCase;

final class PracujPlPipelineTest extends TestCase
{
    use DrainsFetchTasks;
    use OperatesSources, RefreshDatabase, RunsArtisanCommands;

    private const CORRELATION = '7f2504e0-4f89-41d3-9a0c-0305e82c3307';

    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = $this->freezeClockAt('2026-12-11 10:00:00');
        $this->app->instance(HostResolver::class, new FakeHostResolver);
        $this->seedSources();
        $this->command('taxonomy:sync')->assertSuccessful();
        $this->app->make(SetSourceEnabled::class)('pracuj_pl', true);
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/Sources/pracuj_pl/'.$name));
    }

    private function allowHighRate(int $rpm = 60): void
    {
        $base = $this->app->make(GetEffectivePolicy::class)('pracuj_pl')?->terms;
        $this->assertNotNull($base);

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

    private function poll(string $slotToken): IngestionRunRecord
    {
        $outcome = $this->app->make(RunSourcePoll::class)(
            new PollRequest('pracuj_pl', RunSlot::manual($slotToken), CorrelationId::fromString(self::CORRELATION)),
            1,
            3,
        );

        $this->drainFetchTasks($outcome->runId, self::CORRELATION);

        return IngestionRunRecord::query()->findOrFail($outcome->runId);
    }

    public function test_pipeline_normalizes_offers_is_idempotent_detects_changes_and_enforces_lifecycle(): void
    {
        $this->allowHighRate(60);
        config([
            'sift.sources.pracuj_pl.keywords' => ['php'],
            'sift.sources.pracuj_pl.pages_per_keyword' => 2,
        ]);

        /** @var ArrayObject<string, string> $state */
        $state = new ArrayObject([
            'mode' => 'valid',
            'page1' => $this->fixture('list-php-page-1.html'),
            'page2' => $this->fixture('list-php-page-2.html'),
        ]);
        $empty = $this->fixture('list-empty.html');
        $challenge = $this->fixture('challenge.html');

        Http::fake(static function (Request $request) use ($state, $empty, $challenge) {
            if (($offer = SourceDetailPages::response($request->url())) !== null) {
                return $offer;
            }

            if ($state['mode'] === 'challenge') {
                return Http::response($challenge, 200, ['Content-Type' => 'text/html']);
            }

            if ($state['mode'] === 'empty') {
                return Http::response($empty, 200, ['Content-Type' => 'text/html']);
            }

            if (str_contains($request->url(), 'pn=2')) {
                return Http::response($state['page2'], 200, ['Content-Type' => 'text/html']);
            }

            return Http::response($state['page1'], 200, ['Content-Type' => 'text/html']);
        });

        // Run 1: commits 4 valid offers across pages 1-2, quarantines broken row missing companyName (run ends Partial).
        $run1 = $this->poll('pjk-run-0001');
        $this->assertSame(IngestionRunStatus::Partial, $run1->status);
        $this->assertSame(4, SourceListing::query()->count());
        $this->assertSame(4, ListingSnapshot::query()->count());
        $this->assertSame(1, QuarantinedRecord::query()->count());

        $l1 = SourceListing::query()->where('external_id', '9001001')->firstOrFail();
        $snap1 = $l1->snapshots()->latest('observed_at')->firstOrFail();
        $this->assertSame(ListingWorkMode::Remote, $snap1->work_mode);
        $this->assertSame('warszawa', $snap1->locations[0]['city']);
        $this->assertSame("Synthetic project text.\n\n• Synthetic duty", $snap1->description);
        $this->assertNotContains('description_missing', array_column($snap1->warnings, 'code'));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $l1->list_fingerprint);
        $this->assertNotNull($l1->published_at);

        // Run 2 with identical payloads produces 0 new snapshots (idempotent).
        $this->clock->travelTo('2026-12-11 12:00:00');
        $this->poll('pjk-run-0002');
        $this->assertSame(4, ListingSnapshot::query()->count());

        // Run 3 with salary bump on 9001001 creates a new snapshot + material change event.
        $this->clock->travelTo('2026-12-11 14:00:00');
        $state['page1'] = str_replace('18 000–24 000 zł netto (+ VAT) / mies.', '20 000–26 000 zł netto (+ VAT) / mies.', $state['page1'] ?? '');
        $this->poll('pjk-run-0003');
        $this->assertSame(5, ListingSnapshot::query()->count());
        $this->assertTrue(
            ListingChangeEvent::query()
                ->where('source_listing_id', $l1->id)
                ->where('materiality', ChangeMateriality::Material->value)
                ->exists(),
        );

        // Empty list across 3 complete runs marks offers Stale; challenge later opens circuit breaker.
        $state['mode'] = 'empty';

        for ($i = 1; $i <= 3; $i++) {
            $this->clock->travelTo('2026-12-14 '.sprintf('%02d:00:00', 8 + $i));
            $run = $this->poll("pjk-miss-{$i}");
            $this->assertSame(IngestionRunStatus::Succeeded, $run->status);
        }

        $this->assertSame(LifecycleStatus::Stale, $l1->refresh()->lifecycle_status);

        $this->clock->travelTo('2026-12-14 14:00:00');
        $state['mode'] = 'challenge';
        $blocked = $this->poll('pjk-challenge');
        $this->assertSame(IngestionRunStatus::Blocked, $blocked->status);
        $this->assertSame(CircuitState::Open, $this->source('pracuj_pl')->circuit_state);
    }
}
