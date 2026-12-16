<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Deduplication\Application\CandidateFinder;
use App\Modules\Deduplication\Application\Contracts\DedupOverrideRepository;
use App\Modules\Deduplication\Application\Data\NewDedupOverride;
use App\Modules\Deduplication\Application\IndexListingBlockingKeys;
use App\Modules\Deduplication\Domain\BlockingKeyKind;
use App\Modules\Deduplication\Domain\DeduplicationVersions;
use App\Modules\Deduplication\Domain\ListingPair;
use App\Modules\Deduplication\Domain\OverrideKind;
use App\Modules\Deduplication\Infrastructure\Models\ListingBlockingKeyRecord;
use App\Modules\Listings\Infrastructure\Models\Employer;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Sources\Infrastructure\Models\Source;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CandidateFinderTest extends TestCase
{
    use RefreshDatabase;

    public function test_same_source_never_pairs_and_cross_source_pairs_idempotently(): void
    {
        $sourceA = Source::factory()->create(['code' => 'just_join_it']);
        $sourceB = Source::factory()->create(['code' => 'no_fluff_jobs']);
        $employer = Employer::factory()->create([
            'canonical_name' => 'Acme Software',
            'normalized_name' => 'acme software',
        ]);

        $listingA1 = $this->createListingWithSnapshot($sourceA->id, $employer->id, 'Senior PHP Developer');
        $listingA2 = $this->createListingWithSnapshot($sourceA->id, $employer->id, 'Senior PHP Developer');
        $listingB1 = $this->createListingWithSnapshot($sourceB->id, $employer->id, 'Senior PHP Developer');

        /** @var IndexListingBlockingKeys $indexer */
        $indexer = app(IndexListingBlockingKeys::class);
        $indexer->forListing($listingA1->id);
        $countAfterFirst = ListingBlockingKeyRecord::query()->count();
        $indexer->forListing($listingA1->id);
        $this->assertSame($countAfterFirst, ListingBlockingKeyRecord::query()->count());

        $indexer->forListing($listingA2->id);
        $indexer->forListing($listingB1->id);

        /** @var CandidateFinder $finder */
        $finder = app(CandidateFinder::class);
        $result = $finder->forListing($listingA1->id);

        $this->assertSame([$listingB1->id], $result->candidateListingIds);
        $this->assertSame([], $result->skippedBlocks);
    }

    public function test_oversized_block_is_skipped_and_recorded_and_different_override_is_excluded(): void
    {
        config()->set('sift.deduplication.block_cap', 3);

        $sourceA = Source::factory()->create(['code' => 'just_join_it']);
        $sourceB = Source::factory()->create(['code' => 'no_fluff_jobs']);
        $agency = Employer::factory()->create([
            'canonical_name' => 'Giant Staffing',
            'normalized_name' => 'giant staffing',
            'is_agency' => true,
        ]);

        /** @var IndexListingBlockingKeys $indexer */
        $indexer = app(IndexListingBlockingKeys::class);

        $target = $this->createListingWithSnapshot($sourceA->id, $agency->id, 'PHP Developer', 'fp-unique-match');
        $indexer->forListing($target->id);

        // 3 more listings with same employer+title puts that emp_title block at 4 > block_cap(3).
        for ($i = 0; $i < 3; $i++) {
            $noise = $this->createListingWithSnapshot($sourceB->id, $agency->id, 'PHP Developer', 'fp-other-'.$i);
            $indexer->forListing($noise->id);
        }

        // Cross-source match with a different title/employer sharing only the description fingerprint.
        $otherEmployer = Employer::factory()->create([
            'canonical_name' => 'Acme Direct',
            'normalized_name' => 'acme direct',
        ]);
        $matchByFp = $this->createListingWithSnapshot($sourceB->id, $otherEmployer->id, 'Backend PHP Engineer', 'fp-unique-match');
        $indexer->forListing($matchByFp->id);

        /** @var CandidateFinder $finder */
        $finder = app(CandidateFinder::class);
        $result = $finder->forListing($target->id);

        $this->assertSame([$matchByFp->id], $result->candidateListingIds);
        $this->assertCount(1, $result->skippedBlocks);
        $this->assertSame(BlockingKeyKind::EmployerTitle, $result->skippedBlocks[0]->kind);
        $this->assertSame('block_too_large', $result->skippedBlocks[0]->reason);
        $this->assertSame(4, $result->skippedBlocks[0]->blockSize);

        // Mark (target, matchByFp) as DIFFERENT: CandidateFinder excludes it.
        $user = User::factory()->create();
        app(DedupOverrideRepository::class)->record(new NewDedupOverride(
            id: (string) Str::uuid7(),
            userId: $user->id,
            pair: ListingPair::of($target->id, $matchByFp->id),
            kind: OverrideKind::Different,
            reason: 'Confirmed separate vacancies.',
            priorEvidence: ['version' => DeduplicationVersions::SIMILARITY],
            createdAt: new CarbonImmutable('2026-12-16 12:00:00+00'),
        ));

        $afterOverride = $finder->forListing($target->id);
        $this->assertSame([], $afterOverride->candidateListingIds);
    }

    private function createListingWithSnapshot(
        string $sourceId,
        string $employerId,
        string $title,
        ?string $descriptionHash = null,
    ): SourceListing {
        $listing = SourceListing::factory()->create([
            'source_id' => $sourceId,
            'employer_id' => $employerId,
        ]);

        $snapshot = ListingSnapshot::factory()->create([
            'source_listing_id' => $listing->id,
            'employer_id' => $employerId,
            'title' => $title,
            'normalized_title' => strtolower($title),
            'description_hash' => $descriptionHash,
        ]);

        $listing->update(['current_snapshot_id' => $snapshot->id]);

        return $listing->fresh() ?? $listing;
    }
}
