<?php

namespace App\Modules\Deduplication\Application\Contracts;

use App\Modules\Deduplication\Application\Data\CandidateCursorPage;
use App\Modules\Deduplication\Application\Data\DedupCandidate;
use App\Modules\Deduplication\Application\Data\NewDedupCandidate;
use App\Modules\Deduplication\Domain\CandidateUserDecision;
use App\Modules\Deduplication\Domain\ListingPair;
use DateTimeImmutable;

interface DedupCandidateRepository
{
    public function find(string $candidateId): ?DedupCandidate;

    /**
     * Inserts the scored pair when `(left_listing_id, right_listing_id, rule_version, input_hash)`
     * does not yet exist. Returns true when inserted, false on conflict.
     */
    public function insertIfAbsent(NewDedupCandidate $candidate, DateTimeImmutable $at): bool;

    public function markDecided(string $candidateId, CandidateUserDecision $decision, string $userId, DateTimeImmutable $at): void;

    public function markOpenCandidatesForPair(ListingPair $pair, CandidateUserDecision $decision, string $userId, DateTimeImmutable $at): int;

    /**
     * @return list<DedupCandidate>
     */
    public function openReviewCandidatesForListing(string $listingId): array;

    /**
     * Keyset-paginated open review candidates ordered by score descending, id ascending.
     */
    public function openReviewPage(?string $cursor = null, int $limit = 25): CandidateCursorPage;

    /**
     * @return array{open_review: int, automatic: int, decided_same: int, decided_different: int, skipped: int}
     */
    public function counts(): array;
}
