<?php

namespace App\Modules\Deduplication\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Deduplication\Application\Contracts\DedupCandidateRepository;
use App\Modules\Deduplication\Application\Data\MergeOutcome;
use App\Modules\Deduplication\Domain\CandidateUserDecision;
use App\Modules\Deduplication\Domain\MergeOrigin;
use App\Modules\Deduplication\Domain\OverrideKind;
use App\Modules\Workflow\Application\Contracts\ClusterWorkflowReconciler;

/**
 * Confirms a review-band candidate pair as the same vacancy: merges their
 * clusters (checking staleness and workflow preference) and records a SAME
 * override with the prior evidence.
 */
final readonly class ConfirmDuplicateSame
{
    public function __construct(
        private DedupCandidateRepository $candidates,
        private ClusterRepository $clusters,
        private ClusterWorkflowReconciler $workflowReconciler,
        private MergeClusters $mergeClusters,
        private RecordPairOverride $recordOverride,
    ) {}

    public function __invoke(string $candidateId, string $userId, ?string $reason = null): MergeOutcome
    {
        $candidate = $this->candidates->find($candidateId) ?? throw new CandidateNotFound("Candidate {$candidateId} was not found.");

        if ($candidate->userDecision === CandidateUserDecision::Different) {
            throw new DeduplicationRejected('This candidate pair has already been marked as different.');
        }

        $clusterLeft = $this->clusters->clusterIdOfListing($candidate->pair->leftListingId);
        $clusterRight = $this->clusters->clusterIdOfListing($candidate->pair->rightListingId);

        if ($clusterLeft === null || $clusterRight === null) {
            throw new DeduplicationRejected('Candidate is stale: one of the listings has no cluster.');
        }

        if ($clusterLeft === $clusterRight) {
            if ($candidate->userDecision === CandidateUserDecision::Same) {
                return new MergeOutcome($clusterLeft, $clusterRight, [], false);
            }

            throw new DeduplicationRejected('Candidate is stale: these listings are already in the same vacancy cluster.');
        }

        if ($candidate->userDecision === CandidateUserDecision::Same) {
            throw new DeduplicationRejected('Candidate is stale: this candidate was already confirmed.');
        }

        $preferred = $this->workflowReconciler->preferredSurvivor($clusterLeft, $clusterRight);

        if ($preferred !== null) {
            [$survivor, $absorbed] = $preferred === $clusterRight
                ? [$clusterRight, $clusterLeft]
                : [$clusterLeft, $clusterRight];
        } else {
            $leftSummary = $this->clusters->find($clusterLeft);
            $rightSummary = $this->clusters->find($clusterRight);
            $leftCount = count($this->clusters->memberListingIds($clusterLeft));
            $rightCount = count($this->clusters->memberListingIds($clusterRight));

            if ($leftCount !== $rightCount) {
                [$survivor, $absorbed] = $leftCount > $rightCount ? [$clusterLeft, $clusterRight] : [$clusterRight, $clusterLeft];
            } elseif ($leftSummary !== null && $rightSummary !== null && $leftSummary->firstSeenAt != $rightSummary->firstSeenAt) {
                [$survivor, $absorbed] = $leftSummary->firstSeenAt < $rightSummary->firstSeenAt ? [$clusterLeft, $clusterRight] : [$clusterRight, $clusterLeft];
            } else {
                [$survivor, $absorbed] = strcmp($clusterLeft, $clusterRight) <= 0 ? [$clusterLeft, $clusterRight] : [$clusterRight, $clusterLeft];
            }
        }

        $trimmedReason = $reason === null || trim($reason) === ''
            ? 'Confirmed same vacancy in duplicate review.'
            : trim($reason);

        $outcome = ($this->mergeClusters)(
            survivorClusterId: $survivor,
            absorbedClusterId: $absorbed,
            origin: MergeOrigin::SuggestedConfirmed,
            reason: $trimmedReason,
            userId: $userId,
            score: $candidate->score,
            evidence: $candidate->evidence,
            candidateId: $candidate->id,
            expectedPair: $candidate->pair,
        );

        ($this->recordOverride)(
            pair: $candidate->pair,
            kind: OverrideKind::Same,
            userId: $userId,
            reason: $trimmedReason,
            priorEvidence: $candidate->evidence,
            candidateId: $candidate->id,
        );

        return $outcome;
    }
}
