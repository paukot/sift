<?php

namespace App\Modules\Taxonomy\Application\Contracts;

use App\Modules\Taxonomy\Application\Data\NormalizedFacets;
use App\Modules\Taxonomy\Application\Data\RawListingFacets;

/**
 * Turns the raw labels of a listing into canonical terms. Pure: no I/O, the
 * same input and dictionary always give the same output.
 */
interface NormalizesListingFacets
{
    public function normalize(RawListingFacets $raw): NormalizedFacets;
}
