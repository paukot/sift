<?php

namespace App\Modules\Ingestion\Domain;

/**
 * What started a run: the scheduler, or the owner through a command.
 */
enum RunTrigger: string
{
    case Scheduled = 'scheduled';
    case Manual = 'manual';
}
