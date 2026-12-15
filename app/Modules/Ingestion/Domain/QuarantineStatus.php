<?php

namespace App\Modules\Ingestion\Domain;

enum QuarantineStatus: string
{
    case Open = 'open';
    case Resolved = 'resolved';
    case Discarded = 'discarded';
}
