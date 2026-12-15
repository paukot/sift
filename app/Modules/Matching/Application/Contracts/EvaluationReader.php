<?php

namespace App\Modules\Matching\Application\Contracts;

use App\Modules\Matching\Application\Data\StoredEvaluation;

/**
 * Reads stored evaluations for explanation pages.
 */
interface EvaluationReader
{
    /**
     * For each given listing and each preset version, the latest evaluation of
     * the listing's CURRENT snapshot. Evaluations of snapshots that a newer
     * one replaced are history and are left out.
     *
     * @param  list<string>  $listingIds
     * @return list<StoredEvaluation>
     */
    public function currentForListings(array $listingIds): array;
}
