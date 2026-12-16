<?php

namespace App\Modules\Deduplication\Application\Data;

final readonly class CandidateQueuePageView
{
    /**
     * @param  list<CandidateQueueItemView>  $items
     */
    public function __construct(
        public array $items,
        public ?string $nextCursor,
        public int $openCount,
    ) {}
}
