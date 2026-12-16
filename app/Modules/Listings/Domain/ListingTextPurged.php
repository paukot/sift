<?php

namespace App\Modules\Listings\Domain;

/**
 * The stored description text of a source was deleted. Anything derived from
 * that text must go too (docs/05, section 13).
 */
final readonly class ListingTextPurged
{
    public function __construct(public string $sourceId) {}
}
