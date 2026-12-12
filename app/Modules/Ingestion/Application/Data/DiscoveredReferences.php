<?php

namespace App\Modules\Ingestion\Application\Data;

use App\Modules\Listings\Application\Data\TrackedListing;
use App\Modules\Sources\Application\Data\ListingReference;

/**
 * The in-scope references of one committed discovery page of a source that
 * needs a detail page for each listing, with what is already known about the
 * ones that are tracked (keyed by external id; untracked ids are absent).
 * Tracked references already got their discovery sighting; the planner decides
 * which of them need a detail fetch, within the budget.
 * Only IN-SCOPE references appear here: a listing that is out of scope never
 * gets a task, whatever its lifecycle status.
 */
final readonly class DiscoveredReferences
{
    /**
     * @param  list<ListingReference>  $references
     * @param  array<string, TrackedListing>  $tracked
     */
    public function __construct(
        public string $runId,
        public string $sourceId,
        public string $sourceCode,
        public array $references,
        public array $tracked,
        public FetchBudget $budget,
    ) {}
}
