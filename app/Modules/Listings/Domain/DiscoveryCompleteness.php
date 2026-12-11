<?php

namespace App\Modules\Listings\Domain;

/**
 * Whether a run saw the whole discovery scope of its source. Complete means
 * every page was read without truncation, skipped or failed pages, blocks or
 * policy denials. Anything else, including a run that is not known to have
 * succeeded, is Incomplete, and an incomplete run never advances the lifecycle.
 */
enum DiscoveryCompleteness: string
{
    case Complete = 'complete';
    case Incomplete = 'incomplete';
}
