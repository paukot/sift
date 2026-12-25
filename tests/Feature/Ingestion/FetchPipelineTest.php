<?php

namespace Tests\Feature\Ingestion;

use App\Models\User;
use App\Modules\Ingestion\Application\Contracts\FetchTaskRepository;
use App\Modules\Ingestion\Application\Contracts\IngestionRunRepository;
use App\Modules\Ingestion\Application\Contracts\SeenListingRegistry;
use App\Modules\Ingestion\Application\Data\FetchRequest;
use App\Modules\Ingestion\Application\Data\FetchResult;
use App\Modules\Ingestion\Application\DispatchPendingFetches;
use App\Modules\Ingestion\Application\FetchListingDetail;
use App\Modules\Ingestion\Application\FinalizeIngestionRun;
use App\Modules\Ingestion\Application\FinalizeStuckRuns;
use App\Modules\Ingestion\Application\PlanFetchTasks;
use App\Modules\Ingestion\Application\RunSourcePoll;
use App\Modules\Ingestion\Domain\FetchTaskOutcome;
use App\Modules\Ingestion\Domain\FetchTaskState;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Domain\RunSlot;
use App\Modules\Ingestion\Infrastructure\Jobs\FetchListing;
use App\Modules\Ingestion\Infrastructure\Jobs\PollSource;
use App\Modules\Ingestion\Infrastructure\Models\FetchTaskRecord;
use App\Modules\Ingestion\Infrastructure\Models\IngestionErrorRecord;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ObservationKind;
use App\Modules\Listings\Domain\ObservationResult;
use App\Modules\Listings\Infrastructure\Models\ListingObservation;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Sources\Application\Contracts\SourceHttpClientFactory;
use App\Modules\Sources\Application\Data\DiscoveryCursor;
use App\Modules\Sources\Application\Data\DiscoveryPage;
use App\Modules\Sources\Application\Data\ListingCandidate;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\ReferenceSignals;
use App\Modules\Sources\Application\Data\SourceCapabilities;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Application\SourceAdapterRegistry;
use App\Modules\Sources\Domain\AcquisitionMethod;
use App\Modules\Sources\Domain\CircuitState;
use App\Modules\Sources\Domain\DenialReason;
use App\Modules\Sources\Domain\Failure\AccessBlocked;
use App\Modules\Sources\Domain\Failure\PolicyBlocked;
use App\Modules\Sources\Domain\Failure\RateLimited;
use App\Modules\Sources\Domain\Failure\ResponseRejected;
use App\Modules\Sources\Domain\Failure\RetryableTransport;
use App\Modules\Sources\Domain\ListingUnavailable;
use App\Modules\Sources\Domain\PollingWindow;
use App\Modules\Sources\Infrastructure\Adapters\Fake\FakeListingFixtures;
use App\Modules\Sources\Infrastructure\Adapters\Fake\FakeSourceAdapter;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Shared\Clock\Clock;
use App\Shared\Observability\CorrelationId;
use Closure;
use Database\Seeders\SourceSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Attributes\MaxExceptions;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use RuntimeException;
use Tests\Support\CapturesLogs;
use Tests\Support\FrozenClock;
use Tests\Support\ScriptedSourceAdapter;
use Tests\Support\ScriptedSourceAdapterFactory;
use Tests\TestCase;

/**
 * The detail-fetch pipeline of a detail-fetching source: discovery plans a
 * backlog, a bounded run activates part of it, fetch jobs read one detail page
 * each, and the run finalises exactly once, applying the lifecycle only after
 * a complete, successful run. The scripted adapter stands in for a board; the
 * queue is faked and jobs are run by hand, so time is whatever the test says.
 */
class FetchPipelineTest extends TestCase
{
    use CapturesLogs, RefreshDatabase;

    private const CORRELATION = '3f2504e0-4f89-41d3-9a0c-0305e82c3301';

    private const IDS = ['fake-001', 'fake-002', 'fake-003'];

    private FrozenClock $clock;

    private ScriptedSourceAdapter $adapter;

    /** @var list<string> Task ids whose queued job was already run by drain(). */
    private array $drained = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = new FrozenClock('2026-12-11 12:00:00');
        $this->app->instance(Clock::class, $this->clock);
        $this->app->make(SourceSeeder::class)->setContainer($this->app)();
        Queue::fake();
        $this->useScriptedAdapter();
    }

    /**
     * @param  list<string>  $ids
     * @param  Closure(ListingReference, int): void|null  $beforeFetch
     * @param  Closure(ListingCandidate): ListingCandidate|null  $onNormalize
     */
    private function useScriptedAdapter(array $ids = self::IDS, ?Closure $beforeFetch = null, ?Closure $onNormalize = null, int $maxFetches = 10, ?int $maxPages = 5, ?Closure $onDiscover = null): ScriptedSourceAdapter
    {
        $this->adapter = new ScriptedSourceAdapter(
            new FakeSourceAdapter($this->clock),
            $onDiscover ?? fn (DiscoveryCursor $cursor): DiscoveryPage => new DiscoveryPage(array_map($this->reference(...), $ids), null),
            $beforeFetch,
            $maxPages,
            $this->detailCapabilities($maxFetches),
            $onNormalize === null ? null : fn (ListingCandidate $candidate): ListingCandidate => $onNormalize($candidate),
        );

        $this->app->singleton(
            SourceAdapterRegistry::class,
            fn ($app): SourceAdapterRegistry => new SourceAdapterRegistry(
                [FakeSourceAdapter::SOURCE_CODE => new ScriptedSourceAdapterFactory($this->adapter)],
                $app->make(SourceHttpClientFactory::class),
            ),
        );

        return $this->adapter;
    }

    private function detailCapabilities(int $maxFetches): SourceCapabilities
    {
        return new SourceCapabilities(
            adapterVersion: FakeSourceAdapter::ADAPTER_VERSION,
            acquisitionMethods: [AcquisitionMethod::Manual],
            supportsIncrementalCursor: false,
            requiresDetailFetch: true,
            providesPublicationDate: false,
            providesExpiration: false,
            supportsRawRetention: false,
            supportsDescriptionRetention: false,
            allowsAiProcessing: false,
            safeRequestsPerMinute: 60,
            safeConcurrency: 1,
            maxDiscoveryPagesPerRun: 5,
            maxFetchesPerRun: $maxFetches,
        );
    }

    /**
     * @param  array<string, mixed>  $hints
     */
    private function reference(string $id, array $hints = [], bool $inScope = true): ListingReference
    {
        return new ListingReference('fake_source', $id, FakeListingFixtures::urlFor($id), $hints, $inScope);
    }

    private function poll(string $token): IngestionRunRecord
    {
        (new PollSource('fake_source', RunSlot::manual($token)->value, self::CORRELATION))->handle($this->app->make(RunSourcePoll::class));

        return IngestionRunRecord::query()->where('idempotency_key', RunSlot::manual($token)->idempotencyKey('fake_source'))->sole();
    }

    private function runOf(string $token): IngestionRunRecord
    {
        return IngestionRunRecord::query()->where('idempotency_key', RunSlot::manual($token)->idempotencyKey('fake_source'))->sole();
    }

    private function fetchService(): FetchListingDetail
    {
        return $this->app->make(FetchListingDetail::class);
    }

    private function fetchTask(string $taskId): FetchResult
    {
        $task = FetchTaskRecord::query()->findOrFail($taskId);

        return $this->fetchService()(new FetchRequest($task->id, $task->ingestion_run_id, self::CORRELATION));
    }

    /**
     * Run every fetch job queued since the last drain, `$seconds` after now.
     *
     * @return array<string, FetchResult> keyed by task id
     */
    private function drain(int $seconds = 120): array
    {
        $this->clock->travelTo($this->clock->now()->addSeconds($seconds));
        $results = [];

        foreach (Queue::pushed(FetchListing::class) as $job) {
            if (in_array($job->taskId, $this->drained, true)) {
                continue;
            }

            $this->drained[] = $job->taskId;
            $results[$job->taskId] = $this->fetchService()(new FetchRequest($job->taskId, $job->runId, $job->correlationId));
        }

        return $results;
    }

    private function forgetQueued(): void
    {
        $this->drained = array_values(Queue::pushed(FetchListing::class)->map(fn (FetchListing $job): string => $job->taskId)->all());
    }

    private function listing(string $externalId): SourceListing
    {
        return SourceListing::query()->where('external_id', $externalId)->sole();
    }

    private function taskOf(string $externalId): FetchTaskRecord
    {
        return FetchTaskRecord::query()->where('external_id', $externalId)->latest('created_at')->latest('id')->firstOrFail();
    }

    private function giveFakeSourceWorkingHours(): void
    {
        $policy = $this->app->make(GetEffectivePolicy::class)('fake_source');
        $this->assertNotNull($policy);
        $this->app->make(PublishSourcePolicyVersion::class)('fake_source', $policy->terms->withPollingWindow(PollingWindow::workingHours()));
    }

    /**
     * Discover, fetch everything and finish the first run: three tracked listings.
     */
    private function firstCompleteRun(): IngestionRunRecord
    {
        $this->poll('slot-run-0001');
        $this->drain();

        return $this->runOf('slot-run-0001');
    }

    // ---------------------------------------------------------------------
    // Planning
    // ---------------------------------------------------------------------

    public function test_untracked_references_become_activated_tasks_and_the_run_waits_for_them(): void
    {
        $run = $this->poll('slot-run-0001');

        $this->assertSame(IngestionRunStatus::Running, $run->status);
        $this->assertSame('fetching', $run->metrics['phase']);
        $this->assertSame(0, SourceListing::query()->count(), 'Discovery creates no listing of a detail source.');
        $tasks = FetchTaskRecord::query()->orderBy('external_id')->get();
        $this->assertSame(self::IDS, $tasks->pluck('external_id')->all());
        $this->assertSame([PlanFetchTasks::PRIORITY_NEW], $tasks->pluck('priority')->unique()->values()->all());
        $this->assertTrue($tasks->every(fn (FetchTaskRecord $task): bool => $task->state === FetchTaskState::Pending && $task->activated_at !== null && $task->ingestion_run_id === $run->id));
        Queue::assertPushed(FetchListing::class, 3);
        $this->assertSame(0, $this->adapter->fetchCalls, 'Discovery sends no detail request.');
    }

    public function test_tasks_of_one_source_are_spaced_by_the_request_rate(): void
    {
        $this->poll('slot-run-0001');

        $delays = Queue::pushed(FetchListing::class)->map(fn (FetchListing $job): int => is_int($job->delay) ? $job->delay : 0)->values()->all();
        $policy = $this->app->make(GetEffectivePolicy::class)('fake_source');
        $this->assertNotNull($policy);
        $spacing = (int) ceil(60 / min(60, $policy->terms->requestsPerMinute));

        $this->assertSame([0, $spacing, 2 * $spacing], $delays);
    }

    public function test_a_tracked_listing_with_a_fresh_detail_fetch_gets_no_task_and_a_stale_one_does(): void
    {
        $this->firstCompleteRun();
        $this->forgetQueued();

        $this->clock->travelTo('2026-12-12 12:00:00');
        $second = $this->poll('slot-run-0002');

        $this->assertSame(IngestionRunStatus::Succeeded, $second->status, 'Nothing to fetch: the run ends at once.');
        $this->assertSame(3, FetchTaskRecord::query()->count(), 'Only the three tasks of the first run exist.');

        $this->clock->travelTo('2026-12-19 12:01:00');
        $third = $this->poll('slot-run-0003');

        $this->assertSame(IngestionRunStatus::Running, $third->status);
        $recheck = FetchTaskRecord::query()->where('ingestion_run_id', $third->id)->get();
        $this->assertCount(3, $recheck);
        $this->assertSame([PlanFetchTasks::PRIORITY_RECHECK], $recheck->pluck('priority')->unique()->values()->all());
    }

    public function test_a_newer_lastmod_alone_is_not_a_reason_to_fetch_but_raises_the_priority_of_a_stale_listing(): void
    {
        $this->firstCompleteRun();
        $this->useScriptedAdapter(onDiscover: fn (): DiscoveryPage => new DiscoveryPage(array_map(
            fn (string $id): ListingReference => $this->reference($id, ['lastmod' => '2027-01-01T00:00:00Z']),
            self::IDS,
        ), null));
        $this->clock->travelTo('2026-12-12 12:00:00');

        $this->poll('slot-run-0002');
        $this->assertSame(3, FetchTaskRecord::query()->count(), 'A bumped lastmod does not trigger a fetch of a fresh listing.');

        $this->clock->travelTo('2026-12-20 12:00:00');
        $run = $this->poll('slot-run-0003');

        $this->assertSame([PlanFetchTasks::PRIORITY_CHANGED], FetchTaskRecord::query()->where('ingestion_run_id', $run->id)->pluck('priority')->unique()->values()->all());
    }

    /**
     * Discovers the three references with the given list fingerprint (null: none).
     */
    private function discoverWithFingerprint(?string $fingerprint): void
    {
        $this->useScriptedAdapter(onDiscover: fn (): DiscoveryPage => new DiscoveryPage(array_map(
            fn (string $id): ListingReference => $this->reference($id, $fingerprint === null ? [] : ['list_fingerprint' => $fingerprint]),
            self::IDS,
        ), null));
    }

    public function test_a_detail_fetch_stores_the_list_fingerprint_and_an_unchanged_one_fetches_nothing(): void
    {
        $this->discoverWithFingerprint(str_repeat('a', 64));
        $this->firstCompleteRun();
        $this->assertSame([str_repeat('a', 64)], SourceListing::query()->pluck('list_fingerprint')->unique()->values()->all());

        $this->clock->travelTo('2026-12-12 12:00:00');
        $second = $this->poll('slot-run-0002');

        $this->assertSame(IngestionRunStatus::Succeeded, $second->status);
        $this->assertSame(0, FetchTaskRecord::query()->where('ingestion_run_id', $second->id)->count());
    }

    public function test_a_changed_list_fingerprint_refetches_a_fresh_listing_at_once(): void
    {
        $this->discoverWithFingerprint(str_repeat('a', 64));
        $this->firstCompleteRun();

        $this->discoverWithFingerprint(str_repeat('b', 64));
        $this->clock->travelTo('2026-12-12 12:00:00');
        $second = $this->poll('slot-run-0002');

        $tasks = FetchTaskRecord::query()->where('ingestion_run_id', $second->id)->get();
        $this->assertCount(3, $tasks, 'Inside the recheck window, a changed list entry still triggers a fetch.');
        $this->assertSame([PlanFetchTasks::PRIORITY_CHANGED], $tasks->pluck('priority')->unique()->values()->all());

        $this->drain();
        $this->assertSame([str_repeat('b', 64)], SourceListing::query()->pluck('list_fingerprint')->unique()->values()->all());
    }

    public function test_a_listing_fetched_before_fingerprints_existed_is_refetched_once(): void
    {
        $this->discoverWithFingerprint(null);
        $this->firstCompleteRun();
        $this->assertSame([null], SourceListing::query()->pluck('list_fingerprint')->unique()->values()->all());

        $this->discoverWithFingerprint(str_repeat('c', 64));
        $this->clock->travelTo('2026-12-12 12:00:00');
        $second = $this->poll('slot-run-0002');
        $this->assertCount(3, FetchTaskRecord::query()->where('ingestion_run_id', $second->id)->get());
        $this->drain();

        $this->clock->travelTo('2026-12-13 12:00:00');
        $third = $this->poll('slot-run-0003');
        $this->assertSame(0, FetchTaskRecord::query()->where('ingestion_run_id', $third->id)->count(), 'Once stored, the same fingerprint fetches nothing.');
    }

    public function test_discovering_the_same_reference_again_refreshes_its_backlog_entry_instead_of_adding_one(): void
    {
        $this->useScriptedAdapter(maxFetches: 0);

        $this->poll('slot-run-0001');
        $this->clock->travelTo('2026-12-11 12:20:00');
        $this->poll('slot-run-0002');

        $this->assertSame(3, FetchTaskRecord::query()->count());
        $this->assertSame(0, FetchTaskRecord::query()->whereNotNull('activated_at')->count(), 'A zero budget activates nothing.');
        Queue::assertNotPushed(FetchListing::class);
    }

    public function test_a_reference_with_an_open_activated_task_is_not_given_a_second_task(): void
    {
        $this->poll('slot-run-0001');
        $this->clock->travelTo('2026-12-11 12:20:00');

        $this->poll('slot-run-0002');

        $this->assertSame(3, FetchTaskRecord::query()->count());
        $this->assertSame(0, FetchTaskRecord::query()->where('ingestion_run_id', $this->runOf('slot-run-0002')->id)->count());
    }

    public function test_the_per_run_budget_activates_the_most_important_entries_and_the_next_run_picks_up_the_rest(): void
    {
        $this->useScriptedAdapter(maxFetches: 2);

        $this->poll('slot-run-0001');

        $this->assertSame(2, FetchTaskRecord::query()->whereNotNull('activated_at')->count());
        $this->assertSame(1, FetchTaskRecord::query()->whereNull('activated_at')->count(), 'The rest stays in the backlog.');
        Queue::assertPushed(FetchListing::class, 2);

        $this->drain();
        $this->assertSame(IngestionRunStatus::Succeeded, $this->runOf('slot-run-0001')->status, 'A run waits only for the tasks it activated.');
        $this->assertSame(2, SourceListing::query()->count());

        $this->clock->travelTo($this->clock->now()->addMinutes(20));
        $second = $this->poll('slot-run-0002');

        $left = $this->taskOf($this->leftoverExternalId());
        $this->assertSame($second->id, $left->ingestion_run_id, 'The leftover is activated by the next run.');
        $this->assertNotNull($left->activated_at);
    }

    /**
     * Activates a PHP preset so references can be ranked against it.
     */
    private function activePhpPreset(): void
    {
        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $admin = User::factory()->create();
        $version = $this->app->make(CreatePreset::class)($admin->tenant_id, $admin->id, [
            'name' => 'PHP backend',
            'titleIncludeAny' => ['PHP'],
            'skills' => ['requiredAny' => ['php'], 'preferred' => ['laravel']],
            'seniority' => ['senior'],
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ]);
        $this->app->make(ActivatePresetVersion::class)($version->presetId, $version->id);
    }

    /**
     * @param  list<string>  $technologies
     * @return array<string, mixed>
     */
    private static function signalled(string $title, array $technologies = [], ?string $lastmod = null): array
    {
        return ['lastmod' => $lastmod, ReferenceSignals::HINT => (new ReferenceSignals($title, $technologies))->toHint()];
    }

    public function test_within_a_priority_the_backlog_serves_relevant_offers_first_then_the_newest(): void
    {
        $this->activePhpPreset();
        $this->useScriptedAdapter(maxFetches: 2, onDiscover: fn (DiscoveryCursor $cursor): DiscoveryPage => new DiscoveryPage([
            $this->reference('fake-001', self::signalled('Office Manager', lastmod: '2026-12-01T10:00:00+00:00')),
            $this->reference('fake-002', self::signalled('Senior PHP Developer', ['Laravel'], '2026-12-01T10:00:00+00:00')),
            $this->reference('fake-003', self::signalled('Office Manager', lastmod: '2026-12-10T10:00:00+00:00')),
        ], null));

        $this->poll('slot-run-0001');

        $this->assertSame(['fake-001' => 0, 'fake-002' => 100, 'fake-003' => 0], FetchTaskRecord::query()->orderBy('external_id')->pluck('relevance', 'external_id')->all());
        $this->assertSame('2026-12-10 10:00:00', $this->taskOf('fake-003')->source_lastmod?->setTimezone('UTC')->format('Y-m-d H:i:s'));
        $this->assertSame(['fake-002', 'fake-003'], FetchTaskRecord::query()->whereNotNull('activated_at')->orderBy('not_before')->pluck('external_id')->all(), 'Relevance first, then the newest board lastmod.');
        $this->assertNull($this->taskOf('fake-001')->activated_at);
    }

    public function test_without_an_active_preset_every_entry_has_relevance_zero_and_the_order_is_unchanged(): void
    {
        $this->useScriptedAdapter(onDiscover: fn (DiscoveryCursor $cursor): DiscoveryPage => new DiscoveryPage([
            $this->reference('fake-001', self::signalled('Senior PHP Developer', ['PHP'])),
        ], null));

        $this->poll('slot-run-0001');

        $this->assertSame(0, $this->taskOf('fake-001')->relevance);
        $this->assertNull($this->taskOf('fake-001')->source_lastmod);
    }

    public function test_new_offers_below_the_relevance_floor_are_not_fetched_but_tracked_ones_still_are(): void
    {
        $this->activePhpPreset();
        $this->firstCompleteRun();
        config(['sift.ingestion.fetch.min_relevance_for_new' => 30]);
        $this->clock->travelTo($this->clock->now()->addDays(10));
        $this->useScriptedAdapter(onDiscover: fn (DiscoveryCursor $cursor): DiscoveryPage => new DiscoveryPage([
            ...array_map(fn (string $id): ListingReference => $this->reference($id, self::signalled('Office Manager')), self::IDS),
            $this->reference('fake-004', self::signalled('Office Manager')),
            $this->reference('fake-005', self::signalled('PHP Developer')),
        ], null));

        $this->poll('slot-run-0002');

        $this->assertFalse(FetchTaskRecord::query()->where('external_id', 'fake-004')->exists(), 'A new offer that matches no preset is not fetched.');
        $this->assertSame(80, $this->taskOf('fake-005')->relevance, 'The title phrase, and PHP read from the title as a skill.');
        foreach (self::IDS as $id) {
            $this->assertSame(PlanFetchTasks::PRIORITY_RECHECK, $this->taskOf($id)->priority, 'A tracked listing is still rechecked whatever its relevance.');
        }
    }

    private function leftoverExternalId(): string
    {
        $left = array_values(array_filter(self::IDS, fn (string $id): bool => ! SourceListing::query()->where('external_id', $id)->exists()));

        return $left[0] ?? throw new LogicException('Every listing was fetched.');
    }

    public function test_the_budget_can_be_overridden_per_source_in_the_configuration(): void
    {
        config(['sift.sources.fake_source.max_fetches_per_run' => 1]);

        $this->poll('slot-run-0001');

        $this->assertSame(1, FetchTaskRecord::query()->whereNotNull('activated_at')->count());
    }

    public function test_a_removed_listing_that_is_now_out_of_scope_gets_no_task(): void
    {
        $this->firstCompleteRun();
        $this->listing('fake-001')->update(['lifecycle_status' => LifecycleStatus::Removed->value]);
        $this->useScriptedAdapter(onDiscover: fn (): DiscoveryPage => new DiscoveryPage([$this->reference('fake-001', inScope: false)], null));
        $this->clock->travelTo('2026-12-30 12:00:00');

        $this->poll('slot-run-0002');

        $this->assertSame(3, FetchTaskRecord::query()->count());
    }

    // ---------------------------------------------------------------------
    // Fetch jobs
    // ---------------------------------------------------------------------

    public function test_a_fetch_job_commits_the_listing_records_a_detail_observation_and_finishes_the_task(): void
    {
        $this->poll('slot-run-0001');

        $results = $this->drain();

        $this->assertCount(3, $results);
        $this->assertSame([false, false, false], array_values(array_map(fn (FetchResult $result): bool => $result->release, $results)));
        $this->assertSame(3, SourceListing::query()->count());
        $this->assertSame(3, ListingSnapshot::query()->count());
        $observations = ListingObservation::query()->get();
        $this->assertCount(3, $observations);
        $this->assertSame([ObservationKind::Detail], $observations->pluck('kind')->unique()->values()->all());
        $this->assertSame([FetchTaskState::Done], FetchTaskRecord::query()->get()->pluck('state')->unique()->values()->all());
        $this->assertSame([FetchTaskOutcome::Created], FetchTaskRecord::query()->get()->pluck('outcome')->unique()->values()->all());
        $this->assertNotNull($this->listing('fake-001')->last_detail_fetched_at);
        $this->assertSame(3, $this->adapter->fetchCalls);
    }

    public function test_the_run_finalises_with_the_counts_of_its_tasks_when_the_last_task_finishes(): void
    {
        $this->poll('slot-run-0001');

        $this->drain();

        $run = $this->runOf('slot-run-0001');
        $this->assertSame(IngestionRunStatus::Succeeded, $run->status);
        $this->assertSame(3, $run->created_count);
        $this->assertSame(0, $run->error_count);
        $this->assertSame(3, $run->metrics['fetch_done']);
        $this->assertArrayNotHasKey('phase', $run->metrics);
        $this->assertNotNull($run->finished_at);
        $this->assertSame('healthy', Source::query()->where('code', 'fake_source')->sole()->health_status);
        $this->assertSame(0, $this->app->make(SeenListingRegistry::class)->count($run->id), 'The seen set is cleared at finalisation.');
    }

    public function test_a_duplicate_delivery_of_the_same_task_does_nothing(): void
    {
        $this->poll('slot-run-0001');
        $this->drain();
        $before = [ListingObservation::query()->count(), ListingSnapshot::query()->count(), $this->adapter->fetchCalls];

        foreach (FetchTaskRecord::query()->pluck('id') as $taskId) {
            $result = $this->fetchTask($taskId);
            $this->assertFalse($result->release);
        }

        $this->assertSame($before, [ListingObservation::query()->count(), ListingSnapshot::query()->count(), $this->adapter->fetchCalls]);
        $this->assertSame(IngestionRunStatus::Succeeded, $this->runOf('slot-run-0001')->status);
    }

    public function test_a_task_that_is_not_due_yet_is_released_until_it_is(): void
    {
        $this->poll('slot-run-0001');
        $task = $this->taskOf('fake-003');

        $result = $this->fetchTask($task->id);

        $this->assertTrue($result->release);
        $this->assertGreaterThan(0, $result->releaseAfterSeconds);
        $this->assertSame(0, $this->adapter->fetchCalls);
        $task->refresh();
        $this->assertSame(FetchTaskState::Pending, $task->state);
    }

    public function test_a_retryable_failure_is_retried_with_backoff_and_counts_an_attempt(): void
    {
        $failures = 1;
        $this->useScriptedAdapter(beforeFetch: function (ListingReference $reference) use (&$failures): void {
            if ($reference->externalId === 'fake-001' && $failures-- > 0) {
                throw new RetryableTransport('The board timed out.', 'fake_source', 'http_503');
            }
        });
        $this->poll('slot-run-0001');
        $this->clock->travelTo($this->clock->now()->addMinutes(2));
        $task = $this->taskOf('fake-001');

        $result = $this->fetchTask($task->id);

        $this->assertTrue($result->release);
        $this->assertGreaterThanOrEqual(30, $result->releaseAfterSeconds);
        $this->assertLessThanOrEqual(38, $result->releaseAfterSeconds);
        $task->refresh();
        $this->assertSame(FetchTaskState::Pending, $task->state);
        $this->assertSame(1, $task->attempts);
        $this->assertSame('http_503', $task->last_error_code);
        $this->assertGreaterThan($this->clock->now(), $task->not_before);

        $this->clock->travelTo($this->clock->now()->addMinutes(2));
        $this->assertFalse($this->fetchTask($task->id)->release);
        $this->assertSame(FetchTaskState::Done, $task->refresh()->state);
        $this->assertSame(1, $task->refresh()->attempts, 'The successful retry adds no attempt.');
    }

    public function test_a_retry_after_hint_of_a_server_error_lengthens_the_wait_of_the_retry(): void
    {
        $this->useScriptedAdapter(beforeFetch: function (ListingReference $reference): void {
            throw new RetryableTransport('The board is down for maintenance.', 'fake_source', 'http_503', retryAfterSeconds: 600);
        });
        $this->poll('slot-run-0001');
        $this->clock->travelTo($this->clock->now()->addMinutes(2));

        $result = $this->fetchTask($this->taskOf('fake-001')->id);

        $this->assertTrue($result->release);
        $this->assertSame(600, $result->releaseAfterSeconds);
        $this->assertSame(1, $this->taskOf('fake-001')->attempts);
    }

    public function test_a_task_fails_when_its_retryable_attempts_are_used_up_and_the_run_ends_partial(): void
    {
        $this->useScriptedAdapter(beforeFetch: function (ListingReference $reference): void {
            if ($reference->externalId === 'fake-001') {
                throw new RetryableTransport('The board timed out.', 'fake_source', 'http_503');
            }
        });
        $this->poll('slot-run-0001');
        $this->drain();
        $task = $this->taskOf('fake-001');

        foreach ([1, 2] as $round) {
            $this->clock->travelTo($this->clock->now()->addMinutes(10));
            $this->fetchTask($task->id);
        }

        $task->refresh();
        $this->assertSame(FetchTaskState::Failed, $task->state);
        $this->assertSame(3, $task->attempts);
        $run = $this->runOf('slot-run-0001');
        $this->assertSame(IngestionRunStatus::Partial, $run->status);
        $this->assertSame(2, $run->created_count);
        $this->assertSame(1, $run->metrics['fetch_failed']);
        $this->assertSame('degraded', Source::query()->where('code', 'fake_source')->sole()->health_status);
        $this->assertGreaterThanOrEqual(3, IngestionErrorRecord::query()->where('ingestion_run_id', $run->id)->count());
    }

    public function test_a_rate_limit_releases_the_job_without_counting_an_attempt_or_failing_the_run(): void
    {
        $throttle = new \stdClass;
        $throttle->active = true;
        $this->useScriptedAdapter(beforeFetch: function (ListingReference $reference) use ($throttle): void {
            if ($throttle->active && $reference->externalId === 'fake-001') {
                throw new RateLimited('Slow down.', 'fake_source', 42);
            }
        });
        $this->poll('slot-run-0001');
        $this->drain();
        $task = $this->taskOf('fake-001');

        $this->assertSame(FetchTaskState::Pending, $task->state);
        $this->assertSame(0, $task->attempts, 'A throttle is not a business failure.');
        $this->assertSame(IngestionRunStatus::Running, $this->runOf('slot-run-0001')->status);
        $this->assertSame(0, IngestionErrorRecord::query()->count());

        $result = $this->fetchTask($task->id);
        $this->assertTrue($result->release, 'Not due yet: still waiting.');

        $throttle->active = false;
        $this->clock->travelTo($this->clock->now()->addSeconds(60));
        $this->assertFalse($this->fetchTask($task->id)->release);
        $this->assertSame(IngestionRunStatus::Succeeded, $this->runOf('slot-run-0001')->status);
        $this->assertSame(0, $task->refresh()->attempts);
    }

    public function test_a_transient_policy_denial_waits_for_its_retry_after(): void
    {
        $this->useScriptedAdapter(beforeFetch: function (ListingReference $reference): void {
            if ($reference->externalId === 'fake-002') {
                throw new PolicyBlocked(DenialReason::ConcurrencyLimited, 'Every concurrency slot is taken.', 'fake_source', 7);
            }
        });
        $this->poll('slot-run-0001');
        $this->clock->travelTo($this->clock->now()->addMinutes(2));
        $task = $this->taskOf('fake-002');

        $result = $this->fetchTask($task->id);

        $this->assertSame(FetchResult::releaseAfter(7)->releaseAfterSeconds, $result->releaseAfterSeconds);
        $this->assertSame(0, $task->refresh()->attempts);
        $this->assertSame(IngestionRunStatus::Running, $this->runOf('slot-run-0001')->status);
    }

    public function test_a_closed_polling_window_defers_fetches_without_a_request_an_attempt_or_a_failed_run(): void
    {
        $this->giveFakeSourceWorkingHours();
        $this->poll('slot-run-0001');
        $this->clock->travelTo('2026-12-11 17:30:00');
        $this->forgetQueued();
        Http::fake();

        foreach (FetchTaskRecord::query()->get() as $task) {
            $result = $this->fetchTask($task->id);

            $this->assertTrue($result->release);
            $this->assertGreaterThan(3600, $result->releaseAfterSeconds, 'Waits for the next opening, not a few seconds.');
        }

        Http::assertNothingSent();
        $this->assertSame(0, $this->adapter->fetchCalls, 'No request outside the window.');
        $this->assertSame([0], FetchTaskRecord::query()->pluck('attempts')->unique()->values()->all());
        $this->assertSame([FetchTaskState::Pending], FetchTaskRecord::query()->get()->pluck('state')->unique()->values()->all());
        $this->assertSame(IngestionRunStatus::Running, $this->runOf('slot-run-0001')->status);
        $this->assertSame(0, IngestionErrorRecord::query()->count());

        $this->clock->travelTo('2026-12-14 10:00:00');
        foreach (FetchTaskRecord::query()->get() as $task) {
            $this->assertFalse($this->fetchTask($task->id)->release);
        }

        $this->assertSame(3, $this->adapter->fetchCalls);
        $this->assertSame(IngestionRunStatus::Succeeded, $this->runOf('slot-run-0001')->status);
    }

    public function test_one_blocked_detail_page_is_retried_and_the_source_goes_on(): void
    {
        $this->useScriptedAdapter(beforeFetch: function (ListingReference $reference): void {
            if ($reference->externalId === 'fake-001') {
                throw new AccessBlocked('The board answered 403.', 'fake_source', 'http_403');
            }
        });
        $this->poll('slot-run-0001');
        $this->clock->travelTo($this->clock->now()->addMinutes(2));

        $result = $this->fetchTask($this->taskOf('fake-001')->id);

        $this->assertTrue($result->release, 'The blocked page is tried again later.');
        $blocked = $this->taskOf('fake-001');
        $this->assertSame(FetchTaskState::Pending, $blocked->state);
        $this->assertSame(1, $blocked->attempts);
        $this->assertSame('http_403', $blocked->last_error_code);
        $this->assertSame('access_blocked', IngestionErrorRecord::query()->sole()->failure_category);
        $this->assertSame(IngestionRunStatus::Running, $this->runOf('slot-run-0001')->status);
        $source = Source::query()->where('code', 'fake_source')->sole();
        $this->assertSame(CircuitState::Closed, $source->circuit_state);
        $this->assertNotSame('incident', $source->health_status);

        $this->assertFalse($this->fetchTask($this->taskOf('fake-002')->id)->release);
        $this->assertSame(FetchTaskState::Done, $this->taskOf('fake-002')->state, 'The other pages are still read.');
    }

    public function test_blocked_detail_pages_in_a_row_pause_the_source_and_return_its_tasks_to_the_backlog(): void
    {
        $this->useScriptedAdapter(beforeFetch: function (ListingReference $reference): void {
            throw new AccessBlocked('The board answered 403.', 'fake_source', 'http_403');
        });
        $this->poll('slot-run-0001');
        $this->clock->travelTo($this->clock->now()->addMinutes(2));

        $this->fetchTask($this->taskOf('fake-001')->id);
        $this->fetchTask($this->taskOf('fake-002')->id);
        $this->assertSame(IngestionRunStatus::Running, $this->runOf('slot-run-0001')->status, 'Two blocked pages are not yet a pause.');

        $this->fetchTask($this->taskOf('fake-003')->id);

        $this->assertSame(IngestionRunStatus::Blocked, $this->runOf('slot-run-0001')->status);
        $tasks = FetchTaskRecord::query()->get();
        $this->assertSame([FetchTaskState::Pending], $tasks->pluck('state')->unique()->values()->all(), 'Nothing is skipped.');
        $this->assertSame([null], $tasks->pluck('activated_at')->unique()->values()->all(), 'Every task is a backlog entry again.');
        $source = Source::query()->where('code', 'fake_source')->sole();
        $this->assertSame(CircuitState::Open, $source->circuit_state);
        $this->assertSame('access_blocked', $source->circuit_reason);
        $this->assertSame(3600, $source->circuit_cooldown_seconds);
        $this->assertSame('incident', $source->health_status);

        $this->assertFalse($this->fetchTask($this->taskOf('fake-001')->id)->release);
        $this->assertSame(3, $this->adapter->fetchCalls, 'A job left in the queue requests nothing while the source is paused.');
    }

    public function test_a_page_that_is_read_between_blocked_ones_ends_the_streak(): void
    {
        $this->useScriptedAdapter(beforeFetch: function (ListingReference $reference): void {
            if ($reference->externalId !== 'fake-002') {
                throw new AccessBlocked('The board answered 403.', 'fake_source', 'http_403');
            }
        });
        $this->poll('slot-run-0001');
        $this->clock->travelTo($this->clock->now()->addMinutes(2));

        $this->fetchTask($this->taskOf('fake-001')->id);
        $this->fetchTask($this->taskOf('fake-002')->id);
        $this->fetchTask($this->taskOf('fake-003')->id);
        $this->clock->travelTo($this->clock->now()->addMinutes(2));
        $this->fetchTask($this->taskOf('fake-001')->id);

        $this->assertSame(IngestionRunStatus::Running, $this->runOf('slot-run-0001')->status, 'Three blocks, but never three in a row.');
        $this->assertSame(CircuitState::Closed, Source::query()->where('code', 'fake_source')->sole()->circuit_state);
    }

    public function test_a_single_blocked_page_re_opens_the_breaker_while_it_is_probing(): void
    {
        $this->useScriptedAdapter(beforeFetch: function (ListingReference $reference): void {
            throw new AccessBlocked('The board answered 403.', 'fake_source', 'http_403');
        });
        $this->poll('slot-run-0001');
        Source::query()->where('code', 'fake_source')->update([
            'circuit_state' => 'open',
            'circuit_reason' => 'access_blocked',
            'circuit_opened_at' => $this->clock->now()->subHours(2),
            'circuit_cooldown_seconds' => 3600,
        ]);
        $this->clock->travelTo($this->clock->now()->addMinutes(2));

        $this->fetchTask($this->taskOf('fake-001')->id);

        $this->assertSame(IngestionRunStatus::Blocked, $this->runOf('slot-run-0001')->status);
        $source = Source::query()->where('code', 'fake_source')->sole();
        $this->assertSame(CircuitState::Open, $source->circuit_state);
        $this->assertSame(7200, $source->circuit_cooldown_seconds, 'A failed probe doubles the pause.');
    }

    public function test_a_source_its_circuit_breaker_paused_returns_the_tasks_to_the_backlog_without_an_error(): void
    {
        $this->poll('slot-run-0001');
        Source::query()->where('code', 'fake_source')->update([
            'circuit_state' => 'open',
            'circuit_reason' => 'consecutive_failed_runs',
            'circuit_opened_at' => $this->clock->now(),
            'circuit_cooldown_seconds' => 900,
        ]);
        $this->clock->travelTo($this->clock->now()->addMinutes(2));

        $result = $this->fetchTask($this->taskOf('fake-001')->id);

        $this->assertFalse($result->release);
        $this->assertSame(0, $this->adapter->fetchCalls);
        $run = $this->runOf('slot-run-0001');
        $this->assertSame(IngestionRunStatus::Cancelled, $run->status);
        $this->assertSame('circuit_open', $run->metrics['stop_reason']);
        $this->assertSame(0, IngestionErrorRecord::query()->count());
        $this->assertSame(3, FetchTaskRecord::query()->where('state', FetchTaskState::Pending->value)->whereNull('activated_at')->count());
        $this->assertSame(900, Source::query()->where('code', 'fake_source')->sole()->circuit_cooldown_seconds, 'The pause itself is unchanged.');
    }

    public function test_a_url_the_policy_forbids_fails_only_its_own_task(): void
    {
        $this->useScriptedAdapter(beforeFetch: function (ListingReference $reference): void {
            if ($reference->externalId === 'fake-001') {
                throw new PolicyBlocked(DenialReason::HostNotAllowed, 'The host is not allowed.', 'fake_source');
            }
        });
        $this->poll('slot-run-0001');
        $this->clock->travelTo($this->clock->now()->addMinutes(2));

        $this->fetchTask($this->taskOf('fake-001')->id);

        $forbidden = $this->taskOf('fake-001');
        $this->assertSame(FetchTaskState::Failed, $forbidden->state);
        $this->assertSame('host_not_allowed', $forbidden->last_error_code);
        $this->assertSame(IngestionRunStatus::Running, $this->runOf('slot-run-0001')->status);
        $this->assertSame(FetchTaskState::Pending, $this->taskOf('fake-002')->state, 'The other tasks are untouched.');
    }

    public function test_a_policy_block_of_the_whole_source_blocks_the_run_without_an_incident(): void
    {
        $this->useScriptedAdapter(beforeFetch: function (ListingReference $reference): void {
            throw new PolicyBlocked(DenialReason::StatusNotApproved, 'The policy is not approved.', 'fake_source');
        });
        $this->poll('slot-run-0001');
        $this->clock->travelTo($this->clock->now()->addMinutes(2));

        $this->fetchTask($this->taskOf('fake-001')->id);

        $this->assertSame(IngestionRunStatus::Blocked, $this->runOf('slot-run-0001')->status);
        $source = Source::query()->where('code', 'fake_source')->sole();
        $this->assertSame('unknown', $source->health_status);
        $this->assertSame(CircuitState::Closed, $source->circuit_state, 'A policy stop is the admin\'s doing, not a failure of the source.');
        $this->assertSame([FetchTaskState::Skipped], FetchTaskRecord::query()->get()->pluck('state')->unique()->values()->all());
    }

    public function test_changed_markup_fails_the_task_without_a_retry_and_records_the_error(): void
    {
        $this->useScriptedAdapter(beforeFetch: function (ListingReference $reference): void {
            if ($reference->externalId === 'fake-002') {
                throw new ResponseRejected('The page no longer looks like a listing.', 'fake_source', 'unexpected_markup');
            }
        });
        $this->poll('slot-run-0001');

        $this->drain();

        $task = $this->taskOf('fake-002');
        $this->assertSame(FetchTaskState::Failed, $task->state);
        $this->assertSame(0, $task->attempts);
        $this->assertSame('unexpected_markup', $task->last_error_code);
        $this->assertSame('fake-002', IngestionErrorRecord::query()->sole()->listing_reference);
        $this->assertSame(IngestionRunStatus::Partial, $this->runOf('slot-run-0001')->status);
        $this->assertSame(2, SourceListing::query()->count());
    }

    public function test_a_404_on_a_detail_page_writes_an_unavailable_observation_and_keeps_the_listing(): void
    {
        $this->firstCompleteRun();
        $this->useScriptedAdapter(beforeFetch: function (ListingReference $reference): void {
            if ($reference->externalId === 'fake-001') {
                throw new ListingUnavailable(404, 'fake_source');
            }
        });
        $this->forgetQueued();
        $this->clock->travelTo('2026-12-20 12:00:00');
        $this->poll('slot-run-0002');
        $this->drain();

        $listing = $this->listing('fake-001');
        $task = FetchTaskRecord::query()->where('external_id', 'fake-001')->where('ingestion_run_id', $this->runOf('slot-run-0002')->id)->sole();
        $this->assertSame(FetchTaskOutcome::Unavailable, $task->outcome);
        $this->assertSame(404, $task->http_status);
        $this->assertSame(FetchTaskState::Done, $task->state);
        $observation = ListingObservation::query()->where('source_listing_id', $listing->id)->where('kind', ObservationKind::Detail->value)->where('ingestion_run_id', $this->runOf('slot-run-0002')->id)->sole();
        $this->assertSame(ObservationResult::Unavailable, $observation->result);
        $this->assertSame(404, $observation->http_status);
        $this->assertSame($listing->current_snapshot_id, $observation->snapshot_id);
        $this->assertSame(LifecycleStatus::Active, $listing->lifecycle_status, 'A 404 alone never removes a listing.');
        $this->assertSame(0, $listing->missing_run_count);
        $this->assertSame(IngestionRunStatus::Succeeded, $this->runOf('slot-run-0002')->status);
    }

    public function test_a_404_for_a_listing_that_was_never_tracked_just_finishes_the_task(): void
    {
        $this->useScriptedAdapter(beforeFetch: function (ListingReference $reference): void {
            throw new ListingUnavailable(410, 'fake_source');
        });
        $this->poll('slot-run-0001');

        $this->drain();

        $this->assertSame(0, SourceListing::query()->count());
        $this->assertSame([FetchTaskOutcome::Unavailable], FetchTaskRecord::query()->get()->pluck('outcome')->unique()->values()->all());
        $this->assertSame(IngestionRunStatus::Succeeded, $this->runOf('slot-run-0001')->status);
    }

    public function test_an_unexpected_error_counts_as_a_retryable_attempt_and_is_recorded_by_class_only(): void
    {
        $this->useScriptedAdapter(beforeFetch: function (ListingReference $reference): void {
            if ($reference->externalId === 'fake-003') {
                throw new RuntimeException('secret body');
            }
        });
        $this->poll('slot-run-0001');

        $this->drain();

        $task = $this->taskOf('fake-003');
        $this->assertSame(1, $task->attempts);
        $this->assertSame('unexpected_error', $task->last_error_code);
        $error = IngestionErrorRecord::query()->sole();
        $this->assertStringNotContainsString('secret', $error->message);
    }

    public function test_the_failed_hook_fails_a_task_the_queue_gave_up_on(): void
    {
        $this->poll('slot-run-0001');
        $task = $this->taskOf('fake-001');

        $this->fetchService()->failed(new FetchRequest($task->id, $task->ingestion_run_id, self::CORRELATION), new RuntimeException('timeout'));

        $this->assertSame(FetchTaskState::Failed, $task->refresh()->state);
        $this->assertSame('job_failed', $task->refresh()->last_error_code);
    }

    public function test_the_job_waits_without_an_attempt_cap_and_carries_identifiers_only(): void
    {
        $job = new FetchListing('task-id', 'run-id', self::CORRELATION);

        $this->assertSame('fetch', $job->queue);
        $this->assertSame('task-id', $job->uniqueId());
        $this->assertInstanceOf(ShouldBeUnique::class, $job);
        $this->assertInstanceOf(ShouldQueueAfterCommit::class, $job);
        $this->assertSame(60, (new ReflectionClass($job))->getAttributes(Timeout::class)[0]->newInstance()->timeout);
        $this->assertSame([], (new ReflectionClass($job))->getAttributes(Tries::class), 'Waiting must not be capped by queue attempts.');
        $this->assertEqualsWithDelta(time() + FetchListing::MAX_WAIT_SECONDS, $job->retryUntil()->getTimestamp(), 5);
        $this->assertSame(['taskId', 'runId', 'correlationId'], array_values(array_intersect(array_keys(get_object_vars($job)), ['taskId', 'runId', 'correlationId'])));
        $this->assertContains('fetch', $job->tags());
    }

    /**
     * A failure before the task is claimed (here the run lookup) is not caught
     * by the service and reaches the queue worker. The job has no attempt cap,
     * so it must back off and stop after a bounded number of exceptions instead
     * of being released at once, again and again, for three days.
     */
    public function test_an_exception_that_escapes_the_fetch_job_backs_off_and_is_bounded(): void
    {
        $this->poll('slot-run-0001');
        $job = Queue::pushed(FetchListing::class)->first();
        $this->assertInstanceOf(FetchListing::class, $job);

        $this->mock(IngestionRunRepository::class, function ($mock): void {
            $mock->shouldReceive('findById')->andThrow(new RuntimeException('The database went away.'));
        });

        try {
            $job->handle($this->app->make(FetchListingDetail::class));
            $this->fail('A failure before the claim must reach the queue worker.');
        } catch (RuntimeException $exception) {
            $this->assertSame('The database went away.', $exception->getMessage());
        }

        $this->assertGreaterThanOrEqual(30, $job->backoff()[0], 'An escaped exception must not be retried at once.');
        $maxExceptions = (new ReflectionClass($job))->getAttributes(MaxExceptions::class);
        $this->assertNotSame([], $maxExceptions, 'Repeated exceptions must end the job and fail the task.');
        $this->assertLessThanOrEqual(10, $maxExceptions[0]->newInstance()->maxExceptions);
    }

    // ---------------------------------------------------------------------
    // Finalisation
    // ---------------------------------------------------------------------

    public function test_a_run_is_finalised_exactly_once_when_two_finishers_race(): void
    {
        $this->poll('slot-run-0001');
        $run = $this->runOf('slot-run-0001');
        $now = $this->clock->now()->toDateTimeImmutable();
        $tasks = $this->app->make(FetchTaskRepository::class);

        foreach (FetchTaskRecord::query()->pluck('id') as $taskId) {
            $tasks->claim($taskId, $now->modify('+5 minutes'));
            $tasks->complete($taskId, FetchTaskOutcome::Unchanged, 200, $now);
        }

        $finalize = $this->app->make(FinalizeIngestionRun::class);
        $results = [$finalize($run->id, true), $finalize($run->id, true), $finalize($run->id)];

        $this->assertSame(IngestionRunStatus::Succeeded, $results[0]);
        $this->assertSame([null, null], [$results[1], $results[2]]);
        $this->assertSame(IngestionRunStatus::Succeeded, $this->runOf('slot-run-0001')->status);
    }

    public function test_the_last_job_cannot_finalise_a_run_whose_discovery_has_not_announced_itself(): void
    {
        $this->poll('slot-run-0001');
        $run = $this->runOf('slot-run-0001');
        $this->app->make(IngestionRunRepository::class)->mergeMetrics($run->id, ['phase' => 'discovering']);
        $this->drain();

        $this->assertSame(IngestionRunStatus::Running, $this->runOf('slot-run-0001')->status);
        $this->assertNull($this->app->make(FinalizeIngestionRun::class)($run->id, true));
    }

    public function test_a_stuck_run_is_finalised_after_its_idle_timeout_and_a_waiting_one_is_left_alone(): void
    {
        $this->poll('slot-run-0001');
        $this->forgetQueued();
        $stuck = $this->app->make(FinalizeStuckRuns::class);

        $this->clock->travelTo('2026-12-13 12:00:00');
        $this->assertSame(0, $stuck(), 'Two days of silence is a weekend, not a stall.');
        $this->assertSame(IngestionRunStatus::Running, $this->runOf('slot-run-0001')->status);

        $this->clock->travelTo('2026-12-15 12:30:00');
        $this->assertSame(1, $stuck());

        $run = $this->runOf('slot-run-0001');
        $this->assertSame(IngestionRunStatus::Failed, $run->status);
        $this->assertSame(3, $run->metrics['fetch_skipped']);
        $this->assertSame([FetchTaskState::Skipped], FetchTaskRecord::query()->get()->pluck('state')->unique()->values()->all());
        $this->assertSame(0, $stuck());
    }

    public function test_the_safety_job_finalises_a_run_whose_last_job_died_before_finalising(): void
    {
        $this->poll('slot-run-0001');
        $tasks = $this->app->make(FetchTaskRepository::class);
        $now = $this->clock->now()->toDateTimeImmutable();

        foreach (FetchTaskRecord::query()->pluck('id') as $taskId) {
            $tasks->claim($taskId, $now->modify('+5 minutes'));
            $tasks->complete($taskId, FetchTaskOutcome::Created, 200, $now);
        }

        $this->assertSame(IngestionRunStatus::Running, $this->runOf('slot-run-0001')->status);
        $this->assertSame(1, $this->app->make(FinalizeStuckRuns::class)());
        $this->assertSame(IngestionRunStatus::Succeeded, $this->runOf('slot-run-0001')->status);
    }

    public function test_a_worker_that_vanished_mid_task_has_its_task_released_by_the_safety_job(): void
    {
        $this->poll('slot-run-0001');
        $task = $this->taskOf('fake-001');
        $this->app->make(FetchTaskRepository::class)->claim($task->id, $this->clock->now()->addMinutes(5)->toDateTimeImmutable());
        $this->clock->travelTo($this->clock->now()->addMinutes(30));

        $this->app->make(FinalizeStuckRuns::class)();

        $task->refresh();
        $this->assertSame(FetchTaskState::Pending, $task->state);
        $this->assertSame(1, $task->attempts);
        $this->assertSame('worker_lost', $task->last_error_code);
    }

    // ---------------------------------------------------------------------
    // Lifecycle
    // ---------------------------------------------------------------------

    public function test_a_complete_successful_run_advances_the_lifecycle_of_the_listings_it_omitted(): void
    {
        $this->firstCompleteRun();
        $this->useScriptedAdapter(['fake-001', 'fake-002']);
        $this->clock->travelTo('2026-12-12 12:00:00');

        $second = $this->poll('slot-run-0002');

        $this->assertSame(IngestionRunStatus::Succeeded, $second->status);
        $this->assertSame(1, $second->missing_count);
        $this->assertSame(1, $this->listing('fake-003')->missing_run_count);
        $this->assertSame(0, $this->listing('fake-001')->missing_run_count);
        $this->assertTrue($second->metrics['lifecycle_applied']);
        $this->assertSame(1, ListingObservation::query()->where('result', ObservationResult::Absent->value)->count());
    }

    public function test_a_run_that_ends_after_its_fetch_tasks_applies_the_lifecycle_too(): void
    {
        $this->firstCompleteRun();
        $this->useScriptedAdapter(['fake-001', 'fake-002']);
        $this->clock->travelTo('2026-12-20 12:00:00');

        $this->poll('slot-run-0002');
        $this->assertSame(0, $this->listing('fake-003')->missing_run_count, 'The run is still waiting for its tasks.');
        $this->drain();

        $this->assertSame(IngestionRunStatus::Succeeded, $this->runOf('slot-run-0002')->status);
        $this->assertSame(1, $this->listing('fake-003')->missing_run_count);
        $this->assertSame(1, $this->runOf('slot-run-0002')->missing_count);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function incompleteScenarios(): array
    {
        return [
            'partial' => ['partial'],
            'failed' => ['failed'],
            'truncated' => ['truncated'],
            'access blocked' => ['access_blocked'],
            'policy blocked' => ['policy_blocked'],
            'cancelled' => ['cancelled'],
        ];
    }

    #[DataProvider('incompleteScenarios')]
    public function test_a_run_that_is_not_a_complete_success_leaves_every_listing_untouched(string $scenario): void
    {
        $this->firstCompleteRun();
        $before = SourceListing::query()->orderBy('external_id')->get()->map(fn (SourceListing $listing): array => [
            $listing->external_id, $listing->lifecycle_status->value, $listing->missing_run_count, $listing->last_seen_at->toIso8601String(),
        ])->all();
        $absentBefore = ListingObservation::query()->where('result', ObservationResult::Absent->value)->count();

        $beforeFetch = match ($scenario) {
            'partial' => fn (ListingReference $reference) => $reference->externalId === 'fake-001' ? throw new ResponseRejected('Changed.', 'fake_source', 'unexpected_markup') : null,
            'failed' => fn (ListingReference $reference) => throw new ResponseRejected('Changed.', 'fake_source', 'unexpected_markup'),
            'access_blocked' => fn (ListingReference $reference) => throw new AccessBlocked('Blocked.', 'fake_source', 'http_403'),
            'policy_blocked' => fn (ListingReference $reference) => throw new PolicyBlocked(DenialReason::StatusNotApproved, 'Not approved.', 'fake_source'),
            'cancelled' => fn (ListingReference $reference) => throw new PolicyBlocked(DenialReason::SourceDisabled, 'Disabled.', 'fake_source'),
            default => null,
        };
        $onDiscover = $scenario === 'truncated'
            ? fn (DiscoveryCursor $cursor): DiscoveryPage => new DiscoveryPage([$this->reference('fake-001')], $cursor->advancedTo('p2'))
            : fn (DiscoveryCursor $cursor): DiscoveryPage => new DiscoveryPage([$this->reference('fake-001'), $this->reference('fake-002')], null);
        $this->useScriptedAdapter(beforeFetch: $beforeFetch, maxPages: $scenario === 'truncated' ? 1 : 5, onDiscover: $onDiscover);
        config(['sift.circuit_breaker.access_blocked_fetch_threshold' => 1]);
        $this->clock->travelTo('2026-12-20 12:00:00');

        $this->poll('slot-run-0002');
        $this->drain();

        $expected = match ($scenario) {
            'partial' => IngestionRunStatus::Partial,
            'failed' => IngestionRunStatus::Failed,
            'access_blocked', 'policy_blocked' => IngestionRunStatus::Blocked,
            'cancelled' => IngestionRunStatus::Cancelled,
            default => IngestionRunStatus::Succeeded,
        };
        $run = $this->runOf('slot-run-0002');
        $this->assertSame($expected, $run->status, $scenario);
        $this->assertSame(0, $run->missing_count);
        $this->assertFalse($run->metrics['lifecycle_applied']);
        $after = SourceListing::query()->orderBy('external_id')->get()->map(fn (SourceListing $listing): array => [
            $listing->external_id, $listing->lifecycle_status->value, $listing->missing_run_count, $listing->last_seen_at->toIso8601String(),
        ])->values()->all();
        $this->assertSame($before[2], $after[2], 'The omitted listing is untouched.');
        $this->assertSame(array_column($before, 2), array_column($after, 2), 'No missing counter moved.');
        $this->assertSame(array_column($before, 1), array_column($after, 1), 'No lifecycle status moved.');
        $this->assertSame($absentBefore, ListingObservation::query()->where('result', ObservationResult::Absent->value)->count());
    }

    public function test_a_run_that_a_newer_run_has_overtaken_never_applies_its_lifecycle(): void
    {
        $this->firstCompleteRun();
        $this->useScriptedAdapter(['fake-001', 'fake-002']);
        $this->clock->travelTo('2026-12-20 12:00:00');
        $slow = $this->poll('slot-run-0002');
        $this->assertSame(IngestionRunStatus::Running, $slow->status);

        IngestionRunRecord::factory()->create([
            'source_id' => $slow->source_id,
            'source_policy_id' => $slow->source_policy_id,
            'status' => IngestionRunStatus::Succeeded,
            'created_at' => $this->clock->now()->addMinutes(10),
        ]);
        $this->drain();

        $run = $this->runOf('slot-run-0002');
        $this->assertSame(IngestionRunStatus::Succeeded, $run->status);
        $this->assertFalse($run->metrics['lifecycle_applied'], 'A run that was overtaken is stale evidence.');
        $this->assertSame(0, $this->listing('fake-003')->missing_run_count);
    }

    // ---------------------------------------------------------------------
    // The pipeline as a whole
    // ---------------------------------------------------------------------

    public function test_the_whole_pipeline_is_idempotent_and_a_changed_detail_page_creates_a_snapshot(): void
    {
        $this->firstCompleteRun();
        $this->assertSame([3, 3], [ListingSnapshot::query()->count(), ListingObservation::query()->where('kind', ObservationKind::Detail->value)->count()]);

        $this->forgetQueued();
        $this->clock->travelTo('2026-12-20 12:00:00');
        $this->poll('slot-run-0002');
        $this->drain();

        $this->assertSame(3, ListingSnapshot::query()->count(), 'Unchanged content adds no snapshot.');
        $this->assertSame(6, ListingObservation::query()->where('kind', ObservationKind::Detail->value)->count(), 'One more detail observation per listing.');
        $this->assertSame(IngestionRunStatus::Succeeded, $this->runOf('slot-run-0002')->status);
        $this->assertSame(6, $this->runOf('slot-run-0002')->unchanged_count, 'Three discovery sightings and three unchanged detail fetches.');

        $this->useScriptedAdapter(onNormalize: fn (ListingCandidate $candidate): ListingCandidate => $candidate->externalId === 'fake-002'
            ? new ListingCandidate(...array_replace(get_object_vars($candidate), ['title' => $candidate->title.' (updated)']))
            : $candidate);
        $this->forgetQueued();
        $this->clock->travelTo('2026-12-30 12:00:00');
        $this->poll('slot-run-0003');
        $this->drain();

        $this->assertSame(4, ListingSnapshot::query()->count(), 'Only the changed listing got a snapshot.');
        $third = $this->runOf('slot-run-0003');
        $this->assertSame(1, $third->changed_count);
        $this->assertSame(IngestionRunStatus::Succeeded, $third->status);
    }

    public function test_the_scheduled_commands_are_registered(): void
    {
        $this->assertSame(0, Artisan::call('ingestion:dispatch-pending-fetches'));
        $this->assertSame(0, Artisan::call('ingestion:finalize-stuck-runs'));

        $events = collect($this->app->make(Schedule::class)->events())->map(fn ($event): string => (string) $event->command);

        $this->assertTrue($events->contains(fn (string $command): bool => str_contains($command, 'ingestion:dispatch-pending-fetches')));
        $this->assertTrue($events->contains(fn (string $command): bool => str_contains($command, 'ingestion:finalize-stuck-runs')));
    }

    // ---------------------------------------------------------------------
    // Re-dispatching
    // ---------------------------------------------------------------------

    public function test_the_pending_fetch_command_queues_tasks_that_lost_their_job_but_only_inside_the_window(): void
    {
        $this->giveFakeSourceWorkingHours();
        $this->poll('slot-run-0001');
        $this->forgetQueued();
        Queue::fake();
        $dispatch = $this->app->make(DispatchPendingFetches::class);

        $this->clock->travelTo('2026-12-11 17:30:00');
        $this->assertSame(0, $dispatch(CorrelationId::fromString(self::CORRELATION)), 'The window is closed.');
        Queue::assertNothingPushed();

        $this->clock->travelTo('2026-12-14 10:00:00');
        $this->assertSame(3, $dispatch(CorrelationId::fromString(self::CORRELATION)));
        Queue::assertPushed(FetchListing::class, 3);
        $this->assertSame(0, $dispatch(CorrelationId::fromString(self::CORRELATION)), 'A task that was just queued is not queued twice.');

        $this->clock->travelTo('2026-12-14 10:20:00');
        $this->assertSame(3, $dispatch(CorrelationId::fromString(self::CORRELATION)), 'It is queued again once the redispatch interval passed.');
    }

    public function test_redispatching_a_pending_task_does_not_reset_its_idle_clock(): void
    {
        $this->poll('slot-run-0001');
        $this->forgetQueued();
        Queue::fake();
        $run = $this->runOf('slot-run-0001');
        $tasks = $this->app->make(FetchTaskRepository::class);
        $before = $tasks->lastActivityAt($run->id);

        $this->clock->travelTo('2026-12-12 12:00:00');
        $this->assertSame(3, $this->app->make(DispatchPendingFetches::class)(CorrelationId::fromString(self::CORRELATION)));
        $this->assertEquals($before, $tasks->lastActivityAt($run->id), 'Re-queueing must not touch task updated_at.');

        $this->clock->travelTo('2026-12-15 12:30:00');
        $this->assertSame(1, $this->app->make(FinalizeStuckRuns::class)());
        $this->assertSame(IngestionRunStatus::Failed, $this->runOf('slot-run-0001')->status);
    }

    public function test_the_per_source_fetch_settings_are_documented_defaults_in_the_configuration(): void
    {
        $this->assertSame(['php', 'javascript', 'testing'], config('sift.sources.just_join_it.categories'));
        $this->assertSame(120, config('sift.sources.just_join_it.max_fetches_per_run'));
        $this->assertSame(3, config('sift.sources.just_join_it.recheck_after_days'));
        $this->assertSame(3, config('sift.ingestion.fetch.max_attempts'));
        $this->assertGreaterThanOrEqual(48, config('sift.ingestion.fetch.run_idle_timeout_hours'));
    }
}
