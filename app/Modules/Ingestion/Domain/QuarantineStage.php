<?php

namespace App\Modules\Ingestion\Domain;

enum QuarantineStage: string
{
    case Discover = 'discover';
    case Fetch = 'fetch';
    case Parse = 'parse';
    case Normalize = 'normalize';
    case Commit = 'commit';
}
