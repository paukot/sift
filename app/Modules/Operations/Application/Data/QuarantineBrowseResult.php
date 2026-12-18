<?php

namespace App\Modules\Operations\Application\Data;

final readonly class QuarantineBrowseResult
{
    /**
     * @param  list<QuarantineRowView>  $items
     * @param  list<QuarantineSourceCountView>  $sources
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public bool $hasMore,
        public int $total,
        public int $totalOpen,
        public array $sources,
    ) {}
}
