<?php

namespace App\Modules\Matching\Application\Data;

/**
 * What one evaluation run did: rows written, evaluations that already existed
 * (a duplicate delivery or a repeat), and snapshots that were not evaluated
 * (unknown, superseded by a newer snapshot, or no active preset to run).
 */
final readonly class EvaluationOutcome
{
    public function __construct(
        public int $created,
        public int $duplicates,
        public int $skipped,
    ) {}

    public function plus(self $other): self
    {
        return new self(
            $this->created + $other->created,
            $this->duplicates + $other->duplicates,
            $this->skipped + $other->skipped,
        );
    }
}
