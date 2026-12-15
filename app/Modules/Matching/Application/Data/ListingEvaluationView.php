<?php

namespace App\Modules\Matching\Application\Data;

/**
 * The stored evaluation of one listing of the cluster under one preset
 * version. `decidedFeed` marks the evaluation that put the cluster in the
 * user's feed.
 */
final readonly class ListingEvaluationView
{
    public function __construct(
        public StoredEvaluation $evaluation,
        public string $sourceName,
        public bool $isRepresentative,
        public bool $decidedFeed,
    ) {}
}
