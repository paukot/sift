<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Deduplication\Application\AssignListingToCluster;
use App\Modules\Deduplication\Application\Contracts\ClusterDirectory;
use App\Modules\Deduplication\Application\Contracts\DedupOverrideRepository;
use App\Modules\Deduplication\Application\ScoreListingCandidates;
use App\Modules\Deduplication\Domain\ListingPair;
use App\Modules\Deduplication\Domain\OverrideKind;
use App\Modules\Deduplication\Infrastructure\Models\DedupCandidateRecord;
use App\Modules\Listings\Infrastructure\Models\Employer;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SalaryRange;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Modules\Workflow\Application\AddJobNote;
use App\Modules\Workflow\Application\TransitionJobState;
use App\Modules\Workflow\Domain\JobStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class DuplicateReviewUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_and_non_owner_are_rejected(): void
    {
        $nonOwner = User::factory()->create(['email' => 'other@sift.test']);
        $candidate = DedupCandidateRecord::factory()->create();
        $clusterId = app(AssignListingToCluster::class)($candidate->left_listing_id)?->clusterId;

        $this->get(route('duplicates.index'))->assertRedirect(route('login'));
        $this->get(route('duplicates.show', $candidate->id))->assertRedirect(route('login'));
        $this->post(route('duplicates.same', $candidate->id), ['confirm' => true])->assertRedirect(route('login'));
        $this->post(route('duplicates.different', $candidate->id), ['reason' => 'No'])->assertRedirect(route('login'));
        $this->post(route('duplicates.skip', $candidate->id))->assertRedirect(route('login'));

        $this->actingAs($nonOwner)->get(route('duplicates.index'))->assertForbidden();
        $this->actingAs($nonOwner)->get(route('duplicates.show', $candidate->id))->assertForbidden();
        $this->actingAs($nonOwner)->post(route('duplicates.same', $candidate->id), ['confirm' => true])->assertForbidden();
        $this->actingAs($nonOwner)->post(route('duplicates.different', $candidate->id), ['reason' => 'Not owner'])->assertForbidden();
        $this->actingAs($nonOwner)->post(route('duplicates.skip', $candidate->id))->assertForbidden();

        if ($clusterId !== null) {
            $this->actingAs($nonOwner)->post(route('clusters.split', $clusterId), [
                'listing_id' => $candidate->left_listing_id,
                'reason' => 'Not owner',
                'confirm' => true,
            ])->assertForbidden();
        }
    }

    public function test_review_queue_compare_confirm_merge_and_split_round_trip(): void
    {
        $owner = User::factory()->owner()->create(['email' => config('sift.owner.email')]);
        $sourceA = Source::factory()->create(['code' => 'just_join_it', 'name' => 'Just Join IT']);
        $sourceB = Source::factory()->create(['code' => 'no_fluff_jobs', 'name' => 'No Fluff Jobs']);
        $employer = Employer::factory()->create(['canonical_name' => 'Acme Direct', 'normalized_name' => 'acme direct', 'is_agency' => false]);

        $listingA = $this->createListingWithSnapshot($sourceA->id, $employer->id, 'Senior PHP Developer', 'ui-a');
        $listingB = $this->createListingWithSnapshot($sourceB->id, $employer->id, 'Senior PHP Developer', 'ui-b');

        $assign = app(AssignListingToCluster::class);
        $clusterA = $assign($listingA->id)?->clusterId;
        $clusterB = $assign($listingB->id)?->clusterId;
        $this->assertNotNull($clusterA);
        $this->assertNotNull($clusterB);

        app(TransitionJobState::class)($owner->id, $clusterA, JobStatus::Saved->value, 'Saved on A');
        app(AddJobNote::class)($owner->id, $clusterA, 'Strong fit');

        app(ScoreListingCandidates::class)->forListing($listingA->id);
        $candidate = DedupCandidateRecord::query()->firstOrFail();

        // Index shows the open candidate with score and both sources.
        $index = $this->actingAs($owner)->get(route('duplicates.index'));
        $index->assertOk();
        $index->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('Duplicates/Index'));
        $indexProps = $index->inertiaProps();
        $this->assertSame(1, $indexProps['openCount']);
        $this->assertCount(1, $indexProps['items']);
        $this->assertSame(80, $indexProps['items'][0]['score']);

        // Compare shows side-by-side details, 6 signals with unknowns marked, and workflow preview.
        $compare = $this->actingAs($owner)->get(route('duplicates.show', $candidate->id));
        $compare->assertOk();
        $compare->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('Duplicates/Compare'));
        $compareProps = $compare->inertiaProps();
        $this->assertCount(6, $compareProps['signals']);
        $fpSignal = array_values(array_filter(
            $compareProps['signals'],
            static fn (array $s): bool => $s['code'] === 'description_fingerprint',
        ));
        $this->assertCount(1, $fpSignal);
        $this->assertTrue($fpSignal[0]['unknown']);
        $this->assertSame('saved', $compareProps['workflowPreview']['resultingStatus']);
        $this->assertTrue($compareProps['candidate']['canMerge']);

        // Confirm requires explicit confirmation flag.
        $this->actingAs($owner)
            ->post(route('duplicates.same', $candidate->id), [])
            ->assertSessionHasErrors('confirm');

        // Confirming merges into surviving cluster (clusterA, which had owner workflow).
        $this->actingAs($owner)
            ->post(route('duplicates.same', $candidate->id), ['confirm' => true])
            ->assertRedirect(route('clusters.show', $clusterA));

        $directory = app(ClusterDirectory::class);
        $this->assertSame($clusterA, $directory->clusterIdOfListing($listingB->id));

        // Queue is now empty.
        $afterMergeIndex = $this->actingAs($owner)->get(route('duplicates.index'))->assertOk()->inertiaProps();
        $this->assertSame(0, $afterMergeIndex['openCount']);

        // Stale candidate view shows clear explanation instead of allowing merge.
        $staleCompare = $this->actingAs($owner)->get(route('duplicates.show', $candidate->id))->assertOk()->inertiaProps();
        $this->assertFalse($staleCompare['candidate']['canMerge']);
        $this->assertNotNull($staleCompare['candidate']['staleReason']);

        // Split requires confirmation and reason.
        $this->actingAs($owner)
            ->post(route('clusters.split', $clusterA), ['listing_id' => $listingB->id, 'reason' => 'Separate'])
            ->assertSessionHasErrors('confirm');

        $this->actingAs($owner)
            ->post(route('clusters.split', $clusterA), [
                'listing_id' => $listingB->id,
                'reason' => 'Distinct role scope on second review.',
                'confirm' => true,
            ])
            ->assertRedirect(route('clusters.show', $clusterA));

        $this->assertNotSame($clusterA, $directory->clusterIdOfListing($listingB->id));
        $override = app(DedupOverrideRepository::class)->activeForPair(ListingPair::of($listingA->id, $listingB->id));
        $this->assertNotNull($override);
        $this->assertSame(OverrideKind::Different, $override->kind);
    }

    public function test_different_and_skip_actions_remove_candidates_from_queue(): void
    {
        $owner = User::factory()->owner()->create(['email' => config('sift.owner.email')]);
        $sourceA = Source::factory()->create(['code' => 'just_join_it']);
        $sourceB = Source::factory()->create(['code' => 'no_fluff_jobs']);
        $employer = Employer::factory()->create(['canonical_name' => 'Beta Corp', 'normalized_name' => 'beta corp', 'is_agency' => false]);

        $a1 = $this->createListingWithSnapshot($sourceA->id, $employer->id, 'PHP Developer', 'd-a1');
        $b1 = $this->createListingWithSnapshot($sourceB->id, $employer->id, 'PHP Developer', 'd-b1');
        $a2 = $this->createListingWithSnapshot($sourceA->id, $employer->id, 'Go Developer', 'd-a2');
        $b2 = $this->createListingWithSnapshot($sourceB->id, $employer->id, 'Go Developer', 'd-b2');

        $assign = app(AssignListingToCluster::class);
        $assign($a1->id);
        $assign($b1->id);
        $assign($a2->id);
        $assign($b2->id);

        $candidates = DedupCandidateRecord::query()->orderBy('id')->get();
        $this->assertCount(2, $candidates);

        // Marking first candidate different requires a reason.
        $this->actingAs($owner)
            ->post(route('duplicates.different', $candidates[0]->id), ['reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->actingAs($owner)
            ->post(route('duplicates.different', $candidates[0]->id), ['reason' => 'Different teams.'])
            ->assertRedirect(route('duplicates.index'));

        // Skipping the second candidate removes it from the open queue without recording an override.
        $this->actingAs($owner)
            ->post(route('duplicates.skip', $candidates[1]->id))
            ->assertRedirect(route('duplicates.index'));

        $props = $this->actingAs($owner)->get(route('duplicates.index'))->assertOk()->inertiaProps();
        $this->assertSame(0, $props['openCount']);
        $this->assertSame(1, app(DedupOverrideRepository::class)->activeCount());
    }

    public function test_stale_candidate_merge_attempt_flashes_error_without_merging(): void
    {
        $owner = User::factory()->owner()->create(['email' => config('sift.owner.email')]);
        $sourceA = Source::factory()->create(['code' => 'just_join_it']);
        $sourceB = Source::factory()->create(['code' => 'no_fluff_jobs']);
        $employer = Employer::factory()->create(['canonical_name' => 'Gamma Corp', 'normalized_name' => 'gamma corp', 'is_agency' => false]);

        $a = $this->createListingWithSnapshot($sourceA->id, $employer->id, 'QA Engineer', 's-a');
        $b = $this->createListingWithSnapshot($sourceB->id, $employer->id, 'QA Engineer', 's-b');

        $assign = app(AssignListingToCluster::class);
        $assign($a->id);
        $assign($b->id);

        $candidate = DedupCandidateRecord::query()->firstOrFail();

        // Mark candidate different behind the scenes first, then try posting /same.
        $this->actingAs($owner)->post(route('duplicates.different', $candidate->id), ['reason' => 'Different role.']);

        $this->actingAs($owner)
            ->from(route('duplicates.show', $candidate->id))
            ->post(route('duplicates.same', $candidate->id), ['confirm' => true])
            ->assertRedirect(route('duplicates.show', $candidate->id))
            ->assertSessionHas('error');
    }

    private function createListingWithSnapshot(string $sourceId, string $employerId, string $title, string $seed): SourceListing
    {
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
