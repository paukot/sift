<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Deduplication\Application\AssignListingToCluster;
use App\Modules\Deduplication\Application\DeduplicationRejected;
use App\Modules\Deduplication\Application\MergeClusters;
use App\Modules\Deduplication\Application\ScoreListingCandidates;
use App\Modules\Deduplication\Application\SplitListing;
use App\Modules\Deduplication\Domain\MergeOrigin;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Listings\Infrastructure\Models\Employer;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SalaryRange;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Matching\Infrastructure\Models\ClusterFeedItemRecord;
use App\Modules\Matching\Infrastructure\Models\MatchEvaluationRecord;
use App\Modules\Matching\Infrastructure\Models\RolePresetRecord;
use App\Modules\Matching\Infrastructure\Models\RolePresetVersionRecord;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Modules\Workflow\Application\AddJobNote;
use App\Modules\Workflow\Application\ExportPersonalWorkflow;
use App\Modules\Workflow\Application\ScheduleFollowUp;
use App\Modules\Workflow\Application\TagJob;
use App\Modules\Workflow\Application\TransitionJobState;
use App\Modules\Workflow\Application\ViewJobWorkflow;
use App\Modules\Workflow\Domain\ChangeOrigin;
use App\Modules\Workflow\Domain\JobStatus;
use App\Modules\Workflow\Infrastructure\Models\UserJobStateEventRecord;
use App\Modules\Workflow\Infrastructure\Models\UserJobStateRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class WorkflowMergeReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_absorbed_has_state_moves_onto_survivor_and_preserves_timeline_via_lineage(): void
    {
        $user = User::factory()->create();
        [$clusterA, $clusterB] = $this->createTwoClusters();

        app(TransitionJobState::class)($user->id, $clusterB, JobStatus::Saved->value, 'Saved from NoFluff');
        app(AddJobNote::class)($user->id, $clusterB, 'Strong stack');
        app(TagJob::class)($user->id, $clusterB, 'laravel');
        app(ScheduleFollowUp::class)($user->id, $clusterB, '2026-12-20', 'Send message');

        app(MergeClusters::class)($clusterA, $clusterB, MergeOrigin::Manual, 'Same vacancy', $user->id);

        $view = app(ViewJobWorkflow::class)($user->id, $clusterA);
        $this->assertNotNull($view->state);
        $this->assertSame(JobStatus::Saved, $view->state->status);
        $this->assertSame('2026-12-20', $view->state->followUpOn?->format('Y-m-d'));
        $this->assertSame('Send message', $view->state->nextAction);
        $this->assertCount(1, $view->notes);
        $this->assertSame('Strong stack', $view->notes[0]->body);
        $this->assertCount(1, $view->tags);
        $this->assertSame('laravel', $view->tags[0]->name);

        // Both original event (on clusterB) and merge event (on clusterA) appear in lineage timeline.
        $this->assertCount(2, $view->history);
        $origins = array_map(static fn ($e): ChangeOrigin => $e->origin, $view->history);
        $this->assertContains(ChangeOrigin::Manual, $origins);
        $this->assertContains(ChangeOrigin::Merge, $origins);
        $this->assertSame(1, UserJobStateEventRecord::query()->where('cluster_id', $clusterB)->count());
    }

    public function test_an_application_on_the_absorbed_vacancy_outranks_a_survivor_not_applied_to(): void
    {
        $user = User::factory()->create();
        [$clusterA, $clusterB] = $this->createTwoClusters();
        app(TransitionJobState::class)($user->id, $clusterB, JobStatus::Applied->value, null);
        app(TransitionJobState::class)($user->id, $clusterA, JobStatus::Seen->value, null);

        app(MergeClusters::class)($clusterA, $clusterB, MergeOrigin::Automatic, 'Same vacancy', null, 95);

        $state = app(ViewJobWorkflow::class)($user->id, $clusterA)->state;
        $this->assertSame(JobStatus::Applied, $state?->status);
        $this->assertNotNull($state->appliedAt);
    }

    public function test_both_have_state_unions_notes_tags_earliest_follow_up_and_preserves_dismissed_rule(): void
    {
        $user = User::factory()->create();
        [$clusterA, $clusterB, $listingA, $listingB] = $this->createTwoClustersWithListings();

        app(TransitionJobState::class)($user->id, $clusterA, JobStatus::Saved->value, 'Saved A');
        app(AddJobNote::class)($user->id, $clusterA, 'Note A');
        app(TagJob::class)($user->id, $clusterA, 'backend');
        app(TagJob::class)($user->id, $clusterA, 'remote');
        app(ScheduleFollowUp::class)($user->id, $clusterA, '2026-12-25', 'Ping recruiter A');

        app(TransitionJobState::class)($user->id, $clusterB, JobStatus::Dismissed->value, 'Dismissed B');
        app(AddJobNote::class)($user->id, $clusterB, 'Note B');
        app(TagJob::class)($user->id, $clusterB, 'Remote'); // case-insensitive duplicate
        app(TagJob::class)($user->id, $clusterB, 'php');
        app(ScheduleFollowUp::class)($user->id, $clusterB, '2026-12-18', 'Ping recruiter B');

        // Seed an active preset + evaluation + feed item for survivor so mirror status is verified.
        $preset = RolePresetRecord::factory()->create(['owner_user_id' => $user->id, 'enabled' => true]);
        $version = RolePresetVersionRecord::factory()->create(['preset_id' => $preset->id, 'activated_at' => '2026-12-10 12:00:00+00']);
        $preset->update(['active_version_id' => $version->id]);
        $eval = MatchEvaluationRecord::factory()->create([
            'source_listing_id' => $listingA->id,
            'snapshot_id' => $listingA->current_snapshot_id,
            'cluster_id' => $clusterA,
            'preset_version_id' => $version->id,
            'eligible' => true,
            'score' => 88,
        ]);
        ClusterFeedItemRecord::factory()->create([
            'user_id' => $user->id,
            'cluster_id' => $clusterA,
            'representative_listing_id' => $listingA->id,
            'representative_snapshot_id' => $listingA->current_snapshot_id,
            'best_evaluation_id' => $eval->id,
            'preset_id' => $preset->id,
            'preset_version_id' => $version->id,
            'workflow_status' => 'new',
        ]);

        // Merging dismissed B into saved A keeps A's saved status and records a visible merge event explaining B was dismissed.
        app(MergeClusters::class)($clusterA, $clusterB, MergeOrigin::SuggestedConfirmed, 'Merged A+B', $user->id);

        $view = app(ViewJobWorkflow::class)($user->id, $clusterA);
        $this->assertNotNull($view->state);
        $this->assertSame(JobStatus::Saved, $view->state->status);
        $this->assertSame('2026-12-18', $view->state->followUpOn?->format('Y-m-d'));
        $this->assertSame('Ping recruiter B', $view->state->nextAction);
        $this->assertCount(2, $view->notes);
        $this->assertCount(3, $view->tags);
        $this->assertSame('saved', ClusterFeedItemRecord::query()->where('cluster_id', $clusterA)->value('workflow_status'));

        $mergeEvents = array_values(array_filter(
            $view->history,
            static fn ($e): bool => $e->origin === ChangeOrigin::Merge,
        ));
        $this->assertCount(1, $mergeEvents);
        $this->assertSame(JobStatus::Dismissed, $mergeEvents[0]->from);
        $this->assertSame(JobStatus::Saved, $mergeEvents[0]->to);
        $this->assertStringContainsString('dismissed', (string) $mergeEvents[0]->reason);

        // Export stays coherent with states, notes, unioned tags, and all events.
        $export = app(ExportPersonalWorkflow::class)($user->id);
        $this->assertSame(2, $export['formatVersion']);
        $this->assertCount(1, $export['states']);
        $this->assertCount(2, $export['notes']);
        $this->assertCount(3, $export['tags']);
        $this->assertCount(3, $export['events']);

        // Split keeps workflow on the original cluster and split-off cluster starts as new.
        $split = app(SplitListing::class)($listingB->id, $user->id, 'Actually distinct', $clusterA);
        $this->assertSame(JobStatus::Saved, app(ViewJobWorkflow::class)($user->id, $clusterA)->state?->status);
        $this->assertNull(app(ViewJobWorkflow::class)($user->id, $split->newClusterId)->state);
    }

    public function test_dismissed_survivor_never_resurrects_on_auto_merge(): void
    {
        $user = User::factory()->create();
        $sourceA = Source::factory()->create(['code' => 'just_join_it']);
        $sourceB = Source::factory()->create(['code' => 'the_protocol']);
        $employer = Employer::factory()->create(['canonical_name' => 'Acme', 'normalized_name' => 'acme', 'is_agency' => false]);

        $listingA = $this->createListingWithSnapshot($sourceA->id, $employer->id, 'Senior PHP Developer', null, 'd-a');
        $clusterA = app(AssignListingToCluster::class)($listingA->id)?->clusterId;
        $this->assertNotNull($clusterA);
        app(TransitionJobState::class)($user->id, $clusterA, JobStatus::Saved->value, 'Saved earlier');

        $this->travel(5)->minutes();

        $listingB = $this->createListingWithSnapshot($sourceB->id, $employer->id, 'Senior PHP Engineer', null, 'd-b');
        $clusterB = app(AssignListingToCluster::class)($listingB->id)?->clusterId;
        $this->assertNotNull($clusterB);
        app(TransitionJobState::class)($user->id, $clusterB, JobStatus::Dismissed->value, 'Dismissed more recently');

        // Give an identical title and fingerprint so automatic merge fires.
        ListingSnapshot::query()->whereKey($listingA->current_snapshot_id)->update(['description_hash' => 'fp-same']);
        ListingSnapshot::query()->whereKey($listingB->current_snapshot_id)->update([
            'title' => 'Senior PHP Developer',
            'normalized_title' => 'senior php developer',
            'description_hash' => 'fp-same',
        ]);

        app(ScoreListingCandidates::class)->forListing($listingB->id);

        // clusterB had the more recent admin event (Dismissed), so clusterB survives and stays Dismissed!
        $this->assertSame($clusterB, JobClusterRecord::query()->findOrFail($clusterA)->merged_into_cluster_id);
        $this->assertSame(JobStatus::Dismissed, app(ViewJobWorkflow::class)($user->id, $clusterB)->state?->status);
    }

    public function test_tag_cap_breach_rejects_merge_atomically(): void
    {
        $user = User::factory()->create();
        [$clusterA, $clusterB] = $this->createTwoClusters();

        for ($i = 1; $i <= 6; $i++) {
            app(TagJob::class)($user->id, $clusterA, "tag-a-{$i}");
            app(TagJob::class)($user->id, $clusterB, "tag-b-{$i}");
        }

        try {
            app(MergeClusters::class)($clusterA, $clusterB, MergeOrigin::Manual, 'Should fail tag cap', $user->id);
            $this->fail('Expected DeduplicationRejected due to 10-tag cap.');
        } catch (DeduplicationRejected $rejected) {
            $this->assertStringContainsString('10', $rejected->getMessage());
        }

        // Merge rolled back completely: clusterB not closed, tags unchanged.
        $this->assertNull(JobClusterRecord::query()->findOrFail($clusterB)->merged_into_cluster_id);
        $this->assertCount(6, app(ViewJobWorkflow::class)($user->id, $clusterA)->tags);
        $this->assertCount(6, app(ViewJobWorkflow::class)($user->id, $clusterB)->tags);
        $this->assertSame(0, UserJobStateRecord::query()->count());
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function createTwoClusters(): array
    {
        [$a, $b] = $this->createTwoClustersWithListings();

        return [$a, $b];
    }

    /**
     * @return array{0: string, 1: string, 2: SourceListing, 3: SourceListing}
     */
    private function createTwoClustersWithListings(): array
    {
        $sourceA = Source::factory()->create(['code' => 'just_join_it']);
        $sourceB = Source::factory()->create(['code' => 'no_fluff_jobs']);
        $employer = Employer::factory()->create(['canonical_name' => 'Acme Direct', 'normalized_name' => 'acme direct', 'is_agency' => false]);

        $listingA = $this->createListingWithSnapshot($sourceA->id, $employer->id, 'Senior PHP Developer', null, 'wf-a');
        $listingB = $this->createListingWithSnapshot($sourceB->id, $employer->id, 'Senior PHP Engineer', null, 'wf-b');

        $assign = app(AssignListingToCluster::class);
        $clusterA = $assign($listingA->id)?->clusterId;
        $clusterB = $assign($listingB->id)?->clusterId;
        $this->assertNotNull($clusterA);
        $this->assertNotNull($clusterB);

        return [$clusterA, $clusterB, $listingA, $listingB];
    }

    private function createListingWithSnapshot(
        string $sourceId,
        string $employerId,
        string $title,
        ?string $descriptionHash,
        string $seed,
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
