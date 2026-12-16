<?php

namespace App\Modules\Deduplication\Application\Data;

use DateTimeImmutable;

final readonly class CandidateComparisonView
{
    /**
     * @param  list<array{code: string, score: int, maxScore: int, unknown: bool, status: string, detail: array<string, mixed>}>  $signals
     */
    public function __construct(
        public string $id,
        public int $score,
        public string $proposedDecision,
        public string $ruleVersion,
        public ?string $userDecision,
        public bool $agencyCapped,
        public string $employerCompatibility,
        public bool $employerCompatible,
        public array $signals,
        public CandidateSideView $left,
        public CandidateSideView $right,
        public WorkflowMergePreview $workflowPreview,
        public bool $canMerge,
        public ?string $staleReason,
        public DateTimeImmutable $createdAt,
        public ?string $matchKind = null,
    ) {}
}
