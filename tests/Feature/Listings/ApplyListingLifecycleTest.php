<?php

namespace Tests\Feature\Listings;

use App\Modules\Listings\Application\ApplyListingLifecycle;
use App\Modules\Listings\Application\Data\LifecycleResult;
use App\Modules\Listings\Application\RecordListingObservation;
use App\Modules\Listings\Domain\DiscoveryCompleteness;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\LifecycleThresholds;
use App\Modules\Listings\Domain\ListingLifecycleChanged;
use App\Modules\Listings\Domain\ObservationKind;
use App\Modules\Listings\Domain\ObservationResult;
use App\Modules\Listings\Infrastructure\Models\ListingObservation;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Listings\Infrastructure\Models\SourceStatusEvent;
use App\Modules\Sources\Infrastructure\Models\Source;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Support\RecordsListings;
use Tests\TestCase;

class ApplyListingLifecycleTest extends TestCase
{
    use RecordsListings, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpListings();
        $this->seed(TaxonomySeeder::class);
    }

    private function track(string $externalId, ?Source $source = null): SourceListing
    {
        $source ??= $this->source;
        $this->app->make(RecordListingObservation::class)(
            $this->observed(['externalId' => $externalId, 'canonicalUrl' => 'https://jobs.example.test/offers/'.$externalId], $source),
            $this->context($this->newRun($source)),
        );

        return SourceListing::query()
            ->where('source_id', $source->id)
            ->where('external_id', $externalId)
            ->firstOrFail();
    }

    /**
     * @param  list<string>  $seen
     */
    private function apply(string $runId, array $seen, DiscoveryCompleteness $completeness = DiscoveryCompleteness::Complete, ?LifecycleThresholds $thresholds = null, ?Source $source = null): LifecycleResult
    {
        return $this->app->make(ApplyListingLifecycle::class)(($source ?? $this->source)->id, $runId, $seen, $completeness, $thresholds);
    }

    public function test_a_complete_run_counts_only_the_listings_it_did_not_see(): void
    {
        $seen = $this->track('seen');
        $missing = $this->track('missing');
        $run = $this->newRun();

        $result = $this->apply($run->id, ['seen']);

        $this->assertTrue($result->applied);
        $this->assertSame(1, $result->missing);
        $this->assertSame(0, $result->markedStale);
        $this->assertSame(0, $result->markedRemoved);

        $this->assertSame(0, $seen->refresh()->missing_run_count);
        $this->assertSame(1, $missing->refresh()->missing_run_count);
        $this->assertSame(LifecycleStatus::Active, $missing->lifecycle_status);

        $absent = ListingObservation::query()->where('ingestion_run_id', $run->id)->sole();
        $this->assertSame($missing->id, $absent->source_listing_id);
        $this->assertSame(ObservationResult::Absent, $absent->result);
        $this->assertSame(ObservationKind::Discovery, $absent->kind);
        $this->assertNull($absent->snapshot_id);
    }

    public function test_the_default_thresholds_make_a_listing_stale_after_two_and_removed_after_four_complete_runs(): void
    {
        $listing = $this->track('gone');
        $this->track('stays');

        $expected = [
            1 => [LifecycleStatus::Active, 1],
            2 => [LifecycleStatus::Stale, 2],
            3 => [LifecycleStatus::Stale, 3],
            4 => [LifecycleStatus::Removed, 4],
        ];

        foreach ($expected as $runNumber => [$status, $count]) {
            $this->clock->travelTo('2026-12-11 12:00:00 +'.$runNumber.' hours');
            $result = $this->apply($this->newRun()->id, ['stays']);

            $listing->refresh();
            $this->assertSame($status, $listing->lifecycle_status, "after run {$runNumber}");
            $this->assertSame($count, $listing->missing_run_count, "after run {$runNumber}");
            $this->assertSame($runNumber === 2 ? 1 : 0, $result->markedStale);
            $this->assertSame($runNumber === 4 ? 1 : 0, $result->markedRemoved);
        }

        $this->assertEquals($this->clock->now(), $listing->removed_at);

        $events = SourceStatusEvent::query()->where('source_listing_id', $listing->id)->orderBy('occurred_at')->get();
        $this->assertSame(
            [[null, 'active'], ['active', 'stale'], ['stale', 'removed']],
            $events->map(fn (SourceStatusEvent $event): array => [$event->from_status?->value, $event->to_status->value])->all(),
        );
        $this->assertSame(['discovered', 'missing_stale_threshold', 'missing_removed_threshold'], $events->pluck('reason_code')->all());
        $this->assertNotNull($events[1]->ingestion_run_id);
    }

    public function test_a_removed_listing_is_left_alone_by_further_complete_runs(): void
    {
        $listing = $this->track('gone');
        $this->track('stays');

        foreach (range(1, 6) as $number) {
            $this->apply($this->newRun()->id, ['stays']);
        }

        $listing->refresh();
        $this->assertSame(LifecycleStatus::Removed, $listing->lifecycle_status);
        $this->assertSame(4, $listing->missing_run_count);
        $this->assertSame(4, ListingObservation::query()->where('source_listing_id', $listing->id)->where('result', 'absent')->count());
    }

    public function test_custom_thresholds_are_respected(): void
    {
        $listing = $this->track('gone');
        $thresholds = new LifecycleThresholds(staleAfter: 1, removedAfter: 2);

        $this->apply($this->newRun()->id, [], thresholds: $thresholds);
        $this->assertSame(LifecycleStatus::Stale, $listing->refresh()->lifecycle_status);

        $this->apply($this->newRun()->id, [], thresholds: $thresholds);
        $this->assertSame(LifecycleStatus::Removed, $listing->refresh()->lifecycle_status);
    }

    public function test_an_incomplete_run_changes_nothing(): void
    {
        $listing = $this->track('quiet');
        $stale = $this->track('doubtful');
        $stale->update(['lifecycle_status' => LifecycleStatus::Stale, 'missing_run_count' => 3]);

        $before = [
            SourceListing::query()->orderBy('external_id')->get()->map->getAttributes()->all(),
            ListingObservation::query()->count(),
            SourceStatusEvent::query()->count(),
        ];

        // A failed, partial, truncated, blocked or cancelled run is passed as incomplete by its caller.
        foreach (range(1, 10) as $attempt) {
            $result = $this->apply($this->newRun()->id, [], DiscoveryCompleteness::Incomplete);

            $this->assertFalse($result->applied);
            $this->assertSame(0, $result->missing);
        }

        $this->assertSame($before, [
            SourceListing::query()->orderBy('external_id')->get()->map->getAttributes()->all(),
            ListingObservation::query()->count(),
            SourceStatusEvent::query()->count(),
        ]);
        $this->assertSame(0, $listing->refresh()->missing_run_count);
        $this->assertSame(LifecycleStatus::Active, $listing->lifecycle_status);
        $this->assertSame(3, $stale->refresh()->missing_run_count);
        $this->assertSame(LifecycleStatus::Stale, $stale->lifecycle_status);
    }

    public function test_an_incomplete_run_dispatches_no_events_and_does_not_reactivate_a_seen_listing(): void
    {
        Event::fake([ListingLifecycleChanged::class]);

        $removed = $this->track('back');
        $removed->update(['lifecycle_status' => LifecycleStatus::Removed, 'missing_run_count' => 4]);

        $this->apply($this->newRun()->id, ['back'], DiscoveryCompleteness::Incomplete);

        $this->assertSame(LifecycleStatus::Removed, $removed->refresh()->lifecycle_status);
        $this->assertSame(4, $removed->missing_run_count);
        Event::assertNotDispatched(ListingLifecycleChanged::class);
    }

    public function test_a_listing_seen_again_resets_its_counter_and_is_reactivated(): void
    {
        $stale = $this->track('stale-one');
        $removed = $this->track('removed-one');
        $stale->update(['lifecycle_status' => LifecycleStatus::Stale, 'missing_run_count' => 2]);
        $removed->update(['lifecycle_status' => LifecycleStatus::Removed, 'missing_run_count' => 4, 'removed_at' => '2026-12-11 12:30:00+00']);
        $run = $this->newRun();

        $result = $this->apply($run->id, ['stale-one', 'removed-one']);

        $this->assertSame(2, $result->reactivated);
        $this->assertSame(0, $result->missing);

        foreach ([$stale, $removed] as $listing) {
            $listing->refresh();
            $this->assertSame(LifecycleStatus::Active, $listing->lifecycle_status);
            $this->assertSame(0, $listing->missing_run_count);
            $this->assertNotNull($listing->reactivated_at);
        }

        $this->assertSame(2, SourceStatusEvent::query()->where('reason_code', 'observed_again')->count());
    }

    public function test_the_same_run_applied_twice_does_not_count_a_listing_twice(): void
    {
        $listing = $this->track('gone');
        $run = $this->newRun();

        $this->apply($run->id, []);
        $this->apply($run->id, []);

        $this->assertSame(1, $listing->refresh()->missing_run_count);
        $this->assertSame(1, ListingObservation::query()->where('ingestion_run_id', $run->id)->count());
    }

    public function test_only_the_given_source_is_touched(): void
    {
        $other = Source::factory()->create();
        $mine = $this->track('same-id');
        $theirs = $this->track('same-id', $other);

        $this->apply($this->newRun()->id, []);

        $this->assertSame(1, $mine->refresh()->missing_run_count);
        $this->assertSame(0, $theirs->refresh()->missing_run_count);
    }

    public function test_numeric_external_ids_in_the_seen_set_match_their_listings(): void
    {
        $listing = $this->track('12345');

        $result = $this->apply($this->newRun()->id, ['12345']);

        $this->assertSame(0, $result->missing);
        $this->assertSame(0, $listing->refresh()->missing_run_count);
    }

    public function test_the_seen_set_may_be_a_lazy_iterable(): void
    {
        $this->track('a');
        $this->track('b');

        $generator = (function () {
            yield 'a';
        })();

        $result = $this->app->make(ApplyListingLifecycle::class)($this->source->id, $this->newRun()->id, $generator, DiscoveryCompleteness::Complete);

        $this->assertSame(1, $result->missing);
    }

    public function test_lifecycle_events_are_dispatched_after_commit_for_each_transition(): void
    {
        Event::fake([ListingLifecycleChanged::class]);

        $this->track('gone');
        $thresholds = new LifecycleThresholds(staleAfter: 1, removedAfter: 2);

        $this->apply($this->newRun()->id, [], thresholds: $thresholds);
        $this->apply($this->newRun()->id, [], thresholds: $thresholds);

        Event::assertDispatchedTimes(ListingLifecycleChanged::class, 2);
        Event::assertDispatched(ListingLifecycleChanged::class, fn (ListingLifecycleChanged $event): bool => $event->from === LifecycleStatus::Stale && $event->to === LifecycleStatus::Removed && $event->reasonCode === 'missing_removed_threshold');
    }

    public function test_a_recorded_sighting_between_complete_runs_resets_the_counter(): void
    {
        $listing = $this->track('flaky');

        $this->apply($this->newRun()->id, []);
        $this->assertSame(1, $listing->refresh()->missing_run_count);

        $this->record($this->newRun(), ['externalId' => 'flaky', 'canonicalUrl' => 'https://jobs.example.test/offers/flaky']);
        $this->assertSame(0, $listing->refresh()->missing_run_count);

        $this->apply($this->newRun()->id, []);
        $this->assertSame(1, $listing->refresh()->missing_run_count);
        $this->assertSame(LifecycleStatus::Active, $listing->lifecycle_status);
    }
}
