<?php

namespace App\Modules\Ingestion\Application\Data;

final readonly class QuarantineInboxPage
{
    /**
     * @param  list<QuarantineInboxRow>  $items
     * @param  array<string, int>  $openCountsBySourceCode
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public bool $hasMore,
        public int $total,
        public int $totalOpen,
        public array $openCountsBySourceCode,
    ) {}
}
