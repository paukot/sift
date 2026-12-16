<?php

namespace App\Modules\Sources\Infrastructure\Adapters\PracujPl;

/**
 * Validated offer list result from one Pracuj.pl keyword list page.
 */
final readonly class ParsedOfferList
{
    /**
     * @param  list<ParsedOfferRow>  $offers
     */
    public function __construct(
        public array $offers,
        public int $totalCount,
        public int $maxPages,
        public bool $hasNextPage,
        public bool $truncated,
    ) {}
}
