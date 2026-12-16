<?php

namespace App\Modules\Deduplication\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Deduplication\Application\Contracts\DedupCandidateRepository;
use App\Modules\Deduplication\Application\Data\CandidateComparisonView;
use App\Modules\Deduplication\Application\Data\CandidateSideView;
use App\Modules\Deduplication\Application\Data\WorkflowMergePreview;
use App\Modules\Deduplication\Domain\CandidateUserDecision;
use App\Modules\Listings\Application\Data\ListingDetail;
use App\Modules\Listings\Application\Data\SalaryRangeSummary;
use App\Modules\Listings\Application\ListingDetailQuery;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Sources\Application\Data\SourceOverview;
use App\Modules\Workflow\Application\Contracts\ClusterWorkflowReconciler;
use App\Modules\Workflow\Application\Data\JobWorkflowView;
use App\Modules\Workflow\Application\TagJob;
use App\Modules\Workflow\Application\ViewJobWorkflow;
use App\Shared\Presentation\DisplayText;

/**
 * Loads both vacancies of a candidate pair with stored similarity signal
 * evidence and a preview of how merging would reconcile each user's workflow.
 */
final readonly class InspectDuplicateCandidate
{
    public function __construct(
        private DedupCandidateRepository $candidates,
        private ListingDetailQuery $listings,
        private ClusterRepository $clusters,
        private SourceCatalog $sources,
        private ViewJobWorkflow $workflow,
        private ClusterWorkflowReconciler $workflowReconciler,
    ) {}

    /**
     * @throws CandidateNotFound
     */
    public function __invoke(string $candidateId, string $userId): CandidateComparisonView
    {
        $candidate = $this->candidates->find($candidateId) ?? throw new CandidateNotFound("Candidate {$candidateId} was not found.");

        $leftDetail = $this->listings->find($candidate->pair->leftListingId) ?? throw new CandidateNotFound('Left listing was not found.');
        $rightDetail = $this->listings->find($candidate->pair->rightListingId) ?? throw new CandidateNotFound('Right listing was not found.');

        $sourcesById = [];

        foreach ($this->sources->all() as $source) {
            $sourcesById[$source->id] = $source;
        }

        $leftClusterId = $this->clusters->clusterIdOfListing($leftDetail->id);
        $rightClusterId = $this->clusters->clusterIdOfListing($rightDetail->id);

        $leftWorkflow = $leftClusterId === null ? null : ($this->workflow)($userId, $leftClusterId);
        $rightWorkflow = $rightClusterId === null ? null : ($this->workflow)($userId, $rightClusterId);

        $leftSide = $this->side($leftDetail, $leftClusterId, $sourcesById[$leftDetail->sourceId] ?? null, $leftWorkflow);
        $rightSide = $this->side($rightDetail, $rightClusterId, $sourcesById[$rightDetail->sourceId] ?? null, $rightWorkflow);

        [$canMerge, $staleReason] = $this->staleness($candidate->userDecision, $leftClusterId, $rightClusterId);
        $preview = $this->workflowPreview($leftClusterId, $rightClusterId, $leftWorkflow, $rightWorkflow);

        $evidence = $candidate->evidence;
        $signals = $this->signals(is_array($evidence['signals'] ?? null) ? $evidence['signals'] : []);

        return new CandidateComparisonView(
            id: $candidate->id,
            score: $candidate->score,
            proposedDecision: $candidate->proposedDecision->value,
            ruleVersion: $candidate->ruleVersion,
            userDecision: $candidate->userDecision?->value,
            agencyCapped: (bool) ($evidence['agencyCapped'] ?? false),
            employerCompatibility: is_string($evidence['employerCompatibility'] ?? null) ? $evidence['employerCompatibility'] : 'unknown',
            employerCompatible: (bool) ($evidence['employerCompatible'] ?? false),
            signals: $signals,
            left: $leftSide,
            right: $rightSide,
            workflowPreview: $preview,
            canMerge: $canMerge && ! $preview->tagCapExceeded,
            staleReason: $preview->tagCapExceeded ? $preview->summary : $staleReason,
            createdAt: $candidate->createdAt,
            matchKind: is_string($evidence['matchKind'] ?? null) ? $evidence['matchKind'] : null,
        );
    }

    private function side(
        ListingDetail $detail,
        ?string $clusterId,
        ?SourceOverview $source,
        ?JobWorkflowView $workflow,
    ): CandidateSideView {
        $snapshot = $detail->currentSnapshot;
        $salaries = array_map(static fn (SalaryRangeSummary $range): array => [
            'formatted' => DisplayText::salary(
                $range->amountMinMinor,
                $range->amountMaxMinor,
                $range->currency,
                $range->period->value,
                $range->taxBasis->value,
            ),
            'contractLabel' => $range->contractLabel,
            'isExplicit' => $range->isExplicit,
        ], $snapshot->salaryRanges ?? []);

        return new CandidateSideView(
            listingId: $detail->id,
            clusterId: $clusterId,
            title: $snapshot === null ? '(No title)' : $snapshot->title,
            employerName: $detail->employer?->canonicalName,
            employerIsAgency: $detail->employer?->isAgency,
            sourceCode: $source->code ?? 'unknown',
            sourceName: $source->name ?? 'Unknown source',
            showSourceName: $source->policy->terms->showSourceName ?? true,
            canonicalUrl: $detail->canonicalUrl,
            lifecycleStatus: $detail->lifecycleStatus->value,
            isLive: $detail->lifecycleStatus !== LifecycleStatus::Removed,
            workMode: $snapshot?->workMode?->value,
            locations: $snapshot->locations ?? [],
            salaries: $salaries,
            publishedAt: $detail->publishedAt,
            firstSeenAt: $detail->firstSeenAt,
            workflowStatus: $workflow?->state?->status->value ?? 'new',
            noteCount: count($workflow->notes ?? []),
            tagCount: count($workflow->tags ?? []),
            followUpOn: $workflow?->state?->followUpOn?->format('Y-m-d'),
        );
    }

    /**
     * @return array{0: bool, 1: ?string}
     */
    private function staleness(?CandidateUserDecision $decision, ?string $leftClusterId, ?string $rightClusterId): array
    {
        if ($decision === CandidateUserDecision::Same) {
            return [false, 'This candidate pair has already been confirmed as the same vacancy.'];
        }

        if ($decision === CandidateUserDecision::Different) {
            return [false, 'This candidate pair has already been marked as different vacancies.'];
        }

        if ($leftClusterId === null || $rightClusterId === null) {
            return [false, 'One of the listings does not belong to a cluster yet.'];
        }

        if ($leftClusterId === $rightClusterId) {
            return [false, 'These listings are already in the same vacancy cluster.'];
        }

        return [true, null];
    }

    private function workflowPreview(
        ?string $leftClusterId,
        ?string $rightClusterId,
        ?JobWorkflowView $leftWorkflow,
        ?JobWorkflowView $rightWorkflow,
    ): WorkflowMergePreview {
        if ($leftClusterId === null || $rightClusterId === null || $leftClusterId === $rightClusterId) {
            return new WorkflowMergePreview(
                survivorSide: null,
                survivorClusterId: $leftClusterId,
                absorbedClusterId: $rightClusterId,
                resultingStatus: $leftWorkflow?->state?->status->value ?? 'new',
                combinedNoteCount: count($leftWorkflow->notes ?? []),
                combinedTagCount: count($leftWorkflow->tags ?? []),
                tagCapExceeded: false,
                earliestFollowUpOn: $leftWorkflow?->state?->followUpOn?->format('Y-m-d'),
                summary: 'No workflow changes needed.',
            );
        }

        $preferred = $this->workflowReconciler->preferredSurvivor($leftClusterId, $rightClusterId);
        $survivorSide = $preferred === $rightClusterId ? 'right' : 'left';
        $survivorClusterId = $survivorSide === 'right' ? $rightClusterId : $leftClusterId;
        $absorbedClusterId = $survivorSide === 'right' ? $leftClusterId : $rightClusterId;
        $survivorWf = $survivorSide === 'right' ? $rightWorkflow : $leftWorkflow;
        $absorbedWf = $survivorSide === 'right' ? $leftWorkflow : $rightWorkflow;

        $resultingStatus = $survivorWf?->state?->status->value
            ?? $absorbedWf?->state?->status->value
            ?? 'new';

        $notesCount = count($survivorWf->notes ?? []) + count($absorbedWf->notes ?? []);

        $unionTags = [];

        foreach ($survivorWf->tags ?? [] as $tag) {
            $unionTags[$tag->id] = true;
        }

        foreach ($absorbedWf->tags ?? [] as $tag) {
            $unionTags[$tag->id] = true;
        }

        $tagCount = count($unionTags);
        $tagCapExceeded = $tagCount > TagJob::MAX_TAGS_PER_VACANCY;

        $followA = $survivorWf?->state?->followUpOn?->format('Y-m-d');
        $followB = $absorbedWf?->state?->followUpOn?->format('Y-m-d');
        $earliestFollowUp = $followA;

        if ($followB !== null && ($earliestFollowUp === null || $followB < $earliestFollowUp)) {
            $earliestFollowUp = $followB;
        }

        if ($tagCapExceeded) {
            $summary = sprintf(
                'Cannot merge yet: combining tags produces %d unique tags (limit is %d). Remove %d tag(s) first.',
                $tagCount,
                TagJob::MAX_TAGS_PER_VACANCY,
                $tagCount - TagJob::MAX_TAGS_PER_VACANCY,
            );
        } elseif ($survivorWf?->state === null && $absorbedWf?->state === null && $notesCount === 0 && $tagCount === 0) {
            $summary = 'Neither vacancy has personal workflow state, notes or tags; merged vacancy starts as new.';
        } else {
            $summary = sprintf(
                'The %s vacancy survives with status "%s". %d note(s) and %d tag(s) will be kept together, and timeline events remain visible.',
                $survivorSide,
                $resultingStatus,
                $notesCount,
                $tagCount,
            );
        }

        return new WorkflowMergePreview(
            survivorSide: $survivorSide,
            survivorClusterId: $survivorClusterId,
            absorbedClusterId: $absorbedClusterId,
            resultingStatus: $resultingStatus,
            combinedNoteCount: $notesCount,
            combinedTagCount: $tagCount,
            tagCapExceeded: $tagCapExceeded,
            earliestFollowUpOn: $earliestFollowUp,
            summary: $summary,
        );
    }

    /**
     * @param  array<mixed>  $rawSignals
     * @return list<array{code: string, score: int, maxScore: int, unknown: bool, status: string, detail: array<string, mixed>}>
     */
    private function signals(array $rawSignals): array
    {
        $signals = [];

        foreach ($rawSignals as $raw) {
            if (! is_array($raw)) {
                continue;
            }

            $detail = [];

            if (is_array($raw['detail'] ?? null)) {
                foreach ($raw['detail'] as $k => $v) {
                    $detail[(string) $k] = $v;
                }
            }

            $signals[] = [
                'code' => is_string($raw['code'] ?? null) ? $raw['code'] : 'unknown',
                'score' => is_int($raw['score'] ?? null) ? $raw['score'] : 0,
                'maxScore' => is_int($raw['maxScore'] ?? null) ? $raw['maxScore'] : 0,
                'unknown' => (bool) ($raw['unknown'] ?? false),
                'status' => is_string($raw['status'] ?? null) ? $raw['status'] : 'unknown',
                'detail' => $detail,
            ];
        }

        return $signals;
    }
}
