<?php

namespace App\Modules\Operations\Application;

use App\Modules\Listings\Application\Data\ListingInspectionFilters;
use App\Modules\Listings\Application\Data\ListingSummary;
use App\Modules\Listings\Application\Data\SalaryRangeSummary;
use App\Modules\Listings\Application\ListingInspectionQuery;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ListingSortKey;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Listings\Domain\SortDirection;
use App\Modules\Matching\Application\Contracts\FeedMatchReader;
use App\Modules\Operations\Application\Data\FilterOption;
use App\Modules\Operations\Application\Data\ListingRowView;
use App\Modules\Operations\Application\Data\ListingsBrowseResult;
use App\Modules\Operations\Application\Data\SalaryView;
use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Sources\Application\Data\SourceOverview;
use App\Modules\Taxonomy\Application\Contracts\TaxonomyTermLookup;
use App\Modules\Taxonomy\Application\Data\TermRef;
use App\Modules\Taxonomy\Domain\TaxonomyType;
use App\Modules\Workflow\Application\Contracts\BlockedEmployers;

/**
 * Operations coordinator for browsing canonical listings across sources with
 * validated filters, source policy attribution, and taxonomy filter options.
 */
final readonly class BrowseListingsQuery
{
    public const LIFECYCLE_STATUSES = ['active', 'stale', 'removed'];

    public const WORK_MODES = ['remote', 'hybrid', 'onsite'];

    public const SORT_KEYS = ['title', 'source', 'status', 'salary', 'published', 'last_seen', 'score'];

    public const SORT_DIRECTIONS = ['asc', 'desc'];

    public function __construct(
        private ListingInspectionQuery $listings,
        private SourceCatalog $catalog,
        private TaxonomyTermLookup $terms,
        private BlockedEmployers $blocked,
        private FeedMatchReader $matches,
    ) {}

    /**
     * Without a sort key the most recently published listing comes first. A chosen key starts ascending.
     * Companies the viewer has blocked are left out unless $showBlocked is set. The score column is the viewer's, and
     * $minScore keeps only the listings their presets match with at least that score.
     */
    public function __invoke(
        ?string $sourceCode = null,
        ?string $status = null,
        ?string $search = null,
        ?string $workMode = null,
        ?string $seniority = null,
        ?bool $hasSalary = null,
        int $page = 1,
        ?string $sort = null,
        ?string $direction = null,
        ?string $viewerId = null,
        bool $showBlocked = false,
        ?int $minScore = null,
    ): ListingsBrowseResult {
        $allSources = $this->catalog->all();
        $sortKey = $sort === null ? ListingSortKey::Published : ListingSortKey::from($sort);
        $sortDirection = $direction === null
            ? ($sort === null ? SortDirection::Desc : SortDirection::Asc)
            : SortDirection::from($direction);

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
                    sort: $sortKey->value,
                    direction: $sortDirection->value,
                );
            }

            $sourceId = $sourcesByCode[$sourceCode]->id;
        }

        $sourcesByName = $allSources;
        usort($sourcesByName, static fn (SourceOverview $a, SourceOverview $b): int => [mb_strtolower($a->name), $a->code] <=> [mb_strtolower($b->name), $b->code]);

        $blockIds = $viewerId === null ? [] : $this->blocked->blockIdsByEmployerId($viewerId);

        $resultPage = $this->listings->page(
            filters: new ListingInspectionFilters(
                sourceId: $sourceId,
                status: $status === null || $status === '' ? null : LifecycleStatus::from($status),
                search: $search,
                workMode: $workMode === null || $workMode === '' ? null : ListingWorkMode::from($workMode),
                seniorityCode: $seniority,
                hasSalary: $hasSalary,
                sort: $sortKey,
                direction: $sortDirection,
                sourceIdOrder: array_map(static fn (SourceOverview $source): string => $source->id, $sourcesByName),
                excludedEmployerIds: $showBlocked ? [] : array_keys($blockIds),
                scoreOwnerId: $viewerId,
                minScore: $minScore,
            ),
            page: $page,
        );

        $scores = $viewerId === null ? [] : $this->bestScores(array_map(static fn (ListingSummary $item): string => $item->id, $resultPage->items), $viewerId);

        $rows = array_map(
            static function (ListingSummary $item) use ($sourcesById, $blockIds, $scores): ListingRowView {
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
                    employerId: $item->employerId,
                    blockId: $item->employerId === null ? null : ($blockIds[$item->employerId] ?? null),
                    publishedAt: $item->publishedAt,
                    score: $scores[$item->id] ?? null,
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
            sort: $sortKey->value,
            direction: $sortDirection->value,
        );
    }

    /**
     * The viewer's highest current match score per listing; a listing no preset of theirs matches has none.
     *
     * @param  list<string>  $listingIds
     * @return array<string, int>
     */
    private function bestScores(array $listingIds, string $viewerId): array
    {
        $best = [];

        foreach ($this->matches->currentMatches($listingIds) as $clusterMatch) {
            if ($clusterMatch->ownerUserId !== $viewerId) {
                continue;
            }

            $listingId = $clusterMatch->match->listingId;
            $best[$listingId] = max($best[$listingId] ?? 0, $clusterMatch->match->score);
        }

        return $best;
    }
}
