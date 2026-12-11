<?php

namespace App\Modules\Operations\Domain;

/**
 * How the newest finished run of a source ended, in the terms the health
 * judgement needs. The Operations module owns this vocabulary so its domain
 * does not depend on the Ingestion domain.
 */
enum LastRunOutcome: string
{
    case Succeeded = 'succeeded';
    case Partial = 'partial';
    case Failed = 'failed';
    case Blocked = 'blocked';
    case Cancelled = 'cancelled';
}
