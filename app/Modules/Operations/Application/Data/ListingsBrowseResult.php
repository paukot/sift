<?php

namespace App\Modules\Operations\Application\Data;

final readonly class ListingsBrowseResult
{
    /**
     * @param  list<ListingRowView>  $items
     * @param  list<FilterOption>  $sources
     * @param  list<FilterOption>  $seniorities
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public bool $hasMore,
        public int $total,
        public array $sources,
        public array $seniorities,
        public string $sort,
        public string $direction,
    ) {}
}
