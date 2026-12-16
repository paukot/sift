<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Deduplication\Application\Contracts\ClusterDirectory;
use App\Modules\Deduplication\Application\Contracts\DedupOverrideRepository;
use App\Modules\Deduplication\Application\ScoreListingCandidates;
use App\Modules\Deduplication\Application\SyncClusterActivity;
use App\Modules\Deduplication\Domain\CandidateDecision;
use App\Modules\Deduplication\Domain\ClusterStatus;
use App\Modules\Deduplication\Domain\ListingPair;
use App\Modules\Deduplication\Domain\OverrideKind;
use App\Modules\Deduplication\Infrastructure\Models\DedupCandidateRecord;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterMemberRecord;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Matching\Infrastructure\Models\ClusterFeedItemRecord;
use App\Modules\Matching\Infrastructure\Models\MatchEvaluationRecord;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Modules\Summaries\Application\Contracts\SummaryProvider;
use App\Modules\Summaries\Domain\SummaryProviderNotConfigured;
use App\Modules\Workflow\Application\AddJobNote;
use App\Modules\Workflow\Application\ScheduleFollowUp;
use App\Modules\Workflow\Application\TagJob;
use App\Modules\Workflow\Application\TransitionJobState;
use App\Modules\Workflow\Application\ViewJobWorkflow;
use App\Modules\Workflow\Domain\ChangeOrigin;
use App\Modules\Workflow\Domain\JobStatus;
use App\Modules\Workflow\Infrastructure\Models\UserJobStateEventRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\Support\CrossSourceFixtures;
use Tests\Support\OperatesSources;
use Tests\TestCase;

/**
 * Phase 4 exit gate (docs/10 section 7 & docs/12 section 4):
 * - Cross-source vacancies without description fingerprints land in the
 *   review queue (never auto-merged below 90, decision D1) with stored,
 *   explainable signal evidence.
 * - Confirming merges clusters into one feed row with every source link and
 *   preserves admin workflow state, notes, tags and timeline events.
 * - Splitting restores two vacancies without deleting listings, snapshots,
 *   evaluations or workflow history, and records a DIFFERENT override that
 *   blocks future automatic merges even after a new snapshot.
 * - Clusters stay active while at least one member is active.
 * - Runs end to end with Gemini switched off and zero outbound HTTP requests.
 */
final class Phase4ExitGateTest extends TestCase
{
    use OperatesSources, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config(['sift.admin.email' => 'admin@sift.test', 'sift.fakes.gemini' => false]);

        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->seedSources();
        $this->admin = User::factory()->admin()->create(['email' => 'admin@sift.test']);
        $this->actingAs($this->admin);

        $created = app(CreatePreset::class)($this->admin->tenant_id, $this->admin->id, [
            'name' => 'PHP backend',
            'roles' => ['backend'],
            'skills' => ['requiredAny' => ['php'], 'preferred' => ['laravel']],
            'workModes' => ['remote', 'hybrid'],
            'eligibilityThreshold' => 50,
            'notificationThreshold' => 60,
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ]);
        app(ActivatePresetVersion::class)($created->presetId, $created->id);
    }

    public function test_cross_source_review_merge_split_different_override_and_lifecycle_without_gemini(): void
    {
        // Confirm SummaryProvider throws when Gemini is switched off.
        $geminiFailed = false;
        try {
            app(SummaryProvider::class);
        } catch (SummaryProviderNotConfigured) {
            $geminiFailed = true;
        }
        $this->assertTrue($geminiFailed);

        // Ingest synthetic 3-board fixture (just_join_it, no_fluff_jobs, the_protocol).
        $recorded = CrossSourceFixtures::recordFixture('vacancy-php-senior.json');
        $this->assertCount(3, $recorded);

        $bySource = [];
        foreach ($recorded as $row) {
            $bySource[$row['sourceCode']] = $row['listingId'];
        }

        $jjiListing = $bySource['just_join_it'];
        $nfjListing = $bySource['no_fluff_jobs'];

        $directory = app(ClusterDirectory::class);
        $clusterJji = $directory->clusterIdOfListing($jjiListing);
        $clusterNfj = $directory->clusterIdOfListing($nfjListing);
        $this->assertNotNull($clusterJji);
        $this->assertNotNull($clusterNfj);

        // Metadata-only pair never auto-merges (score <= 80 < 90, D1) and lands in review queue.
        $this->assertNotSame($clusterJji, $clusterNfj);

        $pair = ListingPair::of($jjiListing, $nfjListing);
        $candidate = DedupCandidateRecord::query()
            ->where('left_listing_id', $pair->leftListingId)
            ->where('right_listing_id', $pair->rightListingId)
            ->sole();

        $this->assertSame(CandidateDecision::Review, $candidate->proposed_decision);
        $this->assertLessThan(90, $candidate->score);
        $this->assertGreaterThanOrEqual(75, $candidate->score);
        $this->assertArrayHasKey('signals', $candidate->evidence);

        // Admin records workflow state, notes, tags and follow-up dates on both before merging.
        app(TransitionJobState::class)($this->admin->id, $clusterJji, JobStatus::Saved->value, 'Saved from Just Join IT');
        app(AddJobNote::class)($this->admin->id, $clusterJji, 'Strong Laravel fit');
        app(TagJob::class)($this->admin->id, $clusterJji, 'laravel');
        app(ScheduleFollowUp::class)($this->admin->id, $clusterJji, '2026-12-20', 'Apply via site');

        app(TransitionJobState::class)($this->admin->id, $clusterNfj, JobStatus::Shortlisted->value, 'Shortlisted on NoFluff');
        app(AddJobNote::class)($this->admin->id, $clusterNfj, 'Check B2B terms');
        app(TagJob::class)($this->admin->id, $clusterNfj, 'remote');
        app(ScheduleFollowUp::class)($this->admin->id, $clusterNfj, '2026-12-25', 'Later reminder');

        // Confirm via the real HTTP review route.
        $this->post(route('duplicates.same', $candidate->id), ['confirm' => true])
            ->assertRedirect();

        $mergedClusterId = $directory->clusterIdOfListing($jjiListing);
        $this->assertNotNull($mergedClusterId);
        $this->assertSame($mergedClusterId, $directory->clusterIdOfListing($nfjListing));

        // Feed shows ONE row for the merged JJI+NFJ vacancy (plus the unmerged the_protocol row = 2 rows total).
        $feedRows = ClusterFeedItemRecord::query()->where('user_id', $this->admin->id)->get();
        $this->assertCount(2, $feedRows);
        $mergedFeed = $feedRows->firstWhere('cluster_id', $mergedClusterId);
        $this->assertNotNull($mergedFeed);
        $this->assertSame(2, $mergedFeed->source_count);
        $this->assertEqualsCanonicalizing(['just_join_it', 'no_fluff_jobs'], $mergedFeed->source_codes);

        // Cluster detail shows both source links; workflow preserves status, notes, tags, earliest follow-up, and merge event.
        $detailProps = $this->get(route('clusters.show', $mergedClusterId))->assertOk()->inertiaProps();
        $this->assertCount(2, $detailProps['members']);
        $urls = array_column($detailProps['members'], 'externalUrl');
        $this->assertCount(2, array_filter($urls));

        $wf = app(ViewJobWorkflow::class)($this->admin->id, $mergedClusterId);
        $this->assertNotNull($wf->state);
        $this->assertCount(2, $wf->notes);
        $this->assertCount(2, $wf->tags);
        $this->assertSame('2026-12-20', $wf->state->followUpOn?->format('Y-m-d'));
        $this->assertTrue(array_any($wf->history, static fn ($e): bool => $e->origin === ChangeOrigin::Merge));

        $eventCountBeforeSplit = UserJobStateEventRecord::query()->count();
        $evalCountBeforeSplit = MatchEvaluationRecord::query()->count();

        // Admin splits NoFluff listing back out via HTTP route.
        $this->post(route('clusters.split', $mergedClusterId), [
            'listing_id' => $nfjListing,
            'reason' => 'Testing split preserves history and blocks re-merge.',
            'confirm' => true,
        ])->assertRedirect(route('clusters.show', $mergedClusterId));

        $splitClusterId = $directory->clusterIdOfListing($nfjListing);
        $this->assertNotSame($mergedClusterId, $splitClusterId);

        // Zero listings, snapshots, evaluations, or timeline events deleted.
        $this->assertSame(3, SourceListing::query()->count());
        $this->assertSame(3, ListingSnapshot::query()->count());
        $this->assertSame($evalCountBeforeSplit, MatchEvaluationRecord::query()->count());
        $this->assertSame($eventCountBeforeSplit, UserJobStateEventRecord::query()->count());
        $this->assertSame(3, ClusterFeedItemRecord::query()->where('user_id', $this->admin->id)->count());
        $this->assertSame(0, Artisan::call('feed:rebuild'));
        $this->assertSame(3, ClusterFeedItemRecord::query()->where('user_id', $this->admin->id)->count());

        // Active DIFFERENT override exists between JJI and NFJ listings.
        $override = app(DedupOverrideRepository::class)->activeForPair($pair);
        $this->assertNotNull($override);
        $this->assertSame(OverrideKind::Different, $override->kind);

        // Simulate a new snapshot on both with an identical description_hash (which would otherwise score 100 and auto-merge).
        $this->attachNewSnapshotWithFingerprint($jjiListing, 'identical-fp-after-split', 'jji-v2');
        $this->attachNewSnapshotWithFingerprint($nfjListing, 'identical-fp-after-split', 'nfj-v2');

        app(ScoreListingCandidates::class)->forListing($jjiListing);
        $this->assertSame(0, Artisan::call('dedup:scan'));

        // Still separate clusters, and no open review candidate was created for the DIFFERENT pair.
        $this->assertNotSame($directory->clusterIdOfListing($jjiListing), $directory->clusterIdOfListing($nfjListing));
        $this->assertSame(
            0,
            DedupCandidateRecord::query()
                ->where('left_listing_id', $pair->leftListingId)
                ->where('right_listing_id', $pair->rightListingId)
                ->whereNull('user_decision')
                ->count(),
        );

        // Cluster stays active while any member is active (via QA Playwright pair).
        $qaRecorded = CrossSourceFixtures::recordFixture('vacancy-qa-playwright.json');
        $this->assertCount(2, $qaRecorded);
        $qaPair = ListingPair::of($qaRecorded[0]['listingId'], $qaRecorded[1]['listingId']);
        $qaCandidate = DedupCandidateRecord::query()
            ->where('left_listing_id', $qaPair->leftListingId)
            ->where('right_listing_id', $qaPair->rightListingId)
            ->firstOrFail();

        $this->post(route('duplicates.same', $qaCandidate->id), ['confirm' => true])->assertRedirect();
        $qaClusterId = $directory->clusterIdOfListing($qaRecorded[0]['listingId']);
        $this->assertNotNull($qaClusterId);
        $this->assertSame(2, JobClusterMemberRecord::query()->where('cluster_id', $qaClusterId)->whereNull('removed_at')->count());

        SourceListing::query()->whereKey($qaRecorded[0]['listingId'])->update(['lifecycle_status' => LifecycleStatus::Removed->value]);
        app(SyncClusterActivity::class)($qaClusterId);
        $this->assertSame(ClusterStatus::Active, JobClusterRecord::query()->findOrFail($qaClusterId)->status);

        SourceListing::query()->whereKey($qaRecorded[1]['listingId'])->update(['lifecycle_status' => LifecycleStatus::Removed->value]);
        app(SyncClusterActivity::class)($qaClusterId);
        $this->assertSame(ClusterStatus::Closed, JobClusterRecord::query()->findOrFail($qaClusterId)->status);

        Http::assertNothingSent();
    }

    private function attachNewSnapshotWithFingerprint(string $listingId, string $descriptionHash, string $seed): void
    {
        $listing = SourceListing::query()->findOrFail($listingId);
        $current = ListingSnapshot::query()->findOrFail($listing->current_snapshot_id);
        $current->update(['valid_to' => '2026-12-12 12:00:00+00']);

        $next = ListingSnapshot::factory()->create([
            'source_listing_id' => $listing->id,
            'snapshot_number' => $current->snapshot_number + 1,
            'employer_id' => $current->employer_id,
            'title' => $current->title,
            'normalized_title' => $current->normalized_title,
            'work_mode' => $current->work_mode,
            'role_term_id' => $current->role_term_id,
            'seniority_term_id' => $current->seniority_term_id,
            'published_at' => $current->published_at,
            'description_hash' => $descriptionHash,
            'content_hash' => hash('sha256', $seed),
        ]);

        $listing->update(['current_snapshot_id' => $next->id]);
    }
}
