<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Deduplication\Application\Contracts\DedupCandidateRepository;
use App\Modules\Deduplication\Application\Contracts\DedupOverrideRepository;
use App\Modules\Deduplication\Application\Data\NewDedupCandidate;
use App\Modules\Deduplication\Application\Data\NewDedupOverride;
use App\Modules\Deduplication\Domain\CandidateDecision;
use App\Modules\Deduplication\Domain\ClusterStatus;
use App\Modules\Deduplication\Domain\DeduplicationVersions;
use App\Modules\Deduplication\Domain\InvalidListingPair;
use App\Modules\Deduplication\Domain\ListingPair;
use App\Modules\Deduplication\Domain\MergeOrigin;
use App\Modules\Deduplication\Domain\OverrideKind;
use App\Modules\Deduplication\Infrastructure\Models\DedupCandidateRecord;
use App\Modules\Deduplication\Infrastructure\Models\DedupOverrideRecord;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterMemberRecord;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class DeduplicationSchemaAndVocabularyTest extends TestCase
{
    use RefreshDatabase;

    public function test_listing_pair_canonicalises_order_and_rejects_self_pair(): void
    {
        $smaller = '01950000-0000-7000-8000-000000000001';
        $larger = '01950000-0000-7000-8000-000000000002';

        $ab = ListingPair::of($smaller, $larger);
        $ba = ListingPair::of($larger, $smaller);

        $this->assertTrue($ab->equals($ba));
        $this->assertSame($smaller, $ab->leftListingId);
        $this->assertSame($larger, $ab->rightListingId);
        $this->assertSame($larger, $ab->other($smaller));
        $this->assertSame($smaller, $ab->other($larger));
        $this->assertNull($ab->other('01950000-0000-7000-8000-000000000099'));
        $this->assertSame(
            'suggested_confirmed',
            MergeOrigin::SuggestedConfirmed->toDecisionType()->value,
        );

        $this->expectException(InvalidListingPair::class);
        ListingPair::of($smaller, $smaller);
    }

    public function test_candidates_enforce_pair_order_and_uniqueness_for_version_and_hash(): void
    {
        $a = SourceListing::factory()->create();
        $b = SourceListing::factory()->create();
        $pair = ListingPair::of($a->id, $b->id);

        /** @var DedupCandidateRepository $candidates */
        $candidates = app(DedupCandidateRepository::class);
        $at = new CarbonImmutable('2026-12-16 10:00:00+00');

        $first = new NewDedupCandidate(
            id: (string) Str::uuid7(),
            pair: $pair,
            ruleVersion: DeduplicationVersions::SIMILARITY,
            inputHash: str_repeat('a', 64),
            score: 82,
            proposedDecision: CandidateDecision::Review,
            evidence: ['total' => 82],
        );

        $this->assertTrue($candidates->insertIfAbsent($first, $at));
        $this->assertFalse($candidates->insertIfAbsent(new NewDedupCandidate(
            id: (string) Str::uuid7(),
            pair: ListingPair::of($b->id, $a->id),
            ruleVersion: DeduplicationVersions::SIMILARITY,
            inputHash: str_repeat('a', 64),
            score: 82,
            proposedDecision: CandidateDecision::Review,
            evidence: ['total' => 82],
        ), $at));

        // A changed input hash produces a distinct candidate row.
        $this->assertTrue($candidates->insertIfAbsent(new NewDedupCandidate(
            id: (string) Str::uuid7(),
            pair: $pair,
            ruleVersion: DeduplicationVersions::SIMILARITY,
            inputHash: str_repeat('b', 64),
            score: 84,
            proposedDecision: CandidateDecision::Review,
            evidence: ['total' => 84],
        ), $at));

        $this->assertSame(2, DedupCandidateRecord::query()->count());

        // Direct insert with reversed pair order violates CHECK constraint.
        $this->expectException(QueryException::class);
        DB::table('dedup_candidates')->insert([
            'id' => (string) Str::uuid7(),
            'left_listing_id' => $pair->rightListingId,
            'right_listing_id' => $pair->leftListingId,
            'rule_version' => DeduplicationVersions::SIMILARITY,
            'input_hash' => str_repeat('c', 64),
            'score' => 80,
            'proposed_decision' => 'review',
            'evidence' => '{}',
            'created_at' => $at->format('Y-m-d H:i:sP'),
            'updated_at' => $at->format('Y-m-d H:i:sP'),
        ]);
    }

    public function test_overrides_preserve_audit_history_with_one_active_per_user_and_pair(): void
    {
        $user = User::factory()->create();
        $a = SourceListing::factory()->create();
        $b = SourceListing::factory()->create();
        $pair = ListingPair::of($a->id, $b->id);

        /** @var DedupOverrideRepository $overrides */
        $overrides = app(DedupOverrideRepository::class);

        $first = $overrides->record(new NewDedupOverride(
            id: (string) Str::uuid7(),
            userId: $user->id,
            pair: $pair,
            kind: OverrideKind::Same,
            reason: 'Confirmed same role.',
            priorEvidence: ['score' => 81, 'rule_version' => DeduplicationVersions::SIMILARITY],
            createdAt: new CarbonImmutable('2026-12-16 10:00:00+00'),
        ));

        $second = $overrides->record(new NewDedupOverride(
            id: (string) Str::uuid7(),
            userId: $user->id,
            pair: $pair,
            kind: OverrideKind::Different,
            reason: 'Actually a separate team.',
            priorEvidence: ['score' => 81, 'rule_version' => DeduplicationVersions::SIMILARITY],
            createdAt: new CarbonImmutable('2026-12-16 11:00:00+00'),
        ));

        $active = $overrides->activeForPair($pair, $user->id);
        $this->assertNotNull($active);
        $this->assertSame($second->id, $active->id);
        $this->assertSame(OverrideKind::Different, $active->kind);
        $this->assertSame('Actually a separate team.', $active->reason);
        $this->assertEquals(['score' => 81, 'rule_version' => DeduplicationVersions::SIMILARITY], $active->priorEvidence);

        $firstRow = DedupOverrideRecord::query()->findOrFail($first->id);
        $this->assertNotNull($firstRow->superseded_at);
        $this->assertSame(2, DedupOverrideRecord::query()->count());
        $this->assertSame(1, $overrides->activeCount());

        // Partial unique index rejects two non-superseded overrides for the same user+pair.
        $this->expectException(QueryException::class);
        DB::table('dedup_overrides')->insert([
            'id' => (string) Str::uuid7(),
            'user_id' => $user->id,
            'left_listing_id' => $pair->leftListingId,
            'right_listing_id' => $pair->rightListingId,
            'kind' => 'same',
            'reason' => 'Duplicate active row.',
            'prior_evidence' => '{}',
            'superseded_at' => null,
            'created_at' => '2026-12-16 12:00:00+00',
        ]);
    }

    public function test_factories_and_existing_cluster_constraints_hold(): void
    {
        $candidate = DedupCandidateRecord::factory()->create();
        $override = DedupOverrideRecord::factory()->create();

        $this->assertLessThan(0, strcmp($candidate->left_listing_id, $candidate->right_listing_id));
        $this->assertLessThan(0, strcmp($override->left_listing_id, $override->right_listing_id));

        $survivor = JobClusterRecord::factory()->create();
        $absorbed = JobClusterRecord::factory()->create([
            'status' => ClusterStatus::Closed,
            'merged_into_cluster_id' => $survivor->id,
            'merged_at' => '2026-12-16 10:00:00+00',
        ]);

        $this->assertSame($survivor->id, $absorbed->mergedInto?->id);

        // One current membership per listing unique index remains intact.
        $member = JobClusterMemberRecord::factory()->create(['cluster_id' => $survivor->id]);

        $this->expectException(QueryException::class);
        JobClusterMemberRecord::factory()->create([
            'cluster_id' => JobClusterRecord::factory()->create()->id,
            'source_listing_id' => $member->source_listing_id,
            'removed_at' => null,
        ]);
    }
}
