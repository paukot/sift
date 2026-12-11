<?php

namespace App\Modules\Listings\Domain;

/**
 * How a listing was observed: a sighting (and possibly inline data) in a
 * discovery page, or a fetch of its detail page. A listing has at most one
 * observation of each kind per run.
 */
enum ObservationKind: string
{
    case Discovery = 'discovery';
    case Detail = 'detail';
}
