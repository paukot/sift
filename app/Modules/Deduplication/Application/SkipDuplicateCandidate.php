<?php

namespace App\Modules\Deduplication\Application;

use App\Modules\Deduplication\Application\Contracts\DedupCandidateRepository;
use App\Modules\Deduplication\Domain\CandidateUserDecision;
use App\Shared\Clock\Clock;

/**
 * Marks a review candidate as skipped so it leaves the active review queue
 * without recording a permanent SAME/DIFFERENT override.
 */
final readonly class SkipDuplicateCandidate
{
    public function __construct(
        private DedupCandidateRepository $candidates,
        private Clock $clock,
    ) {}

    public function __invoke(string $candidateId, string $userId): void
    {
        $candidate = $this->candidates->find($candidateId) ?? throw new CandidateNotFound("Candidate {$candidateId} was not found.");

        if ($candidate->userDecision !== null) {
            return;
        }

        $this->candidates->markDecided(
            candidateId: $candidate->id,
            decision: CandidateUserDecision::Skipped,
            userId: $userId,
            at: $this->clock->now()->toDateTimeImmutable(),
        );
    }
}
