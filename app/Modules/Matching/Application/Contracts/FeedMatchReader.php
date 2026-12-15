<?php

namespace App\Modules\Matching\Application\Contracts;

use App\Modules\Matching\Application\Data\ClusterMatch;

/**
 * Reads the evaluations a feed row can be built from.
 */
interface FeedMatchReader
{
    /**
     * The eligible evaluations of the given listings that are current: made
     * against the active version of an enabled preset, on the listing's
     * current snapshot, and the latest of their (snapshot, version) pair.
     *
     * @param  list<string>  $listingIds
     * @return list<ClusterMatch>
     */
    public function currentMatches(array $listingIds): array;
}
