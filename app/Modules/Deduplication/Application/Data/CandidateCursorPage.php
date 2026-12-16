<?php

namespace App\Modules\Deduplication\Application\Data;

final readonly class CandidateCursorPage
{
    /**
     * @param  list<CandidateQueueRecord>  $items
     */
    public function __construct(
        public array $items,
        public ?string $nextCursor,
        public int $openCount,
    ) {}
}
