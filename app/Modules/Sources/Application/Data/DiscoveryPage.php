<?php

namespace App\Modules\Sources\Application\Data;

/**
 * One page of discovery. A null `nextCursor` means discovery is complete and
 * is the only completeness signal: an adapter must never return null after a
 * partial or failed read, it throws instead.
 */
final readonly class DiscoveryPage
{
    /**
     * @param  list<ListingReference>  $references
     * @param  DiscoveryCursor|null  $nextCursor  Null when discovery is complete.
     * @param  int  $skippedOutOfScope  References the adapter dropped itself because they are out of scope
     *                                  (they are not in `references`; references flagged inScope=false are
     *                                  counted from the list instead).
     */
    public function __construct(
        public array $references,
        public ?DiscoveryCursor $nextCursor,
        public int $skippedOutOfScope = 0,
    ) {}

    public function isLast(): bool
    {
        return $this->nextCursor === null;
    }
}
