<?php

namespace App\Modules\Workflow\Domain;

/**
 * How a status change came about, recorded on its event.
 */
enum ChangeOrigin: string
{
    case Manual = 'manual';
    case Bulk = 'bulk';
    case Restore = 'restore';
    case Merge = 'merge';
}
