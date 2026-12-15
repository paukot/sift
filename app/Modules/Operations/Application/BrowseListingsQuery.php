<?php

namespace App\Modules\Operations\Application;

use App\Modules\Listings\Application\Data\ListingInspectionFilters;
use App\Modules\Listings\Application\Data\ListingSummary;
use App\Modules\Listings\Application\Data\SalaryRangeSummary;
use App\Modules\Listings\Application\ListingInspectionQuery;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Operations\Application\Data\FilterOption;
use App\Modules\Operations\Application\Data\ListingRowView;
use App\Modules\Operations\Application\Data\ListingsBrowseResult;
use App\Modules\Operations\Application\Data\SalaryView;
use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Sources\Application\Data\SourceOverview;
use App\Modules\Taxonomy\Application\Contracts\TaxonomyTermLookup;
use App\Modules\Taxonomy\Application\Data\TermRef;
use App\Modules\Taxonomy\Domain\TaxonomyType;

/**
 * Operations coordinator for browsing canonical listings across sources with
 * validated filters, source policy attribution, and taxonomy filter options.
 */
final readonly class BrowseListingsQuery
{
    public const LIFECYCLE_STATUSES = ['active', 'stale', 'removed'];

    public const WORK_MODES = ['remote', 'hybrid', 'onsite'];

    public function __construct(
        private ListingInspectionQuery $listings,
        private SourceCatalog $catalog,
        private TaxonomyTermLookup $terms,
    ) {}

    public function __invoke(
        ?string $sourceCode = null,
        ?string $status = null,
        ?string $search = null,
        ?string $workMode = null,
        ?string $seniority = null,
        ?bool $hasSalary = null,
        int $page = 1,
    ): ListingsBrowseResult {
        $allSources = $this->catalog->all();

        /** @var array<string, SourceOverview> $sourcesById */
        $sourcesById = [];
        /** @var array<string, SourceOverview> $sourcesByCode */
        $sourcesByCode = [];
        $sourceOptions = [];

        foreach ($allSources as $source) {
            $sourcesById[$source->id] = $source;
            $sourcesByCode[$source->code] = $source;
            $sourceOptions[] = new FilterOption($source->code, $source->name);
        }

        $seniorityOptions = array_map(
            static fn (TermRef $term): FilterOption => new FilterOption($term->code, $term->displayName),
            $this->terms->termsOfType(TaxonomyType::Seniority),
        );

        $sourceId = null;

        if ($sourceCode !== null && $sourceCode !== '') {
            if (! isset($sourcesByCode[$sourceCode])) {
                return new ListingsBrowseResult(
                    items: [],
                    page: max(1, $page),
                    perPage: ListingInspectionQuery::PER_PAGE,
                    hasMore: false,
                    sources: $sourceOptions,
                    seniorities: $seniorityOptions,
                );
            }

            $sourceId = $sourcesByCode[$sourceCode]->id;
        }

        $resultPage = $this->listings->page(
            filters: new ListingInspectionFilters(
                sourceId: $sourceId,
                status: $status === null || $status === '' ? null : LifecycleStatus::from($status),
                search: $search,
                workMode: $workMode === null || $workMode === '' ? null : ListingWorkMode::from($workMode),
                seniorityCode: $seniority,
                hasSalary: $hasSalary,
            ),
            page: $page,
        );

        $rows = array_map(
            static function (ListingSummary $item) use ($sourcesById): ListingRowView {
                $source = $sourcesById[$item->sourceId] ?? null;
                $terms = $source?->policy?->terms;

                return new ListingRowView(
                    id: $item->id,
                    sourceCode: $source->code ?? 'unknown',
                    sourceName: $source->name ?? 'Unknown source',
                    showSourceName: $terms->showSourceName ?? true,
                    linkBackRequired: $terms->linkBackRequired ?? true,
                    externalId: $item->externalId,
                    canonicalUrl: $item->canonicalUrl,
                    lifecycleStatus: $item->lifecycleStatus->value,
                    title: $item->title,
                    employerName: $item->employerName,
                    workMode: $item->workMode?->value,
                    seniorityCode: $item->seniorityCode,
                    seniorityName: $item->seniorityName,
                    locations: $item->locations,
                    salaryRanges: array_map(
                        static fn (SalaryRangeSummary $range): SalaryView => new SalaryView(
                            id: $range->id,
                            contractLabel: $range->contractLabel,
                            amountMinMinor: $range->amountMinMinor,
                            amountMaxMinor: $range->amountMaxMinor,
                            currency: $range->currency,
                            period: $range->period->value,
                            taxBasis: $range->taxBasis->value,
                            isExplicit: $range->isExplicit,
                        ),
                        $item->salaryRanges,
                    ),
                    snapshotCount: $item->snapshotCount,
                    firstSeenAt: $item->firstSeenAt,
                    lastSeenAt: $item->lastSeenAt,
                    missingRunCount: $item->missingRunCount,
                );
            },
            $resultPage->items,
        );

        return new ListingsBrowseResult(
            items: $rows,
            page: $resultPage->page,
            perPage: $resultPage->perPage,
            hasMore: $resultPage->hasMore,
            sources: $sourceOptions,
            seniorities: $seniorityOptions,
        );
    }
}
