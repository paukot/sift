<?php

namespace App\Modules\Matching\Application\Data;

use DateTimeImmutable;

/**
 * An evaluation as it was stored: the outcome, the component scores and every
 * reason with its evidence, in the form the explanation pages show. Reasons and
 * adjustments are the stored documents, not re-derived, so an explanation
 * always describes what was actually decided at the time.
 */
final readonly class StoredEvaluation
{
    /**
     * @param  list<array{component: string, maxPoints: int, permille: int, points: int}>  $components
     * @param  list<array<string, mixed>>  $adjustments
     * @param  list<array{code: string, severity: string, component: string|null, evidence: array<string, mixed>}>  $reasons
     */
    public function __construct(
        public string $id,
        public string $listingId,
        public string $snapshotId,
        public string $presetVersionId,
        public DateTimeImmutable $evaluatedAt,
        public bool $eligible,
        public int $score,
        public array $components,
        public array $adjustments,
        public array $reasons,
        public string $matcherVersion,
        public string $rankingVersion,
        public string $dictionaryVersion,
    ) {}
}
