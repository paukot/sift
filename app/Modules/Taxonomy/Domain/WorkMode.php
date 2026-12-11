<?php

namespace App\Modules\Taxonomy\Domain;

/**
 * Where the work happens. The values equal the codes of the work_mode terms.
 */
enum WorkMode: string
{
    case Remote = 'remote';
    case Hybrid = 'hybrid';
    case Onsite = 'onsite';
}
