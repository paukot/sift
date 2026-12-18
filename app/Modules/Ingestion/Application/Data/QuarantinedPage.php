<?php

namespace App\Modules\Ingestion\Application\Data;

final readonly class QuarantinedPage
{
    /**
     * @param  list<QuarantinedItem>  $items
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public bool $hasMore,
        public int $total,
    ) {}
}
