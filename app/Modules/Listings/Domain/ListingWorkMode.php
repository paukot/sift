<?php

namespace App\Modules\Listings\Domain;

/**
 * Where the work happens, as stored on a snapshot. The values equal the work
 * mode codes of the taxonomy dictionary, so Ingestion maps one to the other
 * with `ListingWorkMode::from($taxonomyWorkMode->value)`.
 */
enum ListingWorkMode: string
{
    case Remote = 'remote';
    case Hybrid = 'hybrid';
    case Onsite = 'onsite';
}
