<?php

namespace App\Modules\Operations\Application;

use App\Modules\Ingestion\Application\Contracts\IngestionRunReader;
use App\Modules\Ingestion\Application\Contracts\QuarantinedRecordRepository;
use App\Modules\Ingestion\Application\Data\RecordedError;
use App\Modules\Ingestion\Application\Data\SourceRunOverview;
use App\Modules\Listings\Application\Contracts\ListingReadRepository;
use App\Modules\Listings\Application\Data\ListingStatusCounts;
use App\Modules\Operations\Application\Data\IngestionRunSummary;
use App\Modules\Operations\Application\Data\PolicySummary;
use App\Modules\Operations\Application\Data\RunErrorSummary;
use App\Modules\Operations\Application\Data\SourceDetail;
use App\Modules\Operations\Application\Data\SourceListingCounts;
use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Sources\Domain\AllowedPath;
use App\Modules\Sources\Domain\SourcePolicy;

/**
 * Query: one source with its policy, a page of its runs and its newest errors.
 * The page size is capped, so the history never loads in full.
 */
final readonly class SourceDetailQuery
{
    public const DEFAULT_RUNS_PER_PAGE = 25;

    public const MAX_RUNS_PER_PAGE = 100;

    private const ERROR_LIMIT = 20;

    public function __construct(
        private SourceCatalog $catalog,
        private IngestionRunReader $runs,
        private QuarantinedRecordRepository $quarantine,
        private ListingReadRepository $listings,
        private SourceHealthRowAssembler $assembler,
    ) {}

    /**
     * @throws SourceNotFound
     */
    public function __invoke(string $sourceCode, int $limit = self::DEFAULT_RUNS_PER_PAGE, ?string $cursor = null): SourceDetail
    {
        $source = $this->catalog->find($sourceCode) ?? throw SourceNotFound::withCode($sourceCode);
        $limit = max(1, min($limit, self::MAX_RUNS_PER_PAGE));

        $runOverview = $this->runs->overviewBySource([$source->id])[$source->id] ?? SourceRunOverview::empty();
        $quarantineCount = $this->quarantine->openCountsBySource([$source->id])[$source->id] ?? 0;
        $listingCounts = SourceListingCounts::fromListings(
            $this->listings->countsBySource([$source->id])[$source->id] ?? ListingStatusCounts::empty(),
        );
        $page = $this->runs->runsOfSource($source->id, $limit, $cursor);

        return new SourceDetail(
            source: $this->assembler->assemble(
                $source,
                $runOverview->activity,
                $runOverview->metrics,
                $quarantineCount,
                $listingCounts,
            ),
            policy: $source->policy === null ? null : $this->summarize($source->policy),
            runs: array_map(IngestionRunSummary::fromRun(...), $page->runs),
            nextRunsCursor: $page->nextCursor,
            previousRunsCursor: $page->previousCursor,
            runsPerPage: $limit,
            errors: array_map(
                static fn (RecordedError $error): RunErrorSummary => new RunErrorSummary(
                    runId: $error->runId,
                    failureCategory: $error->failureCategory,
                    code: $error->code,
                    message: $error->message,
                    retryable: $error->retryable,
                    listingReference: $error->listingReference,
                    occurredAt: $error->occurredAt,
                ),
                $this->runs->recentErrorsOfSource($source->id, self::ERROR_LIMIT),
            ),
        );
    }

    private function summarize(SourcePolicy $policy): PolicySummary
    {
        $terms = $policy->terms;

        return new PolicySummary(
            version: $policy->version,
            status: $terms->status->value,
            acquisitionMethod: $terms->acquisitionMethod,
            automatedAccessAllowed: $terms->permissions->automatedAccess,
            storeRawBodyAllowed: $terms->permissions->storeRawBody,
            storeDescriptionAllowed: $terms->permissions->storeDescription,
            thirdPartyAiAllowed: $terms->permissions->thirdPartyAi,
            requestsPerMinute: $terms->requestsPerMinute,
            maxConcurrency: $terms->maxConcurrency,
            allowedHosts: $terms->allowedHosts,
            allowedPaths: array_map(
                static fn (AllowedPath $path): string => $path->host.' '.$path->path,
                $terms->allowedPaths,
            ),
            forbiddenPaths: $terms->forbiddenPaths,
            linkBackRequired: $terms->linkBackRequired,
            showSourceName: $terms->showSourceName,
            effectiveFrom: $policy->effectiveFrom,
            robotsReviewedAt: $terms->robotsReviewedAt,
            termsReviewedAt: $terms->termsReviewedAt,
            nextReviewAt: $terms->nextReviewAt,
            reviewer: $terms->reviewer,
            decisionNotes: $terms->decisionNotes,
            pollingWindow: $terms->pollingWindow?->describe(),
        );
    }
}
