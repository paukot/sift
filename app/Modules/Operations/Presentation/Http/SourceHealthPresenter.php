<?php

namespace App\Modules\Operations\Presentation\Http;

use App\Modules\Operations\Application\Data\HealthCounts;
use App\Modules\Operations\Application\Data\IngestionRunSummary;
use App\Modules\Operations\Application\Data\PolicySummary;
use App\Modules\Operations\Application\Data\RunErrorSummary;
use App\Modules\Operations\Application\Data\SourceDetail;
use App\Modules\Operations\Application\Data\SourceHealthRow;
use App\Modules\Operations\Application\Data\SourceListingCounts;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Turns operations read models into the props the React pages declare in
 * resources/js/contracts/pages.ts. Times are UTC ISO 8601 strings; the page
 * shows them in the owner's timezone. URLs come from named routes.
 */
final class SourceHealthPresenter
{
    /**
     * @return array<string, int>
     */
    public function counts(HealthCounts $counts): array
    {
        return [
            'total' => $counts->total,
            'healthy' => $counts->healthy,
            'degraded' => $counts->degraded,
            'blocked' => $counts->blocked,
            'disabled' => $counts->disabled,
            'neverRun' => $counts->neverRun,
        ];
    }

    /**
     * @return array<string, int>
     */
    public function listingCounts(?SourceListingCounts $counts): array
    {
        $resolved = $counts ?? SourceListingCounts::empty();

        return [
            'total' => $resolved->total,
            'active' => $resolved->active,
            'stale' => $resolved->stale,
            'removed' => $resolved->removed,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function row(SourceHealthRow $row): array
    {
        $parameters = ['sourceCode' => $row->code];

        return [
            'code' => $row->code,
            'name' => $row->name,
            'baseUrl' => $row->baseUrl,
            'enabled' => $row->enabled,
            'state' => $row->state,
            'stateReason' => $row->stateReason,
            'policy' => $row->policyStatus === null ? null : [
                'status' => $row->policyStatus,
                'version' => $row->policyVersion,
                'reviewState' => $row->policyReviewState,
                'nextReviewAt' => $this->time($row->policyNextReviewAt),
            ],
            'lastAttemptedRun' => $row->lastAttemptedRun === null ? null : $this->run($row->lastAttemptedRun),
            'lastSucceededAt' => $this->time($row->lastSucceededAt),
            'incidentOpen' => $row->incidentOpen,
            'enable' => ['allowed' => $row->enableBlockedReason === null, 'reason' => $row->enableBlockedReason],
            'run' => [
                'allowed' => $row->runBlockedReason === null,
                'reason' => $row->runBlockedReason,
                'availableAt' => $this->time($row->runAvailableAt),
            ],
            'pollingWindow' => $row->pollingWindow === null ? null : [
                'description' => $row->pollingWindow->description,
                'open' => $row->pollingWindow->open,
                'nextOpeningAt' => $this->time($row->pollingWindow->nextOpeningAt),
            ],
            'circuit' => $row->circuit === null ? null : [
                'state' => $row->circuit->state,
                'reason' => $row->circuit->reason,
                'openedAt' => $this->time($row->circuit->openedAt),
                'cooldownEndsAt' => $this->time($row->circuit->cooldownEndsAt),
                'manualResetRequired' => $row->circuit->manualResetRequired,
                'resetAllowed' => $row->circuit->resetAllowed,
            ],
            'metrics' => $row->metrics === null ? null : [
                'recentRunsTotal' => $row->metrics->recentRunsTotal,
                'recentRunsSucceeded' => $row->metrics->recentRunsSucceeded,
                'recentParseFailures' => $row->metrics->recentParseFailures,
                'openQuarantineCount' => $row->metrics->openQuarantineCount,
                'lastCompleteRunAt' => $this->time($row->metrics->lastCompleteRunAt),
            ],
            'listingCounts' => $this->listingCounts($row->listingCounts),
            'urls' => [
                'show' => route('operations.sources.show', $parameters, false),
                'enabled' => route('operations.sources.enabled.update', $parameters, false),
                'run' => route('operations.sources.runs.store', $parameters, false),
                'resetCircuit' => route('operations.sources.circuit.reset', $parameters, false),
                'listings' => route('listings.index', ['source' => $row->code], false),
                'quarantine' => route('operations.quarantine.index', ['source' => $row->code], false),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function run(IngestionRunSummary $run): array
    {
        return [
            'id' => $run->id,
            'status' => $run->status,
            'trigger' => $run->trigger,
            'inProgress' => $run->inProgress,
            'adapterVersion' => $run->adapterVersion,
            'correlationId' => $run->correlationId,
            'createdAt' => $this->time($run->createdAt),
            'startedAt' => $this->time($run->startedAt),
            'finishedAt' => $this->time($run->finishedAt),
            'counts' => [
                'requests' => $run->requests,
                'discovered' => $run->discovered,
                'created' => $run->created,
                'changed' => $run->changed,
                'unchanged' => $run->unchanged,
                'missing' => $run->missing,
                'errors' => $run->errors,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(SourceDetail $detail): array
    {
        $code = $detail->source->code;

        return [
            'source' => $this->row($detail->source),
            'policy' => $detail->policy === null ? null : $this->policy($detail->policy),
            'runs' => [
                'items' => array_map($this->run(...), $detail->runs),
                'perPage' => $detail->runsPerPage,
                'firstUrl' => $this->pageUrl($code, null, $detail->runsPerPage),
                'previousUrl' => $detail->previousRunsCursor === null ? null : $this->pageUrl($code, $detail->previousRunsCursor, $detail->runsPerPage),
                'nextUrl' => $detail->nextRunsCursor === null ? null : $this->pageUrl($code, $detail->nextRunsCursor, $detail->runsPerPage),
            ],
            'recentErrors' => array_map($this->error(...), $detail->errors),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function policy(PolicySummary $policy): array
    {
        return [
            'version' => $policy->version,
            'status' => $policy->status,
            'acquisitionMethod' => $policy->acquisitionMethod,
            'automatedAccessAllowed' => $policy->automatedAccessAllowed,
            'storeRawBodyAllowed' => $policy->storeRawBodyAllowed,
            'storeDescriptionAllowed' => $policy->storeDescriptionAllowed,
            'thirdPartyAiAllowed' => $policy->thirdPartyAiAllowed,
            'requestsPerMinute' => $policy->requestsPerMinute,
            'maxConcurrency' => $policy->maxConcurrency,
            'pollingWindow' => $policy->pollingWindow,
            'allowedHosts' => $policy->allowedHosts,
            'allowedPaths' => $policy->allowedPaths,
            'forbiddenPaths' => $policy->forbiddenPaths,
            'linkBackRequired' => $policy->linkBackRequired,
            'showSourceName' => $policy->showSourceName,
            'effectiveFrom' => $this->time($policy->effectiveFrom),
            'robotsReviewedAt' => $this->time($policy->robotsReviewedAt),
            'termsReviewedAt' => $this->time($policy->termsReviewedAt),
            'nextReviewAt' => $this->time($policy->nextReviewAt),
            'reviewer' => $policy->reviewer,
            'decisionNotes' => $policy->decisionNotes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function error(RunErrorSummary $error): array
    {
        return [
            'runId' => $error->runId,
            'failureCategory' => $error->failureCategory,
            'code' => $error->code,
            'message' => $error->message,
            'retryable' => $error->retryable,
            'listingReference' => $error->listingReference,
            'occurredAt' => $this->time($error->occurredAt),
        ];
    }

    private function pageUrl(string $code, ?string $cursor, int $limit): string
    {
        return route('operations.sources.show', array_filter([
            'sourceCode' => $code,
            'cursor' => $cursor,
            'limit' => $limit,
        ], static fn (mixed $value): bool => $value !== null), false);
    }

    private function time(?DateTimeImmutable $moment): ?string
    {
        return $moment?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
