<?php

namespace App\Modules\Listings\Application;

use App\Modules\Listings\Application\Contracts\ListingReadRepository;
use App\Modules\Listings\Application\Data\ListingInspectionFilters;
use App\Modules\Listings\Application\Data\ListingInspectionPage;
use App\Modules\Listings\Application\Data\ListingPageCriteria;
use App\Modules\Listings\Application\Data\ListingSummary;
use App\Modules\Listings\Application\Data\SalaryRangeSummary;
use App\Modules\Taxonomy\Application\Contracts\TaxonomyTermLookup;
use App\Modules\Taxonomy\Application\Data\TermRef;
use App\Modules\Taxonomy\Domain\TaxonomyType;

/**
 * Query service for paginated admin listing inspection with taxonomy term
 * resolution, keeping repository queries bounded to the page size asked for.
 */
final readonly class ListingInspectionQuery
{
    public const PER_PAGE = 50;

    public function __construct(
        private ListingReadRepository $listings,
        private TaxonomyTermLookup $terms,
    ) {}

    public function page(ListingInspectionFilters $filters, int $page = 1, int $perPage = self::PER_PAGE): ListingInspectionPage
    {
        $page = max(1, $page);
        $seniorityTermId = null;

        if ($filters->seniorityCode !== null && $filters->seniorityCode !== '') {
            $seniorityTermId = $this->terms->termId(TaxonomyType::Seniority, $filters->seniorityCode);

            if ($seniorityTermId === null) {
                return new ListingInspectionPage(
                    items: [],
                    page: $page,
                    perPage: $perPage,
                    hasMore: false,
                    total: 0,
                );
            }
        }

        $rawPage = $this->listings->paginate(
            criteria: new ListingPageCriteria(
                sourceId: $filters->sourceId,
                status: $filters->status,
                search: $filters->search,
                workMode: $filters->workMode,
                seniorityTermId: $seniorityTermId,
                hasSalary: $filters->hasSalary,
                sort: $filters->sort,
                direction: $filters->direction,
                sourceIdOrder: $filters->sourceIdOrder,
                excludedEmployerIds: $filters->excludedEmployerIds,
                scoreOwnerId: $filters->scoreOwnerId,
                minScore: $filters->minScore,
            ),
            page: $page,
            perPage: $perPage,
        );

        $termIds = $this->collectTermIds($rawPage->items);
        $resolvedTerms = $this->terms->termsByIds($termIds);

        $enriched = array_map(
            fn (ListingSummary $item): ListingSummary => $this->enrichSummary($item, $resolvedTerms),
            $rawPage->items,
        );

        return new ListingInspectionPage(
            items: $enriched,
            page: $rawPage->page,
            perPage: $rawPage->perPage,
            hasMore: $rawPage->hasMore,
            total: $rawPage->total,
        );
    }

    /**
     * @param  list<ListingSummary>  $items
     * @return list<string>
     */
    private function collectTermIds(array $items): array
    {
        $ids = [];

        foreach ($items as $item) {
            if ($item->seniorityTermId !== null) {
                $ids[] = $item->seniorityTermId;
            }

            foreach ($item->salaryRanges as $range) {
                if ($range->contractTermId !== null) {
                    $ids[] = $range->contractTermId;
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  array<string, TermRef>  $resolvedTerms
     */
    private function enrichSummary(ListingSummary $item, array $resolvedTerms): ListingSummary
    {
        $seniority = $item->seniorityTermId === null ? null : ($resolvedTerms[$item->seniorityTermId] ?? null);

        $salaries = array_map(
            static function (SalaryRangeSummary $range) use ($resolvedTerms): SalaryRangeSummary {
                $term = $range->contractTermId === null ? null : ($resolvedTerms[$range->contractTermId] ?? null);

                return new SalaryRangeSummary(
                    id: $range->id,
                    contractTermId: $range->contractTermId,
                    contractLabel: $range->contractLabel ?? $term?->displayName,
                    amountMinMinor: $range->amountMinMinor,
                    amountMaxMinor: $range->amountMaxMinor,
                    currency: $range->currency,
                    period: $range->period,
                    taxBasis: $range->taxBasis,
                    isExplicit: $range->isExplicit,
                );
            },
            $item->salaryRanges,
        );

        return new ListingSummary(
            id: $item->id,
            sourceId: $item->sourceId,
            externalId: $item->externalId,
            canonicalUrl: $item->canonicalUrl,
            lifecycleStatus: $item->lifecycleStatus,
            title: $item->title,
            employerName: $item->employerName,
            workMode: $item->workMode,
            seniorityTermId: $item->seniorityTermId,
            seniorityCode: $seniority?->code,
            seniorityName: $seniority?->displayName,
            locations: $item->locations,
            salaryRanges: $salaries,
            snapshotCount: $item->snapshotCount,
            firstSeenAt: $item->firstSeenAt,
            lastSeenAt: $item->lastSeenAt,
            missingRunCount: $item->missingRunCount,
            employerId: $item->employerId,
            publishedAt: $item->publishedAt,
        );
    }
}
