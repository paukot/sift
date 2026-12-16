<?php

namespace App\Modules\Deduplication\Application;

use App\Modules\Deduplication\Application\Contracts\DedupCandidateRepository;
use App\Modules\Deduplication\Application\Data\DedupOverride;
use App\Modules\Deduplication\Domain\OverrideKind;

/**
 * Rejects a review-band candidate pair and records a permanent DIFFERENT
 * override with the prior similarity evidence so automation never merges them.
 */
final readonly class RejectDuplicatePair
{
    public function __construct(
        private DedupCandidateRepository $candidates,
        private RecordPairOverride $recordOverride,
    ) {}

    public function __invoke(string $candidateId, string $userId, string $reason): DedupOverride
    {
        $candidate = $this->candidates->find($candidateId) ?? throw new CandidateNotFound("Candidate {$candidateId} was not found.");

        return ($this->recordOverride)(
            pair: $candidate->pair,
            kind: OverrideKind::Different,
            userId: $userId,
            reason: $reason,
            priorEvidence: $candidate->evidence,
            candidateId: $candidate->id,
        );
    }
}
