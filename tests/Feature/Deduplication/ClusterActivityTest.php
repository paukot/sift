<?php

namespace Tests\Feature\Deduplication;

use App\Modules\Deduplication\Application\AssignListingToCluster;
use App\Modules\Deduplication\Application\SyncClusterActivity;
use App\Modules\Deduplication\Domain\ClusterChanged;
use App\Modules\Deduplication\Domain\ClusterChangeReason;
use App\Modules\Deduplication\Domain\ClusterStatus;
use App\Modules\Deduplication\Domain\DecisionType;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterMemberRecord;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Listings\Application\Data\ObservedTechnology;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Infrastructure\Models\Employer;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Sources\Infrastructure\Models\Source;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Support\RecordsListings;
use Tests\TestCase;

class ClusterActivityTest extends TestCase
{
    use RecordsListings, RefreshDatabase;

    private Source $other;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->setUpListings();
        $this->other = Source::factory()->create();
    }

    /**
     * Two listings of two sources, both members of one cluster: `a` (the
     * cluster's own listing, from the first source) and `b` (from the second).
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     * @return array{string, string, string} cluster id, listing a, listing b
     */
    private function twoMemberCluster(array $a = [], array $b = []): array
    {
        $this->record($this->newRun(), ['externalId' => 'a', 'canonicalUrl' => 'https://jobs.example.test/a', ...$a]);
        $this->record($this->newRun($this->other), ['sourceId' => $this->other->id, 'externalId' => 'b', 'canonicalUrl' => 'https://jobs.example.test/b', ...$b]);

        return $this->cluster();
    }

    /**
     * @return array{string, string, string}
     */
    private function cluster(): array
    {
        $a = SourceListing::query()->where('external_id', 'a')->firstOrFail()->id;
        $b = SourceListing::query()->where('external_id', 'b')->firstOrFail()->id;

        $assignment = app(AssignListingToCluster::class)($a);
        $this->assertNotNull($assignment);

        JobClusterMemberRecord::factory()->create([
            'cluster_id' => $assignment->clusterId,
            'source_listing_id' => $b,
            'decision_type' => DecisionType::Manual,
        ]);

        return [$assignment->clusterId, $a, $b];
    }

    private function setLifecycle(string $listingId, LifecycleStatus $status, ?string $lastSeenAt = null): void
    {
        SourceListing::query()->whereKey($listingId)->update(array_filter([
            'lifecycle_status' => $status->value,
            'last_seen_at' => $lastSeenAt,
        ]));
    }

    public function test_a_cluster_in_step_with_its_members_changes_nothing(): void
    {
        [$clusterId] = $this->twoMemberCluster();
        Event::fake([ClusterChanged::class]);

        $first = app(SyncClusterActivity::class)($clusterId);
        $second = app(SyncClusterActivity::class)($clusterId);

        $this->assertSame([], $second);
        Event::assertDispatchedTimes(ClusterChanged::class, count($first));
    }

    public function test_the_cluster_stays_active_while_any_member_is_live(): void
    {
        [$clusterId, $a, $b] = $this->twoMemberCluster();
        $sync = app(SyncClusterActivity::class);

        $this->setLifecycle($a, LifecycleStatus::Removed);
        $sync($clusterId);
        $this->assertSame(ClusterStatus::Active, JobClusterRecord::query()->findOrFail($clusterId)->status);

        $this->setLifecycle($b, LifecycleStatus::Stale);
        $sync($clusterId);
        $this->assertSame(ClusterStatus::Active, JobClusterRecord::query()->findOrFail($clusterId)->status);

        $this->setLifecycle($b, LifecycleStatus::Removed);
        $changes = $sync($clusterId);
        $this->assertContains(ClusterChangeReason::Status, $changes);
        $this->assertSame(ClusterStatus::Closed, JobClusterRecord::query()->findOrFail($clusterId)->status);

        $this->setLifecycle($a, LifecycleStatus::Active);
        $sync($clusterId);
        $this->assertSame(ClusterStatus::Active, JobClusterRecord::query()->findOrFail($clusterId)->status);
    }

    public function test_the_last_active_time_is_the_latest_sighting_of_any_member(): void
    {
        [$clusterId, $a, $b] = $this->twoMemberCluster();
        $this->setLifecycle($a, LifecycleStatus::Removed, '2026-12-12 08:00:00+00');
        $this->setLifecycle($b, LifecycleStatus::Removed, '2026-12-13 09:30:00+00');

        app(SyncClusterActivity::class)($clusterId);

        $cluster = JobClusterRecord::query()->findOrFail($clusterId);
        $this->assertSame(ClusterStatus::Closed, $cluster->status);
        $this->assertSame('2026-12-13 09:30:00', $cluster->last_active_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_the_representative_moves_to_a_live_member_when_its_listing_is_removed(): void
    {
        [$clusterId, $a, $b] = $this->twoMemberCluster();
        $this->setLifecycle($a, LifecycleStatus::Removed);
        Event::fake([ClusterChanged::class]);

        $changes = app(SyncClusterActivity::class)($clusterId);

        $this->assertContains(ClusterChangeReason::Representative, $changes);
        $this->assertSame($b, JobClusterRecord::query()->findOrFail($clusterId)->representative_listing_id);
        Event::assertDispatched(ClusterChanged::class, fn (ClusterChanged $event): bool => $event->reason === ClusterChangeReason::Representative);
    }

    public function test_a_direct_employer_beats_an_agency_as_representative(): void
    {
        [$clusterId, $a, $b] = $this->twoMemberCluster();
        $agency = Employer::factory()->create(['is_agency' => true]);
        $direct = Employer::factory()->create(['is_agency' => false]);
        $this->attachEmployer($a, $agency);
        $this->attachEmployer($b, $direct);

        app(SyncClusterActivity::class)($clusterId);

        $this->assertSame($b, JobClusterRecord::query()->findOrFail($clusterId)->representative_listing_id);
    }

    public function test_more_complete_data_wins_when_nothing_else_differs(): void
    {
        $this->record($this->newRun(), ['externalId' => 'a', 'canonicalUrl' => 'https://jobs.example.test/a', 'technologies' => [], 'salaries' => [], 'languageCodes' => []]);
        $this->record($this->newRun($this->other), ['sourceId' => $this->other->id, 'externalId' => 'b', 'canonicalUrl' => 'https://jobs.example.test/b', 'technologies' => [new ObservedTechnology('php', 'PHP')]]);
        [$clusterId, , $b] = $this->cluster();

        app(SyncClusterActivity::class)($clusterId);

        $this->assertSame($b, JobClusterRecord::query()->findOrFail($clusterId)->representative_listing_id);
    }

    public function test_the_configured_source_priority_breaks_a_tie_between_sources(): void
    {
        [$clusterId, , $b] = $this->twoMemberCluster(['technologies' => []], ['technologies' => []]);
        config(['sift.deduplication.source_priority' => [$this->other->code => 1, $this->source->code => 5]]);

        app(SyncClusterActivity::class)($clusterId);

        $this->assertSame($b, JobClusterRecord::query()->findOrFail($clusterId)->representative_listing_id);
    }

    public function test_the_listing_id_breaks_the_last_tie_the_same_way_every_time(): void
    {
        [$clusterId, $a, $b] = $this->twoMemberCluster();
        $expected = min($a, $b);

        app(SyncClusterActivity::class)($clusterId);
        $first = JobClusterRecord::query()->findOrFail($clusterId)->representative_listing_id;
        app(SyncClusterActivity::class)($clusterId);

        $this->assertSame($expected, $first);
        $this->assertSame($expected, JobClusterRecord::query()->findOrFail($clusterId)->representative_listing_id);
    }

    public function test_an_unknown_cluster_is_ignored(): void
    {
        $this->assertSame([], app(SyncClusterActivity::class)('00000000-0000-7000-8000-000000000000'));
    }

    private function attachEmployer(string $listingId, Employer $employer): void
    {
        $snapshotId = SourceListing::query()->findOrFail($listingId)->current_snapshot_id;

        ListingSnapshot::query()->whereKey($snapshotId)->update(['employer_id' => $employer->id]);
    }
}
