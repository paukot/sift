<?php

namespace Tests\Feature\Deduplication;

use App\Modules\Deduplication\Application\Listeners\KeepClustersInStep;
use App\Modules\Deduplication\Domain\ClusterStatus;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterMemberRecord;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ListingLifecycleChanged;
use App\Modules\Listings\Domain\ListingSnapshotChanged;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Support\RecordsListings;
use Tests\Support\RunsArtisanCommands;
use Tests\TestCase;

/**
 * The real path with the synchronous test queue: recording a listing gives it a
 * cluster through the queued listener, and later changes keep the cluster in
 * step. The backfill tests fake the queue so listings start unclustered.
 */
class ClusterPipelineTest extends TestCase
{
    use RecordsListings, RefreshDatabase, RunsArtisanCommands;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->setUpListings();
    }

    public function test_recording_a_listing_gives_it_a_cluster(): void
    {
        $this->record($this->newRun());

        $listing = SourceListing::query()->firstOrFail();
        $member = JobClusterMemberRecord::query()->firstOrFail();

        $this->assertSame($listing->id, $member->source_listing_id);
        $this->assertSame($listing->id, JobClusterRecord::query()->findOrFail($member->cluster_id)->representative_listing_id);
    }

    public function test_observing_the_listing_again_or_with_new_content_keeps_one_cluster(): void
    {
        $this->record($this->newRun());
        $clusterId = JobClusterMemberRecord::query()->firstOrFail()->cluster_id;

        $this->record($this->newRun());
        $this->record($this->newRun(), ['title' => 'Senior PHP Engineer', 'normalizedTitle' => 'senior php engineer']);

        $this->assertSame(2, ListingSnapshot::query()->count());
        $this->assertSame(1, JobClusterRecord::query()->count());
        $this->assertSame(1, JobClusterMemberRecord::query()->count());
        $this->assertSame($clusterId, JobClusterMemberRecord::query()->firstOrFail()->cluster_id);
    }

    public function test_a_lifecycle_change_closes_and_reopens_the_cluster(): void
    {
        $this->record($this->newRun());
        $listing = SourceListing::query()->firstOrFail();

        $listing->forceFill(['lifecycle_status' => LifecycleStatus::Removed])->save();
        Event::dispatch(new ListingLifecycleChanged($listing->id, $listing->source_id, LifecycleStatus::Active, LifecycleStatus::Removed, 'missing_removed_threshold', null));
        $this->assertSame(ClusterStatus::Closed, JobClusterRecord::query()->firstOrFail()->status);

        $listing->forceFill(['lifecycle_status' => LifecycleStatus::Active])->save();
        Event::dispatch(new ListingLifecycleChanged($listing->id, $listing->source_id, LifecycleStatus::Removed, LifecycleStatus::Active, 'observed_again', null));
        $this->assertSame(ClusterStatus::Active, JobClusterRecord::query()->firstOrFail()->status);
    }

    public function test_a_listing_that_missed_its_first_event_is_assigned_on_the_next_one(): void
    {
        Queue::fake();
        $this->record($this->newRun());
        $listing = SourceListing::query()->firstOrFail();
        $this->assertSame(0, JobClusterRecord::query()->count());

        app(KeepClustersInStep::class)->handle(new ListingSnapshotChanged($listing->id, $listing->source_id, 'old', (string) $listing->current_snapshot_id, 2, 'run', 'hash', 'content-1', 'core-1', 'facets-1', true));

        $this->assertSame(1, JobClusterRecord::query()->count());
        $this->assertSame($listing->id, JobClusterMemberRecord::query()->firstOrFail()->source_listing_id);
    }

    public function test_backfill_gives_every_unclustered_listing_a_cluster_and_is_repeatable(): void
    {
        Queue::fake();
        $this->record($this->newRun(), ['externalId' => 'a', 'canonicalUrl' => 'https://jobs.example.test/a']);
        $this->record($this->newRun(), ['externalId' => 'b', 'canonicalUrl' => 'https://jobs.example.test/b']);
        SourceListing::factory()->create();
        $this->assertSame(0, JobClusterRecord::query()->count());

        $this->command('clusters:backfill')
            ->expectsOutputToContain('Assigned 2 listing(s) to new clusters; skipped 1 without a current snapshot.')
            ->assertSuccessful();

        $this->assertSame(2, JobClusterRecord::query()->count());
        $this->assertSame(2, JobClusterMemberRecord::query()->whereNull('removed_at')->count());

        $this->command('clusters:backfill')
            ->expectsOutputToContain('Assigned 0 listing(s) to new clusters; skipped 1 without a current snapshot.')
            ->assertSuccessful();

        $this->assertSame(2, JobClusterRecord::query()->count());
    }
}
