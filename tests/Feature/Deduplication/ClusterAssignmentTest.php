<?php

namespace Tests\Feature\Deduplication;

use App\Modules\Deduplication\Application\AssignListingToCluster;
use App\Modules\Deduplication\Application\Contracts\ClusterDirectory;
use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Deduplication\Domain\ClusterChanged;
use App\Modules\Deduplication\Domain\ClusterChangeReason;
use App\Modules\Deduplication\Domain\ClusterStatus;
use App\Modules\Deduplication\Domain\DecisionType;
use App\Modules\Deduplication\Domain\DeduplicationVersions;
use App\Modules\Deduplication\Domain\ListingClustered;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterMemberRecord;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\RecordsListings;
use Tests\TestCase;

class ClusterAssignmentTest extends TestCase
{
    use RecordsListings, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->setUpListings();
    }

    private function listingId(string $externalId = 'offer-1'): string
    {
        $this->record($this->newRun(), ['externalId' => $externalId, 'canonicalUrl' => 'https://jobs.example.test/offers/'.$externalId]);

        return SourceListing::query()->where('external_id', $externalId)->firstOrFail()->id;
    }

    public function test_a_new_listing_becomes_the_first_member_of_a_cluster_of_its_own(): void
    {
        $listingId = $this->listingId();

        $assignment = app(AssignListingToCluster::class)($listingId);

        $this->assertNotNull($assignment);
        $this->assertTrue($assignment->created);

        $cluster = JobClusterRecord::query()->findOrFail($assignment->clusterId);
        $this->assertSame($listingId, $cluster->representative_listing_id);
        $this->assertSame(ClusterStatus::Active, $cluster->status);
        $this->assertSame('2026-12-11 12:00:00', $cluster->first_seen_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-11 12:00:00', $cluster->last_active_at->utc()->format('Y-m-d H:i:s'));

        $member = JobClusterMemberRecord::query()->where('source_listing_id', $listingId)->firstOrFail();
        $this->assertSame($cluster->id, $member->cluster_id);
        $this->assertSame(DecisionType::Exact, $member->decision_type);
        $this->assertSame(DeduplicationVersions::EXACT, $member->rule_version);
        $this->assertNull($member->similarity_score);
        $this->assertSame(['basis' => 'source_external_id'], $member->evidence);
        $this->assertNull($member->removed_at);
    }

    public function test_assigning_twice_changes_nothing(): void
    {
        $listingId = $this->listingId();
        $assign = app(AssignListingToCluster::class);

        $first = $assign($listingId);
        $second = $assign($listingId);

        $this->assertNotNull($first);
        $this->assertNotNull($second);
        $this->assertFalse($second->created);
        $this->assertSame($first->clusterId, $second->clusterId);
        $this->assertSame(1, JobClusterRecord::query()->count());
        $this->assertSame(1, JobClusterMemberRecord::query()->count());
    }

    public function test_every_listing_gets_its_own_cluster(): void
    {
        $assign = app(AssignListingToCluster::class);

        $a = $assign($this->listingId('offer-a'));
        $b = $assign($this->listingId('offer-b'));

        $this->assertNotNull($a);
        $this->assertNotNull($b);
        $this->assertNotSame($a->clusterId, $b->clusterId);
        $this->assertSame($a->clusterId, app(ClusterDirectory::class)->clusterIdOfListing(SourceListing::query()->where('external_id', 'offer-a')->firstOrFail()->id));
    }

    public function test_a_removed_listing_gets_a_closed_cluster(): void
    {
        $listingId = $this->listingId();
        SourceListing::query()->whereKey($listingId)->update(['lifecycle_status' => LifecycleStatus::Removed->value]);

        $assignment = app(AssignListingToCluster::class)($listingId);

        $this->assertNotNull($assignment);
        $this->assertSame(ClusterStatus::Closed, JobClusterRecord::query()->findOrFail($assignment->clusterId)->status);
    }

    public function test_a_listing_without_a_current_snapshot_is_not_assigned(): void
    {
        $listing = SourceListing::factory()->create();

        $this->assertNull(app(AssignListingToCluster::class)($listing->id));
        $this->assertSame(0, JobClusterRecord::query()->count());
    }

    public function test_events_are_dispatched_once_when_a_cluster_is_created(): void
    {
        $listingId = $this->listingId();
        Event::fake([ListingClustered::class, ClusterChanged::class]);

        $assign = app(AssignListingToCluster::class);
        $assignment = $assign($listingId);
        $assign($listingId);

        $this->assertNotNull($assignment);
        Event::assertDispatchedTimes(ListingClustered::class, 1);
        Event::assertDispatched(ListingClustered::class, fn (ListingClustered $event): bool => $event->listingId === $listingId
            && $event->clusterId === $assignment->clusterId
            && $event->previousClusterId === null);
        Event::assertDispatched(ClusterChanged::class, fn (ClusterChanged $event): bool => $event->reason === ClusterChangeReason::Created);
    }

    public function test_the_database_allows_one_current_membership_per_listing(): void
    {
        $listingId = $this->listingId();
        $assignment = app(AssignListingToCluster::class)($listingId);
        $this->assertNotNull($assignment);
        $other = JobClusterRecord::factory()->create(['representative_listing_id' => $listingId]);

        try {
            DB::transaction(static fn (): mixed => JobClusterMemberRecord::factory()->create(['cluster_id' => $other->id, 'source_listing_id' => $listingId]));
            $this->fail('A second current membership should be refused.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('job_cluster_members_one_current_per_listing_idx', $exception->getMessage());
        }

        JobClusterMemberRecord::query()->where('source_listing_id', $listingId)->update(['removed_at' => '2026-12-12 12:00:00+00']);
        JobClusterMemberRecord::factory()->create(['cluster_id' => $other->id, 'source_listing_id' => $listingId, 'added_at' => '2026-12-12 12:00:00+00']);

        $this->assertSame($other->id, app(ClusterRepository::class)->clusterIdOfListing($listingId));
        $this->assertSame(2, JobClusterMemberRecord::query()->where('source_listing_id', $listingId)->count());
    }

    public function test_an_unknown_listing_has_no_cluster(): void
    {
        $this->assertNull(app(ClusterDirectory::class)->clusterIdOfListing((string) Str::uuid()));
    }
}
