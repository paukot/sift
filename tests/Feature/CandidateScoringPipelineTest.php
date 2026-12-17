<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Deduplication\Application\Contracts\ClusterAutoMerger;
use App\Modules\Deduplication\Application\Contracts\DedupOverrideRepository;
use App\Modules\Deduplication\Application\Data\NewDedupOverride;
use App\Modules\Deduplication\Application\Listeners\ScoreCandidatesForListing;
use App\Modules\Deduplication\Domain\CandidateDecision;
use App\Modules\Deduplication\Domain\ListingClustered;
use App\Modules\Deduplication\Domain\ListingPair;
use App\Modules\Deduplication\Domain\MergeOrigin;
use App\Modules\Deduplication\Domain\OverrideKind;
use App\Modules\Deduplication\Infrastructure\Models\DedupCandidateRecord;
use App\Modules\Listings\Domain\ListingSnapshotChanged;
use App\Modules\Listings\Infrastructure\Models\Employer;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SalaryRange;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Shared\Queue\QueueName;
use Carbon\CarbonImmutable;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CandidateScoringPipelineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_duplicate_delivery_is_idempotent_and_snapshot_change_creates_new_candidate_row(): void
    {
        $sourceA = Source::factory()->create(['code' => 'just_join_it']);
        $sourceB = Source::factory()->create(['code' => 'no_fluff_jobs']);
        $employer = Employer::factory()->create([
            'canonical_name' => 'Acme Direct',
            'normalized_name' => 'acme direct',
            'is_agency' => false,
        ]);

        $listingA = $this->createListingWithSnapshot($sourceA->id, $employer->id, 'Senior PHP Developer', null, 'content-a1');
        $listingB = $this->createListingWithSnapshot($sourceB->id, $employer->id, 'Senior PHP Developer', null, 'content-b1');

        /** @var ScoreCandidatesForListing $listener */
        $listener = app(ScoreCandidatesForListing::class);
        $this->assertSame(QueueName::Deduplicate->value, $listener->queue);

        $listener->handle(new ListingClustered($listingA->id, (string) Str::uuid7(), null));
        $listener->handle(new ListingClustered($listingB->id, (string) Str::uuid7(), null));

        $this->assertSame(1, DedupCandidateRecord::query()->count());
        $firstRow = DedupCandidateRecord::query()->firstOrFail();
        $this->assertSame(CandidateDecision::Automatic, $firstRow->proposed_decision);
        $this->assertSame('strong_identity', $firstRow->evidence['matchKind'] ?? null);

        // Duplicate delivery writes nothing.
        $listener->handle(new ListingClustered($listingB->id, (string) Str::uuid7(), null));
        $this->assertSame(1, DedupCandidateRecord::query()->count());

        // Move event (previousClusterId set) is ignored.
        $listener->handle(new ListingClustered($listingB->id, (string) Str::uuid7(), (string) Str::uuid7()));
        $this->assertSame(1, DedupCandidateRecord::query()->count());

        // Snapshot change on B adds a new candidate row while keeping history.
        ListingSnapshot::query()
            ->where('id', $listingB->current_snapshot_id)
            ->update(['valid_to' => '2026-12-12 12:00:00+00']);

        $newSnapshot = ListingSnapshot::factory()->create([
            'source_listing_id' => $listingB->id,
            'snapshot_number' => 2,
            'employer_id' => $employer->id,
            'title' => 'Senior PHP Developer',
            'normalized_title' => 'senior php developer',
            'work_mode' => 'remote',
            'published_at' => '2026-12-11 12:00:00+00',
            'content_hash' => hash('sha256', 'content-b2'),
        ]);
        SalaryRange::factory()->create([
            'snapshot_id' => $newSnapshot->id,
            'amount_min_minor' => 2_000_000,
            'amount_max_minor' => 2_500_000,
            'currency' => 'PLN',
            'period' => 'month',
            'tax_basis' => 'net_plus_vat',
            'contract_term_id' => null,
        ]);
        $listingB->update(['current_snapshot_id' => $newSnapshot->id]);

        $listener->handle(new ListingSnapshotChanged(
            $listingB->id,
            $sourceB->id,
            'old-snap',
            $newSnapshot->id,
            2,
            'run-1',
            hash('sha256', 'content-b2'),
            'hash-1',
            'core-3',
            'facets-1',
            true,
        ));

        $this->assertSame(2, DedupCandidateRecord::query()->count());
    }

    public function test_different_override_blocks_automatic_merge_and_review_and_same_override_proposes_merge(): void
    {
        $spy = new class implements ClusterAutoMerger
        {
            /** @var list<array{first: string, second: string, origin: MergeOrigin, reason: string}> */
            public array $calls = [];

            public function mergeListings(
                string $firstListingId,
                string $secondListingId,
                MergeOrigin $origin,
                string $reason,
                ?int $score = null,
                array $evidence = [],
                ?string $candidateId = null,
            ): bool {
                $this->calls[] = [
                    'first' => $firstListingId,
                    'second' => $secondListingId,
                    'origin' => $origin,
                    'reason' => $reason,
                ];

                return true;
            }
        };

        $this->app->instance(ClusterAutoMerger::class, $spy);

        $user = User::factory()->create();
        $sourceA = Source::factory()->create(['code' => 'just_join_it']);
        $sourceB = Source::factory()->create(['code' => 'the_protocol']);
        $employer = Employer::factory()->create([
            'canonical_name' => 'Acme Corp',
            'normalized_name' => 'acme corp',
            'is_agency' => false,
        ]);

        // High-scoring pair with matching description fingerprint (would auto-merge at >=90).
        $a = $this->createListingWithSnapshot($sourceA->id, $employer->id, 'Senior PHP Developer', 'fp-match', 'c1');
        $b = $this->createListingWithSnapshot($sourceB->id, $employer->id, 'Senior PHP Developer', 'fp-match', 'c2');

        /** @var DedupOverrideRepository $overrides */
        $overrides = app(DedupOverrideRepository::class);
        $overrides->record(new NewDedupOverride(
            id: (string) Str::uuid7(),
            userId: $user->id,
            pair: ListingPair::of($a->id, $b->id),
            kind: OverrideKind::Different,
            reason: 'Two distinct teams.',
            priorEvidence: [],
            createdAt: new CarbonImmutable('2026-12-16 10:00:00+00'),
        ));

        /** @var ScoreCandidatesForListing $listener */
        $listener = app(ScoreCandidatesForListing::class);
        $listener->handle(new ListingClustered($a->id, (string) Str::uuid7(), null));

        $this->assertSame(0, DedupCandidateRecord::query()->count());
        $this->assertCount(0, $spy->calls);

        // Now mark another low-scoring pair as SAME override -> proposes merge regardless of score.
        $otherEmployer = Employer::factory()->create([
            'canonical_name' => 'Beta Holdings',
            'normalized_name' => 'beta holdings',
            'is_agency' => false,
        ]);
        $c = $this->createListingWithSnapshot($sourceA->id, $otherEmployer->id, 'PHP Engineer', null, 'c3');
        $d = $this->createListingWithSnapshot($sourceB->id, $otherEmployer->id, 'Platform Developer', null, 'c4');

        $overrides->record(new NewDedupOverride(
            id: (string) Str::uuid7(),
            userId: $user->id,
            pair: ListingPair::of($c->id, $d->id),
            kind: OverrideKind::Same,
            reason: 'Confirmed identical role.',
            priorEvidence: [],
            createdAt: new CarbonImmutable('2026-12-16 11:00:00+00'),
        ));

        $listener->handle(new ListingClustered($c->id, (string) Str::uuid7(), null));

        $this->assertCount(1, $spy->calls);
        $this->assertSame(MergeOrigin::Manual, $spy->calls[0]['origin']);
    }

    public function test_dedup_scan_and_status_commands_are_repeatable_across_hundreds_of_listings(): void
    {
        $sourceA = Source::factory()->create(['code' => 'just_join_it']);
        $sourceB = Source::factory()->create(['code' => 'no_fluff_jobs']);

        for ($i = 1; $i <= 120; $i++) {
            $employer = Employer::factory()->create([
                'canonical_name' => "Employer {$i}",
                'normalized_name' => "employer {$i}",
                'is_agency' => false,
            ]);

            $this->createListingWithSnapshot($sourceA->id, $employer->id, "Senior PHP Role {$i}", null, "a-{$i}");
            $this->createListingWithSnapshot($sourceB->id, $employer->id, "Senior PHP Role {$i}", null, "b-{$i}");
        }

        $this->assertSame(0, Artisan::call('dedup:scan', ['--chunk' => 50]));
        $this->assertSame(120, DedupCandidateRecord::query()->count());

        // Second run is a no-op for candidate creation.
        $this->assertSame(0, Artisan::call('dedup:scan', ['--chunk' => 50]));
        $this->assertSame(120, DedupCandidateRecord::query()->count());

        $this->assertSame(0, Artisan::call('dedup:status'));
        $output = Artisan::output();
        $this->assertStringContainsString('120 automatic', $output);
    }

    public function test_scoring_is_dispatched_on_deduplicate_queue_isolated_from_ingestion(): void
    {
        Queue::fake();

        $listingId = (string) Str::uuid7();
        $clusterId = (string) Str::uuid7();

        event(new ListingClustered($listingId, $clusterId, null));

        Queue::assertPushedOn(QueueName::Deduplicate->value, CallQueuedListener::class);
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
