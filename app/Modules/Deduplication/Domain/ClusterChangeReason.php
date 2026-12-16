<?php

namespace App\Modules\Deduplication\Domain;

enum ClusterChangeReason: string
{
    case Created = 'created';
    case Representative = 'representative';
    case Status = 'status';
    case Activity = 'activity';
    case Merged = 'merged';
    case Split = 'split';
}
