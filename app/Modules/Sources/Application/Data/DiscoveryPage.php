<?php

namespace App\Modules\Sources\Application\Data;

final readonly class DiscoveryPage
{
    /**
     * @param  list<ListingReference>  $references
     * @param  DiscoveryCursor|null  $nextCursor  Null when discovery is complete.
     */
    public function __construct(
        public array $references,
        public ?DiscoveryCursor $nextCursor,
    ) {}

    public function isLast(): bool
    {
        return $this->nextCursor === null;
    }
}
