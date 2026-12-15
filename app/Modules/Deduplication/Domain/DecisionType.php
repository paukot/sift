<?php

namespace App\Modules\Deduplication\Domain;

/**
 * Why a listing is in its cluster (docs/05, section 7). Only `exact` is
 * produced for now: the listing is its own vacancy by source identity.
 */
enum DecisionType: string
{
    case Exact = 'exact';
    case Automatic = 'automatic';
    case SuggestedConfirmed = 'suggested_confirmed';
    case Manual = 'manual';
}
