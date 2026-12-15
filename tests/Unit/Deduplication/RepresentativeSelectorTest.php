<?php

namespace Tests\Unit\Deduplication;

use App\Modules\Deduplication\Domain\ClusterStatus;
use App\Modules\Deduplication\Domain\RepresentativeCandidate;
use App\Modules\Deduplication\Domain\RepresentativeSelector;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class RepresentativeSelectorTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    private function candidate(string $id, array $overrides = []): RepresentativeCandidate
    {
        return new RepresentativeCandidate(...[
            'listingId' => $id,
            'lifecycleRank' => RepresentativeSelector::LIFECYCLE_ACTIVE,
            'employerRank' => RepresentativeSelector::EMPLOYER_UNKNOWN,
            'completeness' => 5,
            'changedAt' => new DateTimeImmutable('2026-12-10 12:00:00+00:00'),
            'sourcePriority' => 10,
            ...$overrides,
        ]);
    }

    /**
     * @param  list<RepresentativeCandidate>  $candidates
     */
    private function winner(array $candidates): string
    {
        return (new RepresentativeSelector)->select($candidates);
    }

    public function test_a_single_member_is_its_own_representative(): void
    {
        $this->assertSame('a', $this->winner([$this->candidate('a')]));
    }

    public function test_an_empty_cluster_has_no_representative(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->winner([]);
    }

    public function test_an_active_listing_beats_a_stale_one_and_a_stale_one_beats_a_removed_one(): void
    {
        $this->assertSame('b', $this->winner([
            $this->candidate('a', ['lifecycleRank' => RepresentativeSelector::LIFECYCLE_STALE, 'completeness' => 9]),
            $this->candidate('b', ['lifecycleRank' => RepresentativeSelector::LIFECYCLE_ACTIVE]),
        ]));
        $this->assertSame('b', $this->winner([
            $this->candidate('a', ['lifecycleRank' => RepresentativeSelector::LIFECYCLE_REMOVED, 'completeness' => 9]),
            $this->candidate('b', ['lifecycleRank' => RepresentativeSelector::LIFECYCLE_STALE]),
        ]));
    }

    public function test_a_direct_employer_beats_an_unknown_one_and_an_unknown_one_beats_an_agency(): void
    {
        $this->assertSame('b', $this->winner([
            $this->candidate('a', ['employerRank' => RepresentativeSelector::EMPLOYER_AGENCY, 'completeness' => 9]),
            $this->candidate('b', ['employerRank' => RepresentativeSelector::EMPLOYER_UNKNOWN]),
        ]));
        $this->assertSame('b', $this->winner([
            $this->candidate('a', ['employerRank' => RepresentativeSelector::EMPLOYER_UNKNOWN, 'completeness' => 9]),
            $this->candidate('b', ['employerRank' => RepresentativeSelector::EMPLOYER_DIRECT]),
        ]));
    }

    public function test_more_complete_data_wins_when_lifecycle_and_employer_tie(): void
    {
        $this->assertSame('b', $this->winner([
            $this->candidate('a', ['completeness' => 4, 'changedAt' => new DateTimeImmutable('2026-12-14 00:00:00+00:00')]),
            $this->candidate('b', ['completeness' => 7]),
        ]));
    }

    public function test_the_newer_material_change_wins_when_completeness_ties(): void
    {
        $this->assertSame('b', $this->winner([
            $this->candidate('a', ['sourcePriority' => 1]),
            $this->candidate('b', ['changedAt' => new DateTimeImmutable('2026-12-11 12:00:00+00:00')]),
        ]));
    }

    public function test_the_lower_source_priority_number_wins_when_the_data_ties(): void
    {
        $this->assertSame('b', $this->winner([
            $this->candidate('a', ['sourcePriority' => 5]),
            $this->candidate('b', ['sourcePriority' => 2]),
        ]));
    }

    public function test_the_smaller_listing_id_breaks_a_complete_tie_in_any_input_order(): void
    {
        $candidates = [$this->candidate('c'), $this->candidate('a'), $this->candidate('b')];

        $this->assertSame('a', $this->winner($candidates));
        $this->assertSame('a', $this->winner(array_reverse($candidates)));
    }

    public function test_a_cluster_is_active_while_any_member_is_live(): void
    {
        $this->assertSame(ClusterStatus::Active, ClusterStatus::forMembers(true));
        $this->assertSame(ClusterStatus::Closed, ClusterStatus::forMembers(false));
    }
}
