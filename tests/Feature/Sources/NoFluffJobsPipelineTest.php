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
use App\Modules\Taxonomy\Infrastructure\Models\TaxonomyTermRecord;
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

class NoFluffJobsPipelineTest extends TestCase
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
        $this->app->make(SetSourceEnabled::class)('no_fluff_jobs', true);
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/Sources/no_fluff_jobs/'.$name));
    }

    private function allowHighRate(int $rpm = 60): void
    {
        $base = $this->app->make(GetEffectivePolicy::class)('no_fluff_jobs')?->terms;
        $this->assertNotNull($base);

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

    private function poll(string $slotToken): IngestionRunRecord
    {
        $outcome = $this->app->make(RunSourcePoll::class)(
            new PollRequest('no_fluff_jobs', RunSlot::manual($slotToken), CorrelationId::fromString(self::CORRELATION)),
            1,
            3,
        );

        $this->drainFetchTasks($outcome->runId, self::CORRELATION);

        return IngestionRunRecord::query()->findOrFail($outcome->runId);
    }

    public function test_inline_pipeline_commits_valid_cards_quarantines_missing_company_is_idempotent_detects_changes_and_applies_lifecycle(): void
    {
        $this->allowHighRate(60);
        config(['sift.sources.no_fluff_jobs.lists' => ['php']]);
        config(['sift.sources.no_fluff_jobs.pages_per_list' => 1]);

        $body = $this->fixture('list-page-1.html');

        Http::fake(function (Request $request) use (&$body) {
            if (($offer = SourceDetailPages::response($request->url())) !== null) {
                return $offer;
            }

            return Http::response($body, 200, ['Content-Type' => 'text/html']);
        });

        // Run 1: commits 4 valid cards, quarantines missing-company card (run ends Partial), excludes recommendations.
        $run1 = $this->poll('nfj-run-0001');
        $this->assertSame(IngestionRunStatus::Partial, $run1->status);
        $this->assertSame(4, SourceListing::query()->count());
        $this->assertSame(4, ListingSnapshot::query()->count());
        $this->assertSame(1, QuarantinedRecord::query()->count());
        $this->assertFalse(SourceListing::query()->where('external_id', 'recommended-java-offer-never-stored')->exists());

        $b2b = SourceListing::query()->where('external_id', 'senior-php-developer-northwind-remote')->firstOrFail();
        $b2bSnap = $b2b->snapshots()->latest('observed_at')->firstOrFail();
        $seniorityTerm = $b2bSnap->seniority_term_id === null ? null : TaxonomyTermRecord::query()->find($b2bSnap->seniority_term_id);
        $this->assertSame('senior', $seniorityTerm?->code);
        $this->assertSame(ListingWorkMode::Remote, $b2bSnap->work_mode);
        $this->assertNull($b2bSnap->published_at);
        $b2bRange = $b2bSnap->salaryRanges()->firstOrFail();
        $this->assertSame(2300000, $b2bRange->amount_min_minor);
        $this->assertSame(3200000, $b2bRange->amount_max_minor);
        $this->assertSame('net', $b2bRange->tax_basis->value);
        $this->assertFalse($b2bRange->is_explicit);

        $uop = SourceListing::query()->where('external_id', 'php-developer-codex-zabrze')->firstOrFail();
        $uopSnap = $uop->snapshots()->latest('observed_at')->firstOrFail();
        $this->assertNull($uopSnap->seniority_term_id);
        $this->assertNull($uopSnap->work_mode);
        $uopRange = $uopSnap->salaryRanges()->firstOrFail();
        $this->assertSame('gross', $uopRange->tax_basis->value);
        $this->assertFalse($uopRange->is_explicit);

        $hidden = SourceListing::query()->where('external_id', 'junior-qa-playwright-beta-krakow')->firstOrFail();
        $hiddenSnap = $hidden->snapshots()->latest('observed_at')->firstOrFail();
        $this->assertSame(0, $hiddenSnap->salaryRanges()->count());

        // Run 2 (clean page with updated salary for b2b): succeeds and writes 1 new snapshot + 1 material change event.
        $body = $this->fixture('list-page-1-changed-salary.html');
        $this->clock->travelTo('2026-12-11 12:00:00');
        $run2 = $this->poll('nfj-run-0002');
        $this->assertSame(IngestionRunStatus::Succeeded, $run2->status);
        $this->assertSame(5, ListingSnapshot::query()->count());
        $this->assertSame(1, ListingChangeEvent::query()->where('source_listing_id', $b2b->id)->where('materiality', ChangeMateriality::Material->value)->count());

        // Run 3 (identical): zero new snapshots, zero material events.
        $this->clock->travelTo('2026-12-11 14:00:00');
        $run3 = $this->poll('nfj-run-0003');
        $this->assertSame(IngestionRunStatus::Succeeded, $run3->status);
        $this->assertSame(5, ListingSnapshot::query()->count());

        // Lifecycle thresholds for no_fluff_jobs are stale_after=3, removed_after=6.
        $body = $this->fixture('list-empty.html');

        foreach ([
            ['2026-12-14 10:00:00', 'nfj-miss-0001', LifecycleStatus::Active],
            ['2026-12-14 12:00:00', 'nfj-miss-0002', LifecycleStatus::Active],
            ['2026-12-14 14:00:00', 'nfj-miss-0003', LifecycleStatus::Stale],
            ['2026-12-15 10:00:00', 'nfj-miss-0004', LifecycleStatus::Stale],
            ['2026-12-15 12:00:00', 'nfj-miss-0005', LifecycleStatus::Stale],
            ['2026-12-15 14:00:00', 'nfj-miss-0006', LifecycleStatus::Removed],
        ] as [$instant, $slot, $expectedLifecycle]) {
            $this->clock->travelTo($instant);
            $this->poll($slot);
            $b2b->refresh();
            $this->assertSame($expectedLifecycle, $b2b->lifecycle_status, $slot);
        }
    }

    public function test_structure_change_and_challenge_are_quarantined_and_open_circuit_and_probe_is_dry(): void
    {
        $this->allowHighRate(60);
        config(['sift.sources.no_fluff_jobs.lists' => ['php']]);
        config(['sift.sources.no_fluff_jobs.pages_per_list' => 1]);

        Http::fake([
            ...SourceDetailPages::stubs(),
            'https://nofluffjobs.com/pl/php' => Http::sequence()
                ->push($this->fixture('list-page-1-changed-salary.html'), 200, ['Content-Type' => 'text/html'])
                ->push($this->fixture('list-structure-changed.html'), 200, ['Content-Type' => 'text/html'])
                ->push($this->fixture('challenge.html'), 200, ['Content-Type' => 'text/html']),
        ]);

        // Probe writes nothing to listings or runs.
        $this->command('sources:probe', ['source' => 'no_fluff_jobs', '--limit' => 2])
            ->expectsOutputToContain('Senior PHP Developer')
            ->expectsOutputToContain('Probe finished without writing to listing tables.')
            ->assertSuccessful();
        $this->assertSame(0, SourceListing::query()->count());
        $this->assertSame(0, IngestionRunRecord::query()->count());

        // Missing postings container -> ParseChanged -> Failed + Quarantine.
        $runParse = $this->poll('nfj-parse-fail');
        $this->assertSame(IngestionRunStatus::Failed, $runParse->status);
        $this->assertGreaterThanOrEqual(1, QuarantinedRecord::query()->count());

        // Challenge -> AccessBlocked -> Blocked + CircuitState::Open.
        $runBlocked = $this->poll('nfj-chal-fail');
        $this->assertSame(IngestionRunStatus::Blocked, $runBlocked->status);
        $this->assertSame(CircuitState::Open, $this->source('no_fluff_jobs')->circuit_state);
    }
}
