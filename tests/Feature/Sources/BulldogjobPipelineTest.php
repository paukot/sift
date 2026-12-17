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

class BulldogjobPipelineTest extends TestCase
{
    use DrainsFetchTasks;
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
        $this->app->make(SetSourceEnabled::class)('bulldogjob', true);
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/Sources/bulldogjob/'.$name));
    }

    private function allowHighRate(int $rpm = 60): void
    {
        $base = $this->app->make(GetEffectivePolicy::class)('bulldogjob')?->terms;
        $this->assertNotNull($base);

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

    private function poll(string $slotToken): IngestionRunRecord
    {
        $outcome = $this->app->make(RunSourcePoll::class)(
            new PollRequest('bulldogjob', RunSlot::manual($slotToken), CorrelationId::fromString(self::CORRELATION)),
            1,
            3,
        );

        $this->drainFetchTasks($outcome->runId, self::CORRELATION);

        return IngestionRunRecord::query()->findOrFail($outcome->runId);
    }

    public function test_pipeline_normalizes_cities_work_modes_salaries_is_idempotent_detects_changes_and_applies_lifecycle(): void
    {
        $this->allowHighRate(60);
        config(['sift.sources.bulldogjob.lists' => ['PHP']]);

        $body = $this->fixture('list-php.html');
        Http::fake(function (Request $request) use (&$body) {
            if (($offer = SourceDetailPages::response($request->url())) !== null) {
                return $offer;
            }

            return Http::response($body, 200, ['Content-Type' => 'text/html']);
        });

        // Run 1: commits 5 valid rows, quarantines invalid missing-company row (run ends Partial).
        $run1 = $this->poll('bdj-run-0001');
        $this->assertSame(IngestionRunStatus::Partial, $run1->status);
        $this->assertSame(5, SourceListing::query()->count());
        $this->assertSame(5, ListingSnapshot::query()->count());
        $this->assertSame(1, QuarantinedRecord::query()->count());

        // Check Gdansk/Gdańsk location normalization consistency across row 100001 and 100003.
        $l1 = SourceListing::query()->where('external_id', '100001')->firstOrFail();
        $l3 = SourceListing::query()->where('external_id', '100003')->firstOrFail();
        $snap1 = $l1->snapshots()->latest('observed_at')->firstOrFail();
        $snap3 = $l3->snapshots()->latest('observed_at')->firstOrFail();
        $this->assertSame('gdansk', $snap1->locations[0]['city']);
        $this->assertSame('gdansk', $snap3->locations[0]['city']);
        $this->assertSame(ListingWorkMode::Onsite, $snap1->work_mode);
        $this->assertSame(ListingWorkMode::Remote, $snap3->work_mode);

        // Hidden salary row has 0 salary ranges.
        $l4 = SourceListing::query()->where('external_id', '100004')->firstOrFail();
        $this->assertSame(0, $l4->snapshots()->latest('observed_at')->firstOrFail()->salaryRanges()->count());

        // Run 2 (changed salary on 100001): writes 1 new snapshot + 1 material change event.
        $body = $this->fixture('list-php-changed-salary.html');
        $this->clock->travelTo('2026-12-11 12:00:00');
        $run2 = $this->poll('bdj-run-0002');
        $this->assertSame(IngestionRunStatus::Succeeded, $run2->status);
        $this->assertSame(6, ListingSnapshot::query()->count());
        $this->assertSame(1, ListingChangeEvent::query()->where('source_listing_id', $l1->id)->where('materiality', ChangeMateriality::Material->value)->count());

        // Run 3 (identical): zero new snapshots.
        $this->clock->travelTo('2026-12-11 14:00:00');
        $run3 = $this->poll('bdj-run-0003');
        $this->assertSame(IngestionRunStatus::Succeeded, $run3->status);
        $this->assertSame(6, ListingSnapshot::query()->count());

        // Lifecycle thresholds for bulldogjob: stale_after=3, removed_after=6.
        $body = $this->fixture('list-empty.html');

        foreach ([
            ['2026-12-14 10:00:00', 'bdj-miss-0001', LifecycleStatus::Active],
            ['2026-12-14 12:00:00', 'bdj-miss-0002', LifecycleStatus::Active],
            ['2026-12-14 14:00:00', 'bdj-miss-0003', LifecycleStatus::Stale],
            ['2026-12-15 10:00:00', 'bdj-miss-0004', LifecycleStatus::Stale],
            ['2026-12-15 12:00:00', 'bdj-miss-0005', LifecycleStatus::Stale],
            ['2026-12-15 14:00:00', 'bdj-miss-0006', LifecycleStatus::Removed],
        ] as [$instant, $slot, $expectedLifecycle]) {
            $this->clock->travelTo($instant);
            $this->poll($slot);
            $l1->refresh();
            $this->assertSame($expectedLifecycle, $l1->lifecycle_status, $slot);
        }
    }

    public function test_shape_change_challenge_and_probe_dry_run(): void
    {
        $this->allowHighRate(60);
        config(['sift.sources.bulldogjob.lists' => ['PHP']]);

        Http::fake([
            ...SourceDetailPages::stubs(),
            'https://bulldogjob.pl/companies/jobs/s/skills,PHP' => Http::sequence()
                ->push($this->fixture('list-php-changed-salary.html'), 200, ['Content-Type' => 'text/html'])
                ->push($this->fixture('list-shape-changed.html'), 200, ['Content-Type' => 'text/html'])
                ->push($this->fixture('challenge.html'), 200, ['Content-Type' => 'text/html']),
        ]);

        $this->command('sources:probe', ['source' => 'bulldogjob', '--limit' => 2])
            ->expectsOutputToContain('PHP Developer')
            ->expectsOutputToContain('Northwind Software')
            ->expectsOutputToContain('Probe finished without writing to listing tables.')
            ->assertSuccessful();
        $this->assertSame(0, SourceListing::query()->count());
        $this->assertSame(0, IngestionRunRecord::query()->count());

        $runParse = $this->poll('bdj-parse-fail');
        $this->assertSame(IngestionRunStatus::Failed, $runParse->status);
        $this->assertGreaterThanOrEqual(1, QuarantinedRecord::query()->count());

        $runBlocked = $this->poll('bdj-chal-fail');
        $this->assertSame(IngestionRunStatus::Blocked, $runBlocked->status);
        $this->assertSame(CircuitState::Open, $this->source('bulldogjob')->circuit_state);
    }
}
