<?php

namespace App\Modules\Listings\Application\Data;

final readonly class ListingInspectionPage
{
    /**
     * @param  list<ListingSummary>  $items
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public bool $hasMore,
        public int $total,
    ) {}
}
