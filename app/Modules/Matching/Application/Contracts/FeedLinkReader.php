<?php

namespace App\Modules\Matching\Application\Contracts;

/**
 * Where each listing lives on its board.
 */
interface FeedLinkReader
{
    /**
     * @param  list<string>  $listingIds
     * @return array<string, array{source: string, url: string, isLive: bool}> source code, url and whether it is still listed, by listing id
     */
    public function links(array $listingIds): array;
}
