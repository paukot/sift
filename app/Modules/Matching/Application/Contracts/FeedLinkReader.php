<?php

namespace App\Modules\Matching\Application\Contracts;

/**
 * Where each listing lives on its board, for exports.
 */
interface FeedLinkReader
{
    /**
     * @param  list<string>  $listingIds
     * @return array<string, array{source: string, url: string}> source code and url by listing id
     */
    public function links(array $listingIds): array;
}
