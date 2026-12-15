<?php

namespace App\Modules\Matching\Application\Data;

use App\Modules\Matching\Domain\EvaluationResult;
use DateTimeImmutable;

/**
 * An evaluation ready to be stored. `inputHash` is its identity; the row is
 * written only when no evaluation with that hash exists.
 */
final readonly class NewEvaluation
{
    public function __construct(
        public string $id,
        public string $sourceListingId,
        public string $snapshotId,
        public ?string $clusterId,
        public string $presetVersionId,
        public DateTimeImmutable $evaluatedAt,
        public EvaluationResult $result,
        public string $dictionaryVersion,
        public string $inputHash,
        public DateTimeImmutable $createdAt,
    ) {}
}
