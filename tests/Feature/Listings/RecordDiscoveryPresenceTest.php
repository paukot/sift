<?php

namespace Tests\Feature\Listings;

use App\Modules\Listings\Application\Data\ObservationContext;
use App\Modules\Listings\Application\FindTrackedListings;
use App\Modules\Listings\Application\RecordDiscoveryPresence;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ObservationKind;
use App\Modules\Listings\Domain\ObservationOutcome;
use App\Modules\Listings\Domain\ObservationResult;
use App\Modules\Listings\Infrastructure\Models\ListingObservation;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Listings\Infrastructure\Models\SourceStatusEvent;
use App\Modules\Sources\Infrastructure\Models\Source;
use Database\Seeders\TaxonomySeeder;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Support\RecordsListings;
use Tests\TestCase;

class RecordDiscoveryPresenceTest extends TestCase
{
    use RecordsListings, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpListings();
        $this->seed(TaxonomySeeder::class);
    }

    private function presence(): RecordDiscoveryPresence
    {
        return $this->app->make(RecordDiscoveryPresence::class);
    }

    public function test_a_tracked_listing_gets_a_discovery_observation_and_a_fresh_last_seen_without_a_snapshot(): void
    {
        $first = $this->record($this->newRun());
        $listing = SourceListing::query()->sole();
        $listing->update(['missing_run_count' => 1]);

        $this->clock->travelTo('2026-12-11 13:00:00');
        $run = $this->newRun();

        $recorded = $this->presence()($this->source->id, 'offer-1', $this->context($run));

        $this->assertNotNull($recorded);
        $this->assertSame(ObservationOutcome::Unchanged, $recorded->outcome);
        $this->assertFalse($recorded->snapshotCreated);
        $this->assertSame($first->snapshotId, $recorded->snapshotId);

        $listing->refresh();
        $this->assertEquals($this->clock->now(), $listing->last_seen_at);
        $this->assertEquals(new DateTimeImmutable('2026-12-11 12:00:00+00:00'), $listing->last_checked_at);
        $this->assertNull($listing->last_detail_fetched_at);
        $this->assertSame(0, $listing->missing_run_count);

        $observation = ListingObservation::query()->where('ingestion_run_id', $run->id)->sole();
        $this->assertSame(ObservationResult::Present, $observation->result);
        $this->assertSame(ObservationKind::Discovery, $observation->kind);
        $this->assertNull($observation->content_hash);
        $this->assertSame($first->snapshotId, $observation->snapshot_id);
        $this->assertSame(1, ListingSnapshot::query()->count());
    }

    public function test_a_replay_in_the_same_run_is_a_no_op(): void
    {
        $this->record($this->newRun());
        $run = $this->newRun();

        $first = $this->presence()($this->source->id, 'offer-1', $this->context($run));
        $replay = $this->presence()($this->source->id, 'offer-1', $this->context($run));

        $this->assertNotNull($first);
        $this->assertNotNull($replay);
        $this->assertTrue($replay->replayed);
        $this->assertSame($first->observationId, $replay->observationId);
        $this->assertSame(1, ListingObservation::query()->where('ingestion_run_id', $run->id)->count());
    }

    public function test_an_untracked_listing_records_nothing(): void
    {
        $this->assertNull($this->presence()($this->source->id, 'never-seen', $this->context($this->newRun())));

        $this->assertSame(0, SourceListing::query()->count());
        $this->assertSame(0, ListingObservation::query()->count());
    }

    public function test_a_stale_or_removed_listing_that_is_seen_is_reactivated_with_a_status_event(): void
    {
        $this->record($this->newRun());
        SourceListing::query()->update(['lifecycle_status' => LifecycleStatus::Removed, 'missing_run_count' => 4]);

        $this->clock->travelTo('2026-12-14 09:00:00');
        $recorded = $this->presence()($this->source->id, 'offer-1', $this->context($this->newRun()));

        $this->assertNotNull($recorded);
        $this->assertSame(ObservationOutcome::Reactivated, $recorded->outcome);
        $this->assertTrue($recorded->reactivated);

        $listing = SourceListing::query()->sole();
        $this->assertSame(LifecycleStatus::Active, $listing->lifecycle_status);
        $this->assertSame(0, $listing->missing_run_count);
        $this->assertEquals($this->clock->now(), $listing->reactivated_at);
        $this->assertSame('observed_again', SourceStatusEvent::query()->orderByDesc('occurred_at')->first()?->reason_code);
    }

    public function test_only_discovery_observations_are_accepted(): void
    {
        $this->record($this->newRun());

        $this->expectException(InvalidArgumentException::class);

        $this->presence()($this->source->id, 'offer-1', new ObservationContext($this->newRun()->id, ObservationKind::Detail, new DateTimeImmutable));
    }

    public function test_find_tracked_listings_reports_status_and_the_last_detail_fetch(): void
    {
        $this->record($this->newRun(), ['externalId' => 'detailed', 'canonicalUrl' => 'https://jobs.example.test/offers/detailed'], ObservationKind::Detail);
        $this->record($this->newRun(), ['externalId' => 'listed', 'canonicalUrl' => 'https://jobs.example.test/offers/listed']);
        SourceListing::query()->where('external_id', 'listed')->update(['lifecycle_status' => LifecycleStatus::Stale]);

        $tracked = $this->app->make(FindTrackedListings::class)($this->source->id, ['detailed', 'listed', 'unknown']);

        $this->assertSame(['detailed', 'listed'], collect($tracked)->keys()->sort()->values()->all());
        $this->assertEquals($this->clock->now(), $tracked['detailed']->lastDetailFetchedAt);
        $this->assertSame(LifecycleStatus::Active, $tracked['detailed']->status);
        $this->assertNull($tracked['listed']->lastDetailFetchedAt);
        $this->assertSame(LifecycleStatus::Stale, $tracked['listed']->status);
        $this->assertNotNull($tracked['listed']->currentSnapshotId);
        $this->assertSame($this->source->id, $tracked['listed']->sourceId);
    }

    public function test_find_tracked_listings_is_scoped_to_the_source_and_handles_empty_and_large_inputs(): void
    {
        $other = Source::factory()->create();
        SourceListing::factory()->create(['source_id' => $other->id, 'external_id' => 'x-1']);
        SourceListing::factory()->create(['source_id' => $this->source->id, 'external_id' => 'x-1']);
        $find = $this->app->make(FindTrackedListings::class);

        $this->assertSame([], $find($this->source->id, []));
        $this->assertSame([$this->source->id], array_map(fn ($tracked): string => $tracked->sourceId, array_values($find($this->source->id, ['x-1']))));

        $ids = array_map(fn (int $number): string => 'bulk-'.$number, range(1, 2500));
        $ids[] = 'x-1';
        $this->assertSame(['x-1'], array_keys($find($this->source->id, $ids)));
    }
}
