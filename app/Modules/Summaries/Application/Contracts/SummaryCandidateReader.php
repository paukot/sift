<?php

namespace App\Modules\Summaries\Application\Contracts;

/**
 * Finds listings worth summarizing on their own: live members of vacancies in
 * the feed of a user who has AI on, with a stored description and no work item
 * yet for their current snapshot under this release.
 */
interface SummaryCandidateReader
{
    /**
     * @param  array<string, int>  $policyVersionsBySourceId  permitted sources only
     * @param  list<string>  $excludedWorkflowStatuses
     * @return list<string> listing ids, best feed score first
     */
    public function listingIds(
        array $policyVersionsBySourceId,
        string $model,
        string $promptVersion,
        int $schemaVersion,
        array $excludedWorkflowStatuses,
        int $limit,
    ): array;
}
