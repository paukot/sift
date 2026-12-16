<?php

namespace App\Modules\Ingestion\Domain;

/**
 * What started a run: the scheduler, or the admin through a command.
 */
enum RunTrigger: string
{
    case Scheduled = 'scheduled';
    case Manual = 'manual';
}
