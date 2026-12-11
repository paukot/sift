<?php

namespace App\Modules\Sources\Domain;

/**
 * Channels an adapter may use, in the priority order of docs/02, section 2.
 */
enum AcquisitionMethod: string
{
    case Api = 'api';
    case Feed = 'feed';
    case Sitemap = 'sitemap';
    case Http = 'http';
    case Browser = 'browser';
    case Manual = 'manual';
}
