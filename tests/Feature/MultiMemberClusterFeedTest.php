<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Deduplication\Application\AssignListingToCluster;
use App\Modules\Deduplication\Application\MergeClusters;
use App\Modules\Deduplication\Application\SplitListing;
use App\Modules\Deduplication\Application\SyncClusterActivity;
use App\Modules\Deduplication\Domain\MergeOrigin;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Infrastructure\Models\Employer;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SalaryRange;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Matching\Application\Data\FeedCriteria;
use App\Modules\Matching\Application\FeedQuery;
use App\Modules\Matching\Application\ProjectFeed;
use App\Modules\Matching\Infrastructure\Models\ClusterFeedItemRecord;
use App\Modules\Matching\Infrastructure\Models\MatchEvaluationRecord;
use App\Modules\Matching\Infrastructure\Models\RolePresetRecord;
use App\Modules\Matching\Infrastructure\Models\RolePresetVersionRecord;
use App\Modules\Sources\Infrastructure\Models\Source;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

final class MultiMemberClusterFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_merge_and_split_keep_one_row_per_vacancy_and_feed_rebuild_is_idempotent(): void
    {
        $owner = User::factory()->owner()->create(['email' => config('sift.owner.email')]);
        $sourceA = Source::factory()->create(['code' => 'just_join_it', 'name' => 'Just Join IT']);
        $sourceB = Source::factory()->create(['code' => 'no_fluff_jobs', 'name' => 'No Fluff Jobs']);
        $employer = Employer::factory()->create(['canonical_name' => 'Acme Direct', 'normalized_name' => 'acme direct', 'is_agency' => false]);

        $listingA = $this->createListingWithSnapshot($sourceA->id, $employer->id, 'Senior PHP Developer', 'a1', '2026-12-12 12:00:00+00');
        $listingB = $this->createListingWithSnapshot($sourceB->id, $employer->id, 'Senior PHP Developer', 'b1', '2026-12-11 12:00:00+00');
        $listingC = $this->createListingWithSnapshot($sourceA->id, $employer->id, 'Junior QA Engineer', 'c1', '2026-12-10 12:00:00+00');

        $assign = app(AssignListingToCluster::class);
        $clusterA = $assign($listingA->id)?->clusterId;
        $clusterB = $assign($listingB->id)?->clusterId;
        $clusterC = $assign($listingC->id)?->clusterId;
        $this->assertNotNull($clusterA);
        $this->assertNotNull($clusterB);
        $this->assertNotNull($clusterC);

        $preset = RolePresetRecord::factory()->create(['owner_user_id' => $owner->id, 'enabled' => true]);
        $version = RolePresetVersionRecord::factory()->create(['preset_id' => $preset->id, 'activated_at' => '2026-12-10 12:00:00+00']);
        $preset->update(['active_version_id' => $version->id]);

        MatchEvaluationRecord::factory()->create([
            'source_listing_id' => $listingA->id,
            'snapshot_id' => $listingA->current_snapshot_id,
            'cluster_id' => $clusterA,
            'preset_version_id' => $version->id,
            'eligible' => true,
            'score' => 84,
        ]);
        MatchEvaluationRecord::factory()->create([
            'source_listing_id' => $listingB->id,
            'snapshot_id' => $listingB->current_snapshot_id,
            'cluster_id' => $clusterB,
            'preset_version_id' => $version->id,
            'eligible' => true,
            'score' => 91,
        ]);
        MatchEvaluationRecord::factory()->create([
            'source_listing_id' => $listingC->id,
            'snapshot_id' => $listingC->current_snapshot_id,
            'cluster_id' => $clusterC,
            'preset_version_id' => $version->id,
            'eligible' => true,
            'score' => 78,
        ]);

        app(ProjectFeed::class)->rebuildAll();
        $this->assertSame(3, ClusterFeedItemRecord::query()->count());

        // Capture a keyset cursor pointing right after clusterB (score 91) before merging it away.
        $pageOne = app(FeedQuery::class)($owner->id, new FeedCriteria, null, 1);
        $this->assertCount(1, $pageOne->items);
        $staleCursor = $pageOne->nextCursor;
        $this->assertNotNull($staleCursor);

        // Merge clusterB into clusterA.
        app(MergeClusters::class)(
            survivorClusterId: $clusterA,
            absorbedClusterId: $clusterB,
            origin: MergeOrigin::SuggestedConfirmed,
            reason: 'Same role on both boards.',
            userId: $owner->id,
            score: 80,
        );

        // Feed now shows TWO rows total (merged A+B as one row with best score 91, plus C).
        $this->assertSame(2, ClusterFeedItemRecord::query()->count());
        $feedRow = ClusterFeedItemRecord::query()->where('cluster_id', $clusterA)->firstOrFail();
        $this->assertSame(91, $feedRow->score);
        $this->assertSame(2, $feedRow->source_count);
        $this->assertEqualsCanonicalizing(['just_join_it', 'no_fluff_jobs'], $feedRow->source_codes);

        // Stale cursor after merge returns a valid page without throwing.
        $afterStaleCursor = app(FeedQuery::class)($owner->id, new FeedCriteria, $staleCursor, 25);
        $this->assertCount(1, $afterStaleCursor->items);
        $this->assertSame($clusterC, $afterStaleCursor->items[0]->clusterId);

        // feed:rebuild reproduces the exact same two rows.
        $this->assertSame(0, Artisan::call('feed:rebuild'));
        $this->assertSame(2, ClusterFeedItemRecord::query()->count());

        // Cluster detail shows both member listings with source, links, status, dates, decision type, and score.
        $detailResponse = $this->actingAs($owner)->get(route('clusters.show', $clusterA));
        $detailResponse->assertOk();
        $props = $detailResponse->inertiaProps();
        $this->assertCount(2, $props['members']);
        $decisions = array_column($props['members'], 'decisionType');
        $scores = array_column($props['members'], 'similarityScore');
        $this->assertContains('exact', $decisions);
        $this->assertContains('suggested_confirmed', $decisions);
        $this->assertContains(80, $scores);

        // Feed index renders without error and displays the merged item once.
        $feedResponse = $this->actingAs($owner)->get(route('feed.index'));
        $feedResponse->assertOk();
        $feedProps = $feedResponse->inertiaProps();
        $this->assertCount(2, $feedProps['items']);
        $this->assertSame(2, $feedProps['items'][0]['sourceCount']);

        // Removing one member keeps the cluster active and visible with the remaining active source link.
        $listingA->update(['lifecycle_status' => LifecycleStatus::Removed]);
        app(SyncClusterActivity::class)($clusterA);
        $this->assertSame(1, ClusterFeedItemRecord::query()->where('cluster_id', $clusterA)->count());
        $afterClose = ClusterFeedItemRecord::query()->where('cluster_id', $clusterA)->firstOrFail();
        $this->assertSame(1, $afterClose->source_count);
        $this->assertSame(['no_fluff_jobs'], $afterClose->source_codes);

        // Split listingB back out: feed shows three rows again.
        app(SplitListing::class)($listingB->id, $owner->id, 'Actually separate.', $clusterA);
        $this->assertSame(3, ClusterFeedItemRecord::query()->count());
        $this->assertSame(0, Artisan::call('feed:rebuild'));
        $this->assertSame(3, ClusterFeedItemRecord::query()->count());
    }

    private function createListingWithSnapshot(
        string $sourceId,
        string $employerId,
        string $title,
        string $seed,
        string $publishedAt,
    ): SourceListing {
        $listing = SourceListing::factory()->create([
            'source_id' => $sourceId,
            'employer_id' => $employerId,
            'published_at' => $publishedAt,
        ]);

        $snapshot = ListingSnapshot::factory()->create([
            'source_listing_id' => $listing->id,
            'employer_id' => $employerId,
            'title' => $title,
            'normalized_title' => strtolower($title),
            'work_mode' => 'remote',
            'published_at' => $publishedAt,
            'content_hash' => hash('sha256', $seed),
        ]);

        SalaryRange::factory()->create([
            'snapshot_id' => $snapshot->id,
            'amount_min_minor' => 2_000_000,
            'amount_max_minor' => 2_500_000,
            'currency' => 'PLN',
            'period' => 'month',
            'tax_basis' => 'net_plus_vat',
            'contract_term_id' => null,
        ]);

        $listing->update(['current_snapshot_id' => $snapshot->id]);

        return $listing->fresh() ?? $listing;
    }
}
