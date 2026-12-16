<?php

namespace App\Modules\Deduplication\Domain;

/**
 * Proposed deduplication decision for a pair of source listings (docs/06, section 8).
 */
enum CandidateDecision: string
{
    case Automatic = 'automatic';
    case Review = 'review';
    case Separate = 'separate';
}
