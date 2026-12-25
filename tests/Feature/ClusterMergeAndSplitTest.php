<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Deduplication\Application\AssignListingToCluster;
use App\Modules\Deduplication\Application\Contracts\ClusterDirectory;
use App\Modules\Deduplication\Application\Contracts\DedupCandidateRepository;
use App\Modules\Deduplication\Application\Contracts\DedupOverrideRepository;
use App\Modules\Deduplication\Application\DeduplicationRejected;
use App\Modules\Deduplication\Application\MergeClusters;
use App\Modules\Deduplication\Application\RecordPairOverride;
use App\Modules\Deduplication\Application\ScoreListingCandidates;
use App\Modules\Deduplication\Application\SplitListing;
use App\Modules\Deduplication\Application\SyncClusterActivity;
use App\Modules\Deduplication\Domain\CandidateDecision;
use App\Modules\Deduplication\Domain\ClusterChanged;
use App\Modules\Deduplication\Domain\ClusterStatus;
use App\Modules\Deduplication\Domain\DecisionType;
use App\Modules\Deduplication\Domain\DeduplicationVersions;
use App\Modules\Deduplication\Domain\ListingClustered;
use App\Modules\Deduplication\Domain\ListingPair;
use App\Modules\Deduplication\Domain\MergeOrigin;
use App\Modules\Deduplication\Domain\OverrideKind;
use App\Modules\Deduplication\Infrastructure\Models\DedupCandidateRecord;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterMemberRecord;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Infrastructure\Models\Employer;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SalaryRange;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Matching\Infrastructure\Models\MatchEvaluationRecord;
use App\Modules\Matching\Infrastructure\Models\RolePresetRecord;
use App\Modules\Matching\Infrastructure\Models\RolePresetVersionRecord;
use App\Modules\Sources\Infrastructure\Models\Source;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ClusterMergeAndSplitTest extends TestCase
{
    use RefreshDatabase;

    public function test_merge_then_split_round_trip_preserves_history_evaluations_and_prevents_remerge(): void
    {
        $user = User::factory()->create();
        $sourceA = Source::factory()->create(['code' => 'just_join_it']);
        $sourceB = Source::factory()->create(['code' => 'no_fluff_jobs']);
        $directEmployer = Employer::factory()->create([
            'canonical_name' => 'Acme Direct',
            'normalized_name' => 'acme direct',
            'is_agency' => false,
        ]);
        $agencyEmployer = Employer::factory()->create([
            'canonical_name' => 'Acme Agency',
            'normalized_name' => 'acme agency',
            'is_agency' => true,
        ]);

        // Listing A is agency; Listing B is direct employer (no description hash -> stays review until confirmed).
        $listingA = $this->createListingWithSnapshot($sourceA->id, $agencyEmployer->id, 'Senior PHP Developer', null, 'a1');
        $listingB = $this->createListingWithSnapshot($sourceB->id, $directEmployer->id, 'Senior PHP Developer', null, 'b1');

        /** @var AssignListingToCluster $assign */
        $assign = app(AssignListingToCluster::class);
        $clusterA = $assign($listingA->id)?->clusterId;
        $clusterB = $assign($listingB->id)?->clusterId;
        $this->assertNotNull($clusterA);
        $this->assertNotNull($clusterB);

        // Attach evaluations to each listing/cluster to verify FollowListingCluster moves them without deletion.
        $preset = RolePresetRecord::factory()->create(['owner_user_id' => $user->id]);
        $version = RolePresetVersionRecord::factory()->create(['preset_id' => $preset->id]);
        $evalA = MatchEvaluationRecord::factory()->create([
            'source_listing_id' => $listingA->id,
            'snapshot_id' => $listingA->current_snapshot_id,
            'cluster_id' => $clusterA,
            'preset_version_id' => $version->id,
            'eligible' => true,
            'score' => 88,
        ]);
        $evalB = MatchEvaluationRecord::factory()->create([
            'source_listing_id' => $listingB->id,
            'snapshot_id' => $listingB->current_snapshot_id,
            'cluster_id' => $clusterB,
            'preset_version_id' => $version->id,
            'eligible' => true,
            'score' => 92,
        ]);

        /** @var MergeClusters $merge */
        $merge = app(MergeClusters::class);
        $outcome = $merge(
            survivorClusterId: $clusterA,
            absorbedClusterId: $clusterB,
            origin: MergeOrigin::SuggestedConfirmed,
            reason: 'Confirmed identical PHP role across boards.',
            userId: $user->id,
            score: 80,
            evidence: ['ruleVersion' => 'similarity-1'],
        );

        $this->assertTrue($outcome->merged);
        $this->assertSame([$listingB->id], $outcome->movedListingIds);

        // Repeat merge is an idempotent no-op.
        $repeat = $merge($clusterA, $clusterB, MergeOrigin::SuggestedConfirmed, 'Repeat.', $user->id);
        $this->assertFalse($repeat->merged);

        $survivor = JobClusterRecord::query()->findOrFail($clusterA);
        $absorbed = JobClusterRecord::query()->findOrFail($clusterB);

        $this->assertSame(ClusterStatus::Active, $survivor->status);
        $this->assertSame($listingB->id, $survivor->representative_listing_id);
        $this->assertSame(ClusterStatus::Closed, $absorbed->status);
        $this->assertSame($clusterA, $absorbed->merged_into_cluster_id);
        $this->assertNotNull($absorbed->merged_at);

        // Membership history preserved: B has 1 removed row on clusterB and 1 current row on clusterA.
        $this->assertSame(1, JobClusterMemberRecord::query()->where('source_listing_id', $listingB->id)->whereNotNull('removed_at')->count());
        $currentB = JobClusterMemberRecord::query()->where('source_listing_id', $listingB->id)->whereNull('removed_at')->firstOrFail();
        $this->assertSame($clusterA, $currentB->cluster_id);
        $this->assertSame(DecisionType::SuggestedConfirmed, $currentB->decision_type);

        // Lineage contains both clusters.
        $lineage = app(ClusterDirectory::class)->lineageClusterIds($clusterA);
        $this->assertEqualsCanonicalizing([$clusterA, $clusterB], $lineage);

        // Evaluations followed listing B to clusterA and nothing was deleted.
        $this->assertSame($clusterA, $evalA->fresh()?->cluster_id);
        $this->assertSame($clusterA, $evalB->fresh()?->cluster_id);
        $this->assertSame(2, SourceListing::query()->count());
        $this->assertSame(2, ListingSnapshot::query()->count());
        $this->assertSame(2, MatchEvaluationRecord::query()->count());

        // Cluster stays active while at least one member is live.
        $listingA->update(['lifecycle_status' => LifecycleStatus::Removed]);
        app(SyncClusterActivity::class)($clusterA);
        $this->assertSame(ClusterStatus::Active, $survivor->fresh()?->status);

        // Now split listing B back out.
        /** @var SplitListing $split */
        $split = app(SplitListing::class);
        $splitOutcome = $split($listingB->id, $user->id, 'Actually separate vacancy.', $clusterA);
        $this->assertTrue($splitOutcome->split);
        $this->assertSame($clusterA, $splitOutcome->originalClusterId);
        $this->assertNotSame($clusterA, $splitOutcome->newClusterId);

        // Repeating the split request is an idempotent no-op.
        $repeatSplit = $split($listingB->id, $user->id, 'Repeat split.', $clusterA);
        $this->assertFalse($repeatSplit->split);
        $this->assertSame($splitOutcome->newClusterId, $repeatSplit->newClusterId);

        // Evaluation for B moved to the new cluster; clusterA now has only removed listing A -> closed.
        $this->assertSame($splitOutcome->newClusterId, $evalB->refresh()->cluster_id);
        $this->assertSame(ClusterStatus::Closed, $survivor->refresh()->status);
        $this->assertSame(ClusterStatus::Active, JobClusterRecord::query()->findOrFail($splitOutcome->newClusterId)->status);

        // DIFFERENT override was recorded so automation will never re-merge them.
        $override = app(DedupOverrideRepository::class)->activeForPair(ListingPair::of($listingA->id, $listingB->id));
        $this->assertNotNull($override);
        $this->assertSame(OverrideKind::Different, $override->kind);
    }

    public function test_automatic_merge_runs_via_scoring_pipeline_when_threshold_and_gate_pass(): void
    {
        $sourceA = Source::factory()->create(['code' => 'just_join_it']);
        $sourceB = Source::factory()->create(['code' => 'the_protocol']);
        $employer = Employer::factory()->create([
            'canonical_name' => 'Acme Direct',
            'normalized_name' => 'acme direct',
            'is_agency' => false,
        ]);

        $a = $this->createListingWithSnapshot($sourceA->id, $employer->id, 'Senior PHP Developer', 'shared-fp', 'auto-a');
        $b = $this->createListingWithSnapshot($sourceB->id, $employer->id, 'Senior PHP Developer', 'shared-fp', 'auto-b');

        $assign = app(AssignListingToCluster::class);
        $clusterA = $assign($a->id)?->clusterId;
        $clusterB = $assign($b->id)?->clusterId;
        $this->assertNotNull($clusterA);
        $this->assertNotNull($clusterB);

        $directory = app(ClusterDirectory::class);
        $this->assertSame($directory->clusterIdOfListing($a->id), $directory->clusterIdOfListing($b->id));
        $this->assertSame(0, app(ScoreListingCandidates::class)->forListing($a->id)->autoMerged);
    }

    public function test_a_strong_identity_pair_merges_on_clustering_and_never_rejoins_after_a_split(): void
    {
        $user = User::factory()->create();
        $employer = Employer::factory()->create(['is_agency' => false]);
        [$boardA, $boardB, $boardC] = array_map(
            static fn (string $code): string => Source::factory()->create(['code' => $code])->id,
            ['just_join_it', 'no_fluff_jobs', 'the_protocol'],
        );
        $assign = app(AssignListingToCluster::class);
        $directory = app(ClusterDirectory::class);

        $a = $this->createListingWithSnapshot($boardA, $employer->id, 'PHP Developer', null, 'si-a');
        $assign($a->id);
        $b = $this->createListingWithSnapshot($boardB, $employer->id, 'PHP Developer', null, 'si-b');
        $assign($b->id);

        $clusterId = $directory->clusterIdOfListing($a->id);
        $this->assertNotNull($clusterId);
        $this->assertSame($clusterId, $directory->clusterIdOfListing($b->id));
        $membership = JobClusterMemberRecord::query()->whereNull('removed_at')->where('decision_type', DecisionType::Automatic)->sole();
        $this->assertSame(DeduplicationVersions::SIMILARITY, $membership->rule_version);
        $this->assertSame('strong_identity', $membership->evidence['matchKind'] ?? null);

        app(SplitListing::class)($b->id, $user->id, 'Two teams, two openings.');
        app(ScoreListingCandidates::class)->forListing($a->id);
        app(ScoreListingCandidates::class)->forListing($b->id);
        $this->assertNotSame($directory->clusterIdOfListing($a->id), $directory->clusterIdOfListing($b->id));

        // A third board's copy matches both halves, and still must not join them back together.
        $c = $this->createListingWithSnapshot($boardC, $employer->id, 'PHP Developer', null, 'si-c');
        $assign($c->id);
        $this->assertSame(0, Artisan::call('dedup:scan'));

        $this->assertNotSame($directory->clusterIdOfListing($a->id), $directory->clusterIdOfListing($b->id));
        $this->assertContains($directory->clusterIdOfListing($c->id), [$directory->clusterIdOfListing($a->id), $directory->clusterIdOfListing($b->id)]);
    }

    public function test_the_review_queue_shows_each_waiting_pair_once_and_drops_pairs_already_merged(): void
    {
        $employer = Employer::factory()->create(['is_agency' => true]);
        $boardA = Source::factory()->create(['code' => 'just_join_it'])->id;
        $boardB = Source::factory()->create(['code' => 'no_fluff_jobs'])->id;
        $a = $this->createListingWithSnapshot($boardA, $employer->id, 'PHP Developer', null, 'q-a');
        $b = $this->createListingWithSnapshot($boardB, $employer->id, 'PHP Developer', null, 'q-b');
        $assign = app(AssignListingToCluster::class);
        $clusterA = $assign($a->id)?->clusterId;
        $clusterB = $assign($b->id)?->clusterId;
        $this->assertNotNull($clusterA);
        $this->assertNotNull($clusterB);
        $pair = ListingPair::of($a->id, $b->id);
        $older = DedupCandidateRecord::query()->sole();
        DedupCandidateRecord::factory()->forPair($pair->leftListingId, $pair->rightListingId)->create([
            'id' => (string) Str::uuid7(),
            'rule_version' => 'similarity-next',
            'proposed_decision' => CandidateDecision::Review,
        ]);
        $queue = app(DedupCandidateRepository::class);

        $page = $queue->openReviewPage();

        $this->assertSame([1, 1], [$page->openCount, $queue->counts()['open_review']]);
        $this->assertNotSame($older->id, $page->items[0]->id);

        app(MergeClusters::class)($clusterA, $clusterB, MergeOrigin::Automatic, 'Merged elsewhere.');

        $this->assertSame(0, $queue->openReviewPage()->openCount);
    }

    public function test_rejections_and_after_commit_dispatch(): void
    {
        $user = User::factory()->create();
        $sourceA = Source::factory()->create(['code' => 'just_join_it']);
        $sourceB = Source::factory()->create(['code' => 'no_fluff_jobs']);
        $employer = Employer::factory()->create(['is_agency' => false]);

        $a = $this->createListingWithSnapshot($sourceA->id, $employer->id, 'PHP Dev', null, 'rej-a');
        $b = $this->createListingWithSnapshot($sourceB->id, $employer->id, 'PHP Developer', null, 'rej-b');

        $assign = app(AssignListingToCluster::class);
        $clusterA = $assign($a->id)?->clusterId;
        $clusterB = $assign($b->id)?->clusterId;
        $this->assertNotNull($clusterA);
        $this->assertNotNull($clusterB);

        $merge = app(MergeClusters::class);
        $split = app(SplitListing::class);

        // Cannot split sole member.
        try {
            $split($a->id, $user->id, 'Invalid split.');
            $this->fail('Expected DeduplicationRejected for splitting sole member.');
        } catch (DeduplicationRejected) {
            $this->addToAssertionCount(1);
        }

        // Cannot self-merge.
        try {
            $merge($clusterA, $clusterA, MergeOrigin::Manual, 'Self merge.', $user->id);
            $this->fail('Expected DeduplicationRejected for self merge.');
        } catch (DeduplicationRejected) {
            $this->addToAssertionCount(1);
        }

        // Stale candidate rejected when expected pair does not belong to the two clusters.
        $other = $this->createListingWithSnapshot($sourceB->id, $employer->id, 'Other', null, 'rej-other');
        $assign($other->id);

        $candidate = DedupCandidateRecord::factory()->forPair($a->id, $other->id)->create([
            'proposed_decision' => CandidateDecision::Review,
        ]);

        try {
            $merge(
                survivorClusterId: $clusterA,
                absorbedClusterId: $clusterB,
                origin: MergeOrigin::SuggestedConfirmed,
                reason: 'Stale test.',
                userId: $user->id,
                candidateId: $candidate->id,
                expectedPair: ListingPair::of($a->id, $other->id),
            );
            $this->fail('Expected DeduplicationRejected for stale candidate.');
        } catch (DeduplicationRejected) {
            $this->addToAssertionCount(1);
        }

        // RecordPairOverride marks open candidates and saves prior evidence.
        app(RecordPairOverride::class)(
            pair: ListingPair::of($a->id, $other->id),
            kind: OverrideKind::Different,
            userId: $user->id,
            reason: 'Confirmed distinct roles.',
            priorEvidence: ['score' => 80],
            candidateId: $candidate->id,
        );

        $this->assertSame('different', $candidate->fresh()?->user_decision?->value);

        // Events are only dispatched after commit (rolled back transaction dispatches nothing).
        Event::fake([ListingClustered::class, ClusterChanged::class]);
        try {
            DB::transaction(function () use ($merge, $clusterA, $clusterB, $user): void {
                $merge($clusterA, $clusterB, MergeOrigin::Manual, 'Will roll back.', $user->id);
                throw new \RuntimeException('Force rollback');
            });
        } catch (\RuntimeException) {
            // expected
        }

        Event::assertNotDispatched(ListingClustered::class);
        Event::assertNotDispatched(ClusterChanged::class);
    }

    private function createListingWithSnapshot(
        string $sourceId,
        string $employerId,
        string $title,
        ?string $descriptionHash,
        string $contentSeed,
    ): SourceListing {
        $listing = SourceListing::factory()->create([
            'source_id' => $sourceId,
            'employer_id' => $employerId,
            'published_at' => '2026-12-11 12:00:00+00',
        ]);

        $snapshot = ListingSnapshot::factory()->create([
            'source_listing_id' => $listing->id,
            'employer_id' => $employerId,
            'title' => $title,
            'normalized_title' => strtolower($title),
            'work_mode' => 'remote',
            'description_hash' => $descriptionHash,
            'published_at' => '2026-12-11 12:00:00+00',
            'content_hash' => hash('sha256', $contentSeed),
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
