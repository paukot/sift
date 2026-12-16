<?php

namespace Tests\Feature\Ingestion;

use App\Modules\Ingestion\Application\Contracts\DiscoveryCursorRepository;
use App\Modules\Ingestion\Application\Contracts\DispatchesFetchTasks;
use App\Modules\Ingestion\Application\Contracts\SeenListingRegistry;
use App\Modules\Ingestion\Application\Data\DiscoveryState;
use App\Modules\Ingestion\Application\RunSourcePoll;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Domain\RunSlot;
use App\Modules\Ingestion\Infrastructure\Jobs\PollSource;
use App\Modules\Ingestion\Infrastructure\Models\IngestionErrorRecord;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Ingestion\Infrastructure\Models\SeenListingRecord;
use App\Modules\Ingestion\Infrastructure\Models\SourceCursorRecord;
use App\Modules\Listings\Infrastructure\Models\ListingChangeEvent;
use App\Modules\Listings\Infrastructure\Models\ListingObservation;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Sources\Application\Contracts\SourceHttpClientFactory;
use App\Modules\Sources\Application\Data\DiscoveryCursor;
use App\Modules\Sources\Application\Data\DiscoveryPage;
use App\Modules\Sources\Application\Data\ListingCandidate;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\SourceCapabilities;
use App\Modules\Sources\Application\SourceAdapterRegistry;
use App\Modules\Sources\Domain\AcquisitionMethod;
use App\Modules\Sources\Domain\Failure\AccessBlocked;
use App\Modules\Sources\Domain\Failure\RetryableTransport;
use App\Modules\Sources\Infrastructure\Adapters\Fake\FakeListingFixtures;
use App\Modules\Sources\Infrastructure\Adapters\Fake\FakeSourceAdapter;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Shared\Clock\Clock;
use Closure;
use Database\Seeders\SourceSeeder;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\FrozenClock;
use Tests\Support\RecordingFetchTaskPlanner;
use Tests\Support\RetainingSeenListingRegistry;
use Tests\Support\ScriptedSourceAdapter;
use Tests\Support\ScriptedSourceAdapterFactory;
use Tests\Support\StubQueueJob;
use Tests\TestCase;

/**
 * Discovery of the fake source through the real poll job: durable cursor,
 * resume, scope, inline commits, change detection and counters.
 */
class DiscoverSourceTest extends TestCase
{
    use RefreshDatabase;

    private const CORRELATION = '3f2504e0-4f89-41d3-9a0c-0305e82c3301';

    private const FIRST_SLOT = 'slot-0001-aaaa';

    private const SECOND_SLOT = 'slot-0002-bbbb';

    /** @var list<string|null> Cursor positions the scripted adapter was asked for, in order. */
    private array $requested = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(Clock::class, new FrozenClock('2026-12-11 12:00:00'));
        $this->app->make(SourceSeeder::class)->setContainer($this->app)();
    }

    /**
     * Finalising a run clears its seen set; keep it for the tests that look at it.
     */
    private function keepSeenSets(): void
    {
        $this->app->instance(SeenListingRegistry::class, new RetainingSeenListingRegistry($this->app->make(SeenListingRegistry::class)));
    }

    private function sourceId(): string
    {
        return Source::query()->where('code', 'fake_source')->sole()->id;
    }

    private function cursors(): DiscoveryCursorRepository
    {
        return $this->app->make(DiscoveryCursorRepository::class);
    }

    private function reference(string $id, bool $inScope = true): ListingReference
    {
        return new ListingReference('fake_source', $id, FakeListingFixtures::urlFor($id), [], $inScope);
    }

    /**
     * Three pages of one listing each: the first at no position, then `p2`,
     * then `p3` (the last).
     *
     * @param  Closure(string|null): void|null  $beforePage  Runs when a page is requested; throw to fail it.
     * @return Closure(DiscoveryCursor, int): DiscoveryPage
     */
    private function threePages(?Closure $beforePage = null): Closure
    {
        return function (DiscoveryCursor $cursor) use ($beforePage): DiscoveryPage {
            $this->requested[] = $cursor->position;

            if ($beforePage !== null) {
                $beforePage($cursor->position);
            }

            return match ($cursor->position) {
                null => new DiscoveryPage([$this->reference('fake-001')], $cursor->advancedTo('p2')),
                'p2' => new DiscoveryPage([$this->reference('fake-002')], $cursor->advancedTo('p3')),
                default => new DiscoveryPage([$this->reference('fake-003')], null),
            };
        };
    }

    private function useAdapter(ScriptedSourceAdapter $adapter): ScriptedSourceAdapter
    {
        $this->app->singleton(
            SourceAdapterRegistry::class,
            fn ($app): SourceAdapterRegistry => new SourceAdapterRegistry(
                [FakeSourceAdapter::SOURCE_CODE => new ScriptedSourceAdapterFactory($adapter)],
                $app->make(SourceHttpClientFactory::class),
            ),
        );

        return $adapter;
    }

    private function adapter(?Closure $onDiscover = null, ?Closure $onNormalize = null, ?SourceCapabilities $capabilities = null, ?int $maxPages = 5): ScriptedSourceAdapter
    {
        return $this->useAdapter(new ScriptedSourceAdapter(
            new FakeSourceAdapter($this->app->make(Clock::class)),
            $onDiscover,
            null,
            $maxPages,
            $capabilities,
            $onNormalize,
        ));
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function rebuilt(ListingCandidate $candidate, array $changes): ListingCandidate
    {
        return new ListingCandidate(...array_replace(get_object_vars($candidate), $changes));
    }

    private function pollJob(string $token = self::FIRST_SLOT): PollSource
    {
        return new PollSource('fake_source', RunSlot::manual($token)->value, self::CORRELATION);
    }

    private function runJob(string $token = self::FIRST_SLOT): void
    {
        $this->app->make(Dispatcher::class)->dispatchSync($this->pollJob($token));
    }

    private function attempt(int $attempt, string $token = self::FIRST_SLOT): StubQueueJob
    {
        $stub = new StubQueueJob($this->app, 'job-'.$attempt, 'poll', $attempt);
        $job = $this->pollJob($token);
        $job->setJob($stub);
        $job->handle($this->app->make(RunSourcePoll::class));

        return $stub;
    }

    private function runOf(string $token): IngestionRunRecord
    {
        return IngestionRunRecord::query()->where('idempotency_key', RunSlot::manual($token)->idempotencyKey('fake_source'))->sole();
    }

    private function observationsOf(string $externalId): int
    {
        return ListingObservation::query()->whereIn('source_listing_id', SourceListing::query()->where('external_id', $externalId)->pluck('id'))->count();
    }

    private function snapshotsOf(string $externalId): int
    {
        return ListingSnapshot::query()->whereIn('source_listing_id', SourceListing::query()->where('external_id', $externalId)->pluck('id'))->count();
    }

    public function test_the_cursor_is_saved_after_each_page_and_a_retry_resumes_at_the_failed_page(): void
    {
        $failOnce = true;
        $this->adapter($this->threePages(function (?string $position) use (&$failOnce): void {
            if ($position === 'p2' && $failOnce) {
                $failOnce = false;

                throw new RetryableTransport('The source timed out.', 'fake_source', 'timeout');
            }
        }));

        $first = $this->attempt(1);

        $this->assertTrue($first->isReleased());
        $run = $this->runOf(self::FIRST_SLOT);
        $this->assertSame(IngestionRunStatus::Queued, $run->status);

        $stored = $this->cursors()->find($this->sourceId());
        $this->assertSame('p2', $stored->position, 'The cursor points at the page that failed.');
        $this->assertSame(1, $stored->pagesFetched);
        $this->assertFalse($stored->completed);
        $this->assertSame($run->id, $stored->runId);
        $this->assertSame(1, $stored->version);
        $this->assertSame(['listing' => 1], ['listing' => SourceListing::query()->count()], 'The first page stays committed.');
        $this->assertSame(1, $run->created_count, 'The counters of the committed page were saved.');
        $this->assertSame(1, $run->discovered_count);

        $second = $this->attempt(2);

        $this->assertFalse($second->isReleased());
        $this->assertSame([null, 'p2', 'p2', 'p3'], $this->requested, 'The retry asks for page 2 and never for page 1 again.');

        $run = $this->runOf(self::FIRST_SLOT);
        $this->assertSame(IngestionRunStatus::Succeeded, $run->status);
        $this->assertSame(3, $run->created_count);
        $this->assertSame(3, $run->discovered_count);
        $this->assertSame(3, SourceListing::query()->count());
        $this->assertSame(3, ListingObservation::query()->count());
        $this->assertTrue($run->metrics['discovery_complete']);
        $this->assertSame(3, $run->metrics['pages']);
    }

    public function test_a_completed_discovery_resets_the_cursor_and_records_the_success_time(): void
    {
        $this->adapter($this->threePages());

        $this->runJob();

        $stored = $this->cursors()->find($this->sourceId());
        $this->assertNull($stored->position);
        $this->assertSame(0, $stored->pagesFetched);
        $this->assertTrue($stored->completed);
        $this->assertNotNull($stored->lastSuccessAt);
        $this->assertSame('2026-12-11T12:00:00+00:00', $stored->lastSuccessAt->format('c'));
        $this->assertSame('fake-1', $stored->adapterVersion);
        $this->assertSame(3, $stored->version);
        $this->assertSame(1, SourceCursorRecord::query()->count(), 'One row per source and kind.');

        $this->runJob(self::SECOND_SLOT);

        $this->assertSame([null, 'p2', 'p3', null, 'p2', 'p3'], $this->requested, 'The next run starts again at page one.');
    }

    public function test_a_failing_page_leaves_earlier_pages_committed_and_the_cursor_on_the_failed_page(): void
    {
        $this->adapter($this->threePages(function (?string $position): void {
            if ($position === 'p3') {
                throw new AccessBlocked('The source answered 403.', 'fake_source', 'http_403');
            }
        }));

        $this->attempt(1);

        $run = $this->runOf(self::FIRST_SLOT);
        $this->assertSame(IngestionRunStatus::Blocked, $run->status);
        $this->assertSame(['fake-001', 'fake-002'], SourceListing::query()->orderBy('external_id')->pluck('external_id')->all());
        $this->assertSame('p3', $this->cursors()->find($this->sourceId())->position);
        $this->assertSame(2, $run->created_count);
    }

    public function test_a_second_run_creates_observations_only_for_unchanged_listings(): void
    {
        $this->adapter($this->threePages());
        $this->runJob();
        $this->runJob(self::SECOND_SLOT);

        $first = $this->runOf(self::FIRST_SLOT);
        $second = $this->runOf(self::SECOND_SLOT);

        $this->assertSame([3, 0, 0], [$first->created_count, $first->changed_count, $first->unchanged_count]);
        $this->assertSame([0, 0, 3], [$second->created_count, $second->changed_count, $second->unchanged_count]);
        $this->assertSame(3, SourceListing::query()->count());
        $this->assertSame(3, ListingSnapshot::query()->count(), 'No additional snapshot.');
        $this->assertSame(6, ListingObservation::query()->count(), 'One additional observation per listing.');

        foreach (FakeListingFixtures::discoverableIds() as $id) {
            $this->assertSame(2, $this->observationsOf($id));
            $this->assertSame(1, $this->snapshotsOf($id));
        }
    }

    public function test_the_run_counters_match_the_database_rows(): void
    {
        $this->adapter($this->threePages());
        $this->runJob();
        $this->runJob(self::SECOND_SLOT);

        $outcomes = IngestionRunRecord::query()->get()->sum(fn (IngestionRunRecord $run): int => $run->created_count + $run->changed_count + $run->unchanged_count);

        $created = (int) IngestionRunRecord::query()->sum('created_count');
        $changed = (int) IngestionRunRecord::query()->sum('changed_count');

        $this->assertSame(SourceListing::query()->count(), $created);
        $this->assertSame(ListingObservation::query()->count(), $outcomes);
        $this->assertSame(ListingSnapshot::query()->count(), $created + $changed);
    }

    public function test_changed_content_creates_a_new_snapshot_and_a_change_event(): void
    {
        $this->adapter($this->threePages());
        $this->runJob();

        $this->adapter($this->threePages(), onNormalize: fn (ListingCandidate $candidate): ListingCandidate => $candidate->externalId === 'fake-001'
            ? $this->rebuilt($candidate, ['title' => 'Principal Backend Developer (PHP)'])
            : $candidate);
        $this->runJob(self::SECOND_SLOT);

        $second = $this->runOf(self::SECOND_SLOT);
        $this->assertSame([0, 1, 2], [$second->created_count, $second->changed_count, $second->unchanged_count]);
        $this->assertSame(2, $this->snapshotsOf('fake-001'));
        $this->assertSame(1, $this->snapshotsOf('fake-002'));
        $this->assertSame(4, ListingSnapshot::query()->count());
        $this->assertSame(
            'Principal Backend Developer (PHP)',
            SourceListing::query()->where('external_id', 'fake-001')->sole()->currentSnapshot?->title,
        );
        $this->assertGreaterThanOrEqual(1, ListingChangeEvent::query()->count());
    }

    public function test_out_of_scope_references_create_nothing(): void
    {
        $adapter = $this->adapter(fn (DiscoveryCursor $cursor): DiscoveryPage => new DiscoveryPage(
            [$this->reference('fake-001'), $this->reference('fake-002', inScope: false)],
            null,
            skippedOutOfScope: 4,
        ));

        $this->runJob();

        $run = $this->runOf(self::FIRST_SLOT);
        $this->assertSame(['fake-001'], SourceListing::query()->pluck('external_id')->all());
        $this->assertSame(1, $adapter->fetchCalls, 'An out-of-scope reference is never fetched.');
        $this->assertSame(2, $run->discovered_count);
        $this->assertSame(5, $run->metrics['skipped_out_of_scope']);
        $this->assertSame(1, $run->created_count);
        $this->assertSame(IngestionRunStatus::Succeeded, $run->status);
    }

    public function test_a_tracked_listing_that_becomes_out_of_scope_only_gets_a_sighting(): void
    {
        $this->adapter($this->threePages());
        $this->runJob();

        $adapter = $this->adapter(fn (DiscoveryCursor $cursor): DiscoveryPage => new DiscoveryPage(
            [$this->reference('fake-001'), $this->reference('fake-002', inScope: false)],
            null,
        ));
        $this->runJob(self::SECOND_SLOT);

        $second = $this->runOf(self::SECOND_SLOT);
        $this->assertSame(1, $adapter->fetchCalls);
        $this->assertSame(2, $second->unchanged_count, 'One re-read listing and one sighting.');
        $this->assertSame(0, $second->created_count + $second->changed_count);
        $this->assertSame(2, $this->observationsOf('fake-002'));
        $this->assertSame(1, $this->snapshotsOf('fake-002'));
        $this->assertSame(1, $second->metrics['skipped_out_of_scope']);
    }

    public function test_inline_references_are_committed_with_canonical_facets(): void
    {
        $this->seed(TaxonomySeeder::class);
        $this->adapter($this->threePages());

        $this->runJob();

        $listing = SourceListing::query()->where('external_id', 'fake-001')->sole();
        $snapshot = $listing->currentSnapshot;

        $this->assertNotNull($snapshot);
        $this->assertSame('Senior Backend Developer (PHP)', $snapshot->title);
        $this->assertSame('hybrid', $snapshot->work_mode?->value);
        $this->assertNotNull($snapshot->role_term_id);
        $this->assertNotNull($snapshot->seniority_term_id);
        $this->assertSame('fake-1', $snapshot->adapter_version);
        $this->assertSame(1, $snapshot->policy_version);
        $this->assertSame($this->runOf(self::FIRST_SLOT)->id, ListingObservation::query()->where('source_listing_id', $listing->id)->sole()->ingestion_run_id);
        $this->assertSame('https://fake-source.test/jobs/fake-001', $listing->canonical_url);
    }

    public function test_an_invalid_candidate_is_recorded_and_does_not_stop_the_page(): void
    {
        $this->keepSeenSets();
        $this->adapter(fn (DiscoveryCursor $cursor): DiscoveryPage => new DiscoveryPage(
            [$this->reference('fake-001'), $this->reference('fake-invalid'), $this->reference('fake-002')],
            null,
        ));

        $this->runJob();

        $run = $this->runOf(self::FIRST_SLOT);
        $this->assertSame(IngestionRunStatus::Partial, $run->status);
        $this->assertSame(2, $run->created_count);
        $this->assertSame(1, $run->error_count);
        $this->assertSame(1, $run->metrics['invalid']);
        $this->assertSame('fake-invalid', IngestionErrorRecord::query()->sole()->listing_reference);
        $this->assertContains('fake-invalid', SeenListingRecord::query()->where('ingestion_run_id', $run->id)->pluck('external_id')->all(), 'An unreadable listing is still on the board.');
    }

    public function test_a_canonical_url_that_belongs_to_another_listing_is_recorded_as_an_error(): void
    {
        $this->adapter(
            fn (DiscoveryCursor $cursor): DiscoveryPage => new DiscoveryPage([$this->reference('fake-001'), $this->reference('fake-002')], null),
            onNormalize: fn (ListingCandidate $candidate): ListingCandidate => $candidate->externalId === 'fake-002'
                ? $this->rebuilt($candidate, ['canonicalUrl' => FakeListingFixtures::urlFor('fake-001')])
                : $candidate,
        );

        $this->runJob();

        $run = $this->runOf(self::FIRST_SLOT);
        $error = IngestionErrorRecord::query()->sole();
        $this->assertSame('listing_identity_conflict', $error->code);
        $this->assertSame('invalid_domain_data', $error->failure_category);
        $this->assertSame('fake-002', $error->listing_reference);
        $this->assertFalse($error->retryable);
        $this->assertSame(['fake-001'], SourceListing::query()->pluck('external_id')->all());
        $this->assertSame(IngestionRunStatus::Partial, $run->status);
        $this->assertSame(1, $run->created_count);
    }

    public function test_every_discovered_external_id_goes_into_the_runs_seen_set(): void
    {
        $this->keepSeenSets();
        $this->adapter(fn (DiscoveryCursor $cursor): DiscoveryPage => new DiscoveryPage(
            [$this->reference('fake-001'), $this->reference('fake-002', inScope: false), $this->reference('fake-003')],
            null,
        ));

        $this->runJob();

        $seen = SeenListingRecord::query()->where('ingestion_run_id', $this->runOf(self::FIRST_SLOT)->id)->orderBy('external_id')->pluck('external_id')->all();
        $this->assertSame(['fake-001', 'fake-002', 'fake-003'], $seen);
    }

    public function test_a_stale_cursor_version_is_a_retryable_conflict_and_nothing_of_the_page_is_kept(): void
    {
        $moved = false;
        $this->adapter($this->threePages(function (?string $position) use (&$moved): void {
            if (! $moved) {
                $moved = true;
                $this->cursors()->save(DiscoveryState::fresh($this->sourceId()));
            }
        }));

        $first = $this->attempt(1);

        $this->assertTrue($first->isReleased(), 'A cursor conflict is retried, not failed.');
        $run = $this->runOf(self::FIRST_SLOT);
        $this->assertSame(IngestionRunStatus::Queued, $run->status);
        $this->assertSame(0, SourceListing::query()->count(), 'The page rolled back with its cursor.');
        $this->assertSame('cursor_conflict', IngestionErrorRecord::query()->sole()->code);
        $this->assertSame(1, $this->cursors()->find($this->sourceId())->version, 'The other writer\'s state was not overwritten.');

        $this->attempt(2);

        $run = $this->runOf(self::FIRST_SLOT);
        $this->assertSame(IngestionRunStatus::Succeeded, $run->status);
        $this->assertSame(3, SourceListing::query()->count());
    }

    public function test_a_pass_that_continues_another_runs_cursor_is_never_complete(): void
    {
        $this->cursors()->save(DiscoveryState::at(
            $this->sourceId(),
            new DiscoveryCursor('p2', 1),
            '019b0000-0000-7000-8000-000000000001',
            false,
            [],
            'fake-1',
            null,
            0,
        ));
        $this->adapter($this->threePages());

        $this->runJob();

        $run = $this->runOf(self::FIRST_SLOT);
        $this->assertSame(['p2', 'p3'], $this->requested);
        $this->assertSame(2, $run->created_count);
        $this->assertTrue($run->metrics['discovery_finished']);
        $this->assertFalse($run->metrics['started_from_initial']);
        $this->assertFalse($run->metrics['discovery_complete']);

        $this->runJob(self::SECOND_SLOT);

        $this->assertTrue($this->runOf(self::SECOND_SLOT)->metrics['discovery_complete'], 'The next pass starts at page one.');
    }

    public function test_a_cursor_written_by_another_adapter_version_is_discarded(): void
    {
        $this->cursors()->save(DiscoveryState::at($this->sourceId(), new DiscoveryCursor('p2', 1), null, false, [], 'fake-0', null, 0));
        $this->adapter($this->threePages());

        $this->runJob();

        $this->assertSame([null, 'p2', 'p3'], $this->requested);
        $this->assertTrue($this->runOf(self::FIRST_SLOT)->metrics['discovery_complete']);
        $this->assertSame('fake-1', $this->cursors()->find($this->sourceId())->adapterVersion);
    }

    public function test_the_page_budget_leaves_the_cursor_for_the_next_run(): void
    {
        $this->adapter($this->threePages(), maxPages: 2);

        $this->runJob();

        $run = $this->runOf(self::FIRST_SLOT);
        $this->assertSame([null, 'p2'], $this->requested);
        $this->assertTrue($run->metrics['truncated']);
        $this->assertFalse($run->metrics['discovery_complete']);
        $this->assertSame('p3', $this->cursors()->find($this->sourceId())->position);
        $this->assertSame(IngestionRunStatus::Succeeded, $run->status);

        $this->runJob(self::SECOND_SLOT);

        $this->assertSame([null, 'p2', 'p3'], $this->requested);
        $second = $this->runOf(self::SECOND_SLOT);
        $this->assertSame(1, $second->created_count);
        $this->assertFalse($second->metrics['started_from_initial']);
        $this->assertFalse($second->metrics['discovery_complete'], 'A pass split over two runs is not a complete picture.');
    }

    public function test_a_detail_fetching_source_gets_sightings_and_the_seam_instead_of_fetches(): void
    {
        $this->keepSeenSets();
        $this->adapter($this->threePages());
        $this->runJob();
        $planner = new RecordingFetchTaskPlanner;
        $this->app->instance(DispatchesFetchTasks::class, $planner);

        $adapter = $this->adapter(
            fn (DiscoveryCursor $cursor): DiscoveryPage => new DiscoveryPage(
                [$this->reference('fake-001'), $this->reference('fake-002'), $this->reference('fake-009'), $this->reference('fake-010', inScope: false)],
                null,
            ),
            capabilities: $this->detailCapabilities(),
        );
        $this->runJob(self::SECOND_SLOT);

        $second = $this->runOf(self::SECOND_SLOT);
        $this->assertSame(0, $adapter->fetchCalls, 'Discovery of a detail source makes no detail request.');
        $this->assertSame(3, SourceListing::query()->count(), 'Untracked references are left for the fetch tasks.');
        $this->assertSame(2, $this->observationsOf('fake-001'));
        $this->assertSame(2, $this->observationsOf('fake-002'));
        $this->assertSame(0, $second->created_count);
        $this->assertSame(2, $second->unchanged_count, 'Two sightings of tracked listings.');
        $this->assertSame(4, $second->discovered_count);

        $this->assertSame(['plan', 'dispatch'], $planner->calls);
        $this->assertCount(1, $planner->planned);
        $page = $planner->planned[0];
        $this->assertSame($second->id, $page->runId);
        $this->assertSame($this->sourceId(), $page->sourceId);
        $this->assertSame(['fake-001', 'fake-002', 'fake-009'], array_map(fn (ListingReference $reference): string => $reference->externalId, $page->references));
        $this->assertEqualsCanonicalizing(['fake-001', 'fake-002'], array_keys($page->tracked), 'Tracked listings come keyed by external id, in no set order.');
        $this->assertSame([$second->id], $planner->dispatchedRuns);
        $this->assertCount(4, SeenListingRecord::query()->where('ingestion_run_id', $second->id)->get());
    }

    public function test_a_replayed_page_cannot_duplicate_rows(): void
    {
        $this->adapter($this->threePages());
        $this->runJob();
        SourceCursorRecord::query()->delete();
        IngestionRunRecord::query()->update(['status' => 'running', 'finished_at' => null]);

        $this->runJob();

        $this->assertSame(3, SourceListing::query()->count());
        $this->assertSame(3, ListingObservation::query()->count(), 'The same run records each listing once.');
        $this->assertSame(3, ListingSnapshot::query()->count());
        $this->assertSame(0, IngestionErrorRecord::query()->count());
        $this->assertSame(IngestionRunStatus::Succeeded, $this->runOf(self::FIRST_SLOT)->status);
    }

    public function test_the_fake_source_run_never_leaves_the_process(): void
    {
        Http::fake();
        $this->adapter($this->threePages());

        $this->runJob();
        $this->runJob(self::SECOND_SLOT);

        Http::assertNothingSent();
        $this->assertSame(0, (int) IngestionRunRecord::query()->sum('requests_count'));
    }

    public function test_a_retry_keeps_the_requests_of_earlier_attempts_in_the_count(): void
    {
        $this->adapter($this->threePages(function (?string $position): void {
            if ($position === 'p2' && count($this->requested) === 2) {
                throw new RetryableTransport('The source timed out.', 'fake_source', 'timeout');
            }
        }));
        $this->attempt(1);
        IngestionRunRecord::query()->update(['requests_count' => 4]);

        $this->attempt(2);

        $this->assertSame(4, $this->runOf(self::FIRST_SLOT)->requests_count, 'The counter of an earlier attempt is the starting point of the next.');
    }

    public function test_seen_set_is_cleared_when_discovery_is_blocked_after_committing_a_page(): void
    {
        $this->adapter($this->threePages(function (?string $position): void {
            if ($position === 'p2') {
                throw new AccessBlocked('Forbidden', 'fake_source', 'http_403');
            }
        }));

        $this->runJob();

        $run = $this->runOf(self::FIRST_SLOT);
        $this->assertSame(IngestionRunStatus::Blocked, $run->status);
        $this->assertSame(0, SeenListingRecord::query()->where('ingestion_run_id', $run->id)->count());
    }

    private function detailCapabilities(): SourceCapabilities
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
            maxFetchesPerRun: 10,
        );
    }
}
